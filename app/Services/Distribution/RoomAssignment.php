<?php

namespace App\Services\Distribution;

use App\Models\Course;
use App\Models\Room;
use App\Models\Rotation;
use App\Services\Seating\ExamSlot;
use Illuminate\Support\Facades\DB;

/**
 * Saves what an admin enters for one room of an exam by hand: the number of
 * students and the staff.
 *
 * Exams that use the room at the same time have the same staff, so the change
 * applies to all of them. Other exams and other rotations are not touched.
 */
class RoomAssignment
{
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

            $courseIds = $this->coursesInTheRoom($rotation, $course, $room);

            DB::table('course_room_rotation_user')
                ->where('rotation_id', $rotation->id)
                ->where('room_id', $room->id)
                ->whereIn('course_id', $courseIds)
                ->delete();

            foreach ($courseIds as $courseId) {
                foreach ($staff as $role => $userIds) {
                    DB::table('course_room_rotation_user')->insert(array_map(fn (int $userId) => [
                        'rotation_id' => $rotation->id,
                        'course_id' => $courseId,
                        'room_id' => $room->id,
                        'user_id' => $userId,
                        'roleIn' => $role,
                    ], $userIds));
                }
            }
        });
    }

    /**
     * @return int[] the course itself and the courses whose exams share the room with it
     */
    private function coursesInTheRoom(Rotation $rotation, Course $course, Room $room): array
    {
        $exams = $rotation->coursesProgram()->get()->keyBy('id');
        $slot = ExamSlot::of($exams[$course->id]->pivot);

        return DB::table('course_room_rotation')
            ->where('rotation_id', $rotation->id)
            ->where('room_id', $room->id)
            ->pluck('course_id')
            ->filter(fn (int $id) => $slot->overlaps(ExamSlot::of($exams[$id]->pivot)))
            ->all();
    }
}
