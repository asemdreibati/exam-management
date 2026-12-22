<?php

namespace App\Services\Distribution;

use App\Models\Course;
use App\Models\Room;
use App\Models\Rotation;
use App\Services\Seating\ExamSlot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saves what an admin enters by hand: the rooms of an exam, and the students
 * and the staff of one room.
 *
 * Exams that use a room at the same time have the same staff, so a change of
 * the staff applies to all of them. Other exams and rotations are not touched.
 */
class RoomAssignment
{
    /**
     * Rooms that stay keep their students and staff. A new room starts without
     * students, and with the staff of the exam that uses it at that time, if any.
     *
     * @param Collection<int, int> $roomIds
     */
    public function chooseRooms(Rotation $rotation, Course $course, Collection $roomIds): void
    {
        $rooms = fn () => $course->distributionRoom()->withPivotValue('rotation_id', $rotation->id);
        $current = $rooms()->pluck('id');
        $new = $roomIds->diff($current);

        DB::transaction(function () use ($rotation, $course, $rooms, $current, $roomIds, $new) {
            $rooms()->detach($current->diff($roomIds));
            $rooms()->attach($new, ['num_student_in_room' => 0]);

            foreach ($new as $roomId) {
                $this->assign($rotation, $course->id, $roomId, $this->staffIn($rotation, $course, $roomId));
            }
        });
    }

    /**
     * The most students of an exam that can sit in a room: other exams may use a part of
     * the room at that time, and students who sit in other rooms are not counted twice.
     */
    public function studentsThatFit(Rotation $rotation, Course $course, Room $room): int
    {
        $students = $rotation->coursesProgram()->findOrFail($course->id)->pivot->students_number;
        $others = array_diff($this->coursesInTheRoom($rotation, $course, $room->id), [$course->id]);
        $seats = fn () => DB::table('course_room_rotation')->where('rotation_id', $rotation->id);

        $withoutSeat = $students
            - $seats()->where('course_id', $course->id)->where('room_id', '<>', $room->id)->sum('num_student_in_room');
        $freePlaces = $room->capacity + $room->extra_capacity
            - $seats()->where('room_id', $room->id)->whereIn('course_id', $others)->sum('num_student_in_room');

        return min($freePlaces, $withoutSeat);
    }

    /**
     * @param array<string, int[]> $staff member ids per role, by the names of MemberRole
     */
    public function save(Rotation $rotation, Course $course, Room $room, int $students, array $staff): void
    {
        DB::transaction(function () use ($rotation, $course, $room, $students, $staff) {
            DB::table('course_room_rotation')->updateOrInsert(
                ['rotation_id' => $rotation->id, 'course_id' => $course->id, 'room_id' => $room->id],
                ['num_student_in_room' => $students],
            );

            $courseIds = $this->coursesInTheRoom($rotation, $course, $room->id);

            DB::table('course_room_rotation_user')
                ->where('rotation_id', $rotation->id)
                ->where('room_id', $room->id)
                ->whereIn('course_id', $courseIds)
                ->delete();

            foreach ($courseIds as $courseId) {
                $this->assign($rotation, $courseId, $room->id, $staff);
            }
        });
    }

    /**
     * @param array<string, int[]> $staff member ids per role
     */
    private function assign(Rotation $rotation, int $courseId, int $roomId, array $staff): void
    {
        foreach ($staff as $role => $userIds) {
            DB::table('course_room_rotation_user')->insert(array_map(fn (int $userId) => [
                'rotation_id' => $rotation->id,
                'course_id' => $courseId,
                'room_id' => $roomId,
                'user_id' => $userId,
                'roleIn' => $role,
            ], $userIds));
        }
    }

    /**
     * @return array<string, int[]> who is in the room at the time of the exam: member ids per role
     */
    private function staffIn(Rotation $rotation, Course $course, int $roomId): array
    {
        return DB::table('course_room_rotation_user')
            ->where('rotation_id', $rotation->id)
            ->where('room_id', $roomId)
            ->whereIn('course_id', $this->coursesInTheRoom($rotation, $course, $roomId))
            ->get(['user_id', 'roleIn'])
            ->unique('user_id')
            ->groupBy('roleIn')
            ->map(fn (Collection $members) => $members->pluck('user_id')->all())
            ->all();
    }

    /**
     * @return int[] the course itself and the courses whose exams share the room with it
     */
    private function coursesInTheRoom(Rotation $rotation, Course $course, int $roomId): array
    {
        $exams = $rotation->coursesProgram()->get()->keyBy('id');
        $slot = ExamSlot::of($exams[$course->id]->pivot);

        return DB::table('course_room_rotation')
            ->where('rotation_id', $rotation->id)
            ->where('room_id', $roomId)
            ->pluck('course_id')
            ->filter(fn (int $id) => $slot->overlaps(ExamSlot::of($exams[$id]->pivot)))
            ->all();
    }
}
