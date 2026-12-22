<?php

namespace App\Services\Seating;

use App\Http\Controllers\MaxMinRoomsCapacity\Stock;
use App\Models\Room;
use App\Models\Rotation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Seats the students of a rotation's exams, replacing any earlier seating.
 *
 * Exams are taken in course order. Each fills the active rooms that no
 * overlapping exam uses, in room order, until all of its students have a seat.
 * Rooms are used no fuller than necessary, and a crowded sitting is arranged to
 * waste as few seats as possible; see docs/seating.md.
 */
final class StudentSeating
{
    /** How full a room gets, from the emptiest. */
    private const EVERY_OTHER_SEAT = 0;
    private const ORDINARY_SEATS = 1;
    private const EVERY_SEAT = 2;

    /** Study years that sit on every other seat while there is space. */
    private const SPACED_YEARS = [4, 5];

    private const INSERT_CHUNK = 500;

    public function seat(Rotation $rotation): void
    {
        $rooms = Room::where('is_active', 1)->orderBy('id')->toBase()->get(['id', 'capacity', 'extra_capacity'])->keyBy('id')->all();
        $rows = [];
        foreach ($this->groupsCompetingForRooms($this->exams($rotation)) as $exams) {
            foreach ($this->seatGroup($exams, $rooms) as $course => $studentsPerRoom) {
                foreach ($studentsPerRoom as $room => $students) {
                    $rows[] = [
                        'rotation_id' => $rotation->id,
                        'course_id' => $course,
                        'room_id' => $room,
                        'num_student_in_room' => $students,
                    ];
                }
            }
        }

        DB::transaction(function () use ($rotation, $rows) {
            DB::table('course_room_rotation')->where('rotation_id', $rotation->id)->delete();
            foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
                DB::table('course_room_rotation')->insert($chunk);
            }
        });
    }

    /**
     * Exams with more students than seats, in the order they are held.
     *
     * @return Collection<int, object{id: int, course_name: string, missing: int}>
     */
    public function shortages(Rotation $rotation): Collection
    {
        $seats = DB::table('course_room_rotation')
            ->where('rotation_id', $rotation->id)
            ->groupBy('course_id')
            ->selectRaw('course_id, SUM(num_student_in_room) as taken');

        return DB::table('course_rotation')
            ->join('courses', 'courses.id', '=', 'course_rotation.course_id')
            ->leftJoinSub($seats, 'seats', 'seats.course_id', '=', 'course_rotation.course_id')
            ->where('course_rotation.rotation_id', $rotation->id)
            ->whereRaw('course_rotation.students_number > COALESCE(seats.taken, 0)')
            ->orderBy('course_rotation.date')
            ->orderBy('course_rotation.time')
            ->orderBy('courses.id')
            ->selectRaw('courses.id, courses.course_name, course_rotation.students_number - COALESCE(seats.taken, 0) as missing')
            ->get();
    }

    /**
     * @return array<int, array{students: int, slot: ExamSlot, fullness: int}> per course id, in course order
     */
    private function exams(Rotation $rotation): array
    {
        $ordinarySeats = Stock::getMinDistribution();
        $exams = [];
        foreach ($rotation->coursesProgram()->orderBy('courses.id')->get() as $course) {
            $students = (int) $course->pivot->students_number;
            $exams[$course->id] = [
                'students' => $students,
                'slot' => ExamSlot::of($course->pivot),
                'fullness' => match (true) {
                    $students > $ordinarySeats => self::EVERY_SEAT,
                    in_array((int) $course->studing_year, self::SPACED_YEARS, true) => self::EVERY_OTHER_SEAT,
                    default => self::ORDINARY_SEATS,
                },
            ];
        }

        return $exams;
    }

    /**
     * Split the exams so that only exams of the same group can overlap.
     *
     * @return array<array<int, array>> groups of exams per course id, in course order
     */
    private function groupsCompetingForRooms(array $exams): array
    {
        $groups = [];
        foreach ($exams as $course => $exam) {
            $merged = [$course => $exam];
            foreach ($groups as $i => $group) {
                if ($this->overlapsAny($exam['slot'], array_column($group, 'slot'))) {
                    $merged += $group;
                    unset($groups[$i]);
                }
            }
            ksort($merged);
            $groups[] = $merged;
        }

        return $groups;
    }

    /**
     * Seat every exam by its own rule. When that leaves students without a seat,
     * pack the group first and let the exams spread out again afterwards.
     *
     * @return array<int, array<int, int>> students per course id and room id
     */
    private function seatGroup(array $exams, array $rooms): array
    {
        $plan = $this->spread($exams, $rooms, []);
        if ($this->seated($plan) === array_sum(array_column($exams, 'students'))) {
            return $plan;
        }
        $packed = $this->spread($exams, $rooms, $this->pack($exams, $rooms));

        return $this->seated($packed) > $this->seated($plan) ? $packed : $plan;
    }

    /**
     * Give each exam, in course order, the rooms its own rule asks for, as far
     * as the other exams in the plan leave them free. No exam loses seats.
     */
    private function spread(array $exams, array $rooms, array $plan): array
    {
        foreach ($exams as $course => $exam) {
            $studentsPerRoom = $this->fill($this->freeRooms($course, $exams, $rooms, $plan), $exam['students'], $exam['fullness']);
            if (array_sum($studentsPerRoom) >= array_sum($plan[$course] ?? [])) {
                $plan[$course] = $studentsPerRoom;
            }
        }

        return $plan;
    }

    /**
     * Seat the exams by start time, the largest first, and waste as few seats as possible.
     */
    private function pack(array $exams, array $rooms): array
    {
        uasort($exams, fn ($a, $b) => $a['slot']->start <=> $b['slot']->start ?: $b['students'] <=> $a['students']);

        $plan = [];
        foreach ($exams as $course => $exam) {
            $chosen = $this->bestFit($this->freeRooms($course, $exams, $rooms, $plan), $exam['students']);
            $plan[$course] = $this->fill($chosen, $exam['students'], self::EVERY_SEAT);
        }

        return $plan;
    }

    /**
     * The rooms that hold the students with the fewest seats to spare, and of
     * those the fewest rooms. All rooms, when even together they are too small.
     */
    private function bestFit(array $rooms, int $students): array
    {
        $choices = [0 => []]; // the fewest rooms for each total number of seats
        foreach ($rooms as $room) {
            foreach ($choices as $seats => $chosen) {
                $total = $seats + $this->seatsIn($room, self::EVERY_SEAT);
                if ($seats < $students && (!isset($choices[$total]) || count($choices[$total]) > count($chosen) + 1)) {
                    $choices[$total] = [...$chosen, $room];
                }
            }
        }
        $enough = array_filter(array_keys($choices), fn ($seats) => $seats >= $students);

        return $choices[$enough ? min($enough) : max(array_keys($choices))];
    }

    /**
     * Rooms that no other exam in the plan uses at the time of this one.
     */
    private function freeRooms(int $course, array $exams, array $rooms, array $plan): array
    {
        foreach ($plan as $other => $studentsPerRoom) {
            if ($other !== $course && $exams[$course]['slot']->overlaps($exams[$other]['slot'])) {
                $rooms = array_diff_key($rooms, $studentsPerRoom);
            }
        }

        return $rooms;
    }

    private function seated(array $plan): int
    {
        return array_sum(array_map('array_sum', $plan));
    }

    /**
     * Fill rooms in order, no fuller than needed to seat everyone.
     *
     * @return array<int, int> students per room id
     */
    private function fill(array $rooms, int $students, int $fullness): array
    {
        for (; $fullness <= self::EVERY_SEAT; $fullness++) {
            $plan = [];
            $waiting = $students;
            foreach ($rooms as $room) {
                $seated = min($waiting, $this->seatsIn($room, $fullness));
                if ($seated > 0) {
                    $plan[$room->id] = $seated;
                    $waiting -= $seated;
                }
            }
            if ($waiting === 0) {
                break;
            }
        }

        return $plan;
    }

    private function seatsIn(object $room, int $fullness): int
    {
        $all = $room->capacity + $room->extra_capacity;

        return match ($fullness) {
            self::EVERY_OTHER_SEAT => min($all, intdiv($all, 2) + 1),
            self::ORDINARY_SEATS => $room->capacity,
            self::EVERY_SEAT => $all,
        };
    }

    /**
     * @param ExamSlot[] $slots
     */
    private function overlapsAny(ExamSlot $slot, array $slots): bool
    {
        foreach ($slots as $other) {
            if ($slot->overlaps($other)) {
                return true;
            }
        }

        return false;
    }
}
