<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The page of one exam: its date, its rooms and their staff.
 */
class ExamPageTest extends TestCase
{
    use RefreshDatabase;

    private int $facultyId;
    private int $courseId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->courseId = DB::table('courses')->insertGetId(['course_name' => 'Algebra', 'semester' => 1, 'studing_year' => 1, 'faculty_id' => $this->facultyId]);
        $this->actingAs(User::factory()->admin()->create(['faculty_id' => $this->facultyId]));
    }

    public function test_it_shows_the_exam_of_the_chosen_rotation(): void
    {
        $january = $this->rotationWithExam('January', '2027-01-11', '09:00:00');
        $june = $this->rotationWithExam('June', '2027-06-21', '12:30:00');

        $this->get("/rotations/$january->id/course/$this->courseId/show")->assertOk()
            ->assertSee('2027-01-11')->assertSee('09:00:00')->assertDontSee('2027-06-21');
        $this->get("/rotations/$june->id/course/$this->courseId/show")->assertOk()
            ->assertSee('2027-06-21')->assertSee('12:30:00')->assertDontSee('2027-01-11');
    }

    public function test_a_course_outside_the_rotation_has_no_page(): void
    {
        $rotation = Rotation::create(['name' => 'Empty', 'year' => 2027, 'start_date' => '2027-01-10', 'end_date' => '2027-01-30', 'faculty_id' => $this->facultyId]);

        $this->get("/rotations/$rotation->id/course/$this->courseId/show")->assertNotFound();
    }

    public function test_rooms_without_staff_are_listed_too(): void
    {
        $rotation = $this->rotationWithExam('January', '2027-01-11', '09:00:00');
        $other = $this->rotationWithExam('June', '2027-06-21', '09:00:00');
        $this->room('Staffed', $rotation, auth()->id());
        $this->room('Empty room', $rotation);
        $this->room('Room of the other rotation', $other, auth()->id());

        $this->get("/rotations/$rotation->id/course/$this->courseId/show")->assertOk()
            ->assertSeeInOrder(['Staffed', auth()->user()->username, 'Empty room'])
            ->assertDontSee('Room of the other rotation');
    }

    public function test_staff_can_be_replaced_until_the_end_of_the_last_day(): void
    {
        $rotation = $this->rotationWithExam('January', '2027-12-31', '09:00:00');
        $this->room('R1', $rotation, auth()->id());
        $editRoom = route('rotations.get_room_for_course', [$rotation->id, $this->courseId, DB::table('rooms')->value('id')]);
        $editExam = route('rotations.course.edit', [$rotation->id, $this->courseId]);

        $this->travelTo('2027-12-31 23:00');
        $this->get("/rotations/$rotation->id/course/$this->courseId/show")->assertSee($editRoom, false);
        $this->get("/rotations/$rotation->id/show")->assertSee($editExam, false);

        $this->travelTo('2028-01-01 00:30');
        $this->get("/rotations/$rotation->id/course/$this->courseId/show")->assertOk()->assertDontSee($editRoom, false);
        $this->get("/rotations/$rotation->id/show")->assertOk()->assertDontSee($editExam, false);
    }

    private function rotationWithExam(string $name, string $date, string $time): Rotation
    {
        $rotation = Rotation::create(['name' => $name, 'year' => 2027, 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'faculty_id' => $this->facultyId]);
        $rotation->coursesProgram()->attach($this->courseId, ['date' => $date, 'time' => $time, 'duration' => '01:30', 'students_number' => 30]);

        return $rotation;
    }

    private function room(string $name, Rotation $rotation, ?int $observerId = null): void
    {
        $seats = ['rotation_id' => $rotation->id, 'course_id' => $this->courseId, 'room_id' => DB::table('rooms')->insertGetId(['room_name' => $name, 'capacity' => 30, 'faculty_id' => $this->facultyId])];
        DB::table('course_room_rotation')->insert($seats + ['num_student_in_room' => 15]);
        if ($observerId) {
            DB::table('course_room_rotation_user')->insert($seats + ['user_id' => $observerId, 'roleIn' => 'Observer']);
        }
    }
}
