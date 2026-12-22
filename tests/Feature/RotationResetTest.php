<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The three resets on the exam program page (program, rooms and staff), and deleting an exam or a rotation.
 */
class RotationResetTest extends TestCase
{
    use RefreshDatabase;

    private Rotation $rotation;
    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->admin = User::factory()->admin()->create(['faculty_id' => $facultyId]);
        $this->member = User::factory()->create(['faculty_id' => $facultyId]);
        $courseId = DB::table('courses')->insertGetId(['course_name' => 'Algebra', 'semester' => 1, 'studing_year' => 1, 'faculty_id' => $facultyId]);
        $roomId = DB::table('rooms')->insertGetId(['room_name' => 'R1', 'capacity' => 30, 'faculty_id' => $facultyId]);

        foreach (['First', 'Second'] as $name) {
            $rotation = Rotation::create(['name' => $name, 'year' => 2027, 'start_date' => today(), 'end_date' => today()->addMonth(), 'faculty_id' => $facultyId]);
            $exam = ['rotation_id' => $rotation->id, 'course_id' => $courseId];
            DB::table('course_rotation')->insert($exam + ['date' => today(), 'time' => '09:00:00', 'duration' => '01:30', 'students_number' => 30]);
            DB::table('course_room_rotation')->insert($exam + ['room_id' => $roomId, 'num_student_in_room' => 30]);
            DB::table('course_room_rotation_user')->insert($exam + ['room_id' => $roomId, 'user_id' => $this->member->id, 'roleIn' => 'Observer']);
            $this->rotation ??= $rotation;
        }
    }

    public static function resets(): array
    {
        // What is left of the rotation afterwards: exams, rooms, staff.
        return [
            'program' => ['rotations.initExamProgram', [0, 0, 0]],
            'staff' => ['rotations.initUsersObservationsInAllCourses', [1, 1, 0]],
            'rooms, refused while they have staff' => ['rotations.initRoomsInAllCourses', [1, 1, 1]],
        ];
    }

    #[DataProvider('resets')]
    public function test_an_admin_resets_a_part_of_one_rotation(string $route, array $left): void
    {
        $this->actingAs($this->admin)->delete(route($route, $this->rotation))->assertRedirect();

        $this->assertSame($left, $this->rowsOf($this->rotation));
        $this->assertSame([1, 1, 1], $this->rowsOf(Rotation::firstWhere('name', 'Second')));
    }

    public function test_the_rooms_can_be_reset_once_the_staff_is_gone(): void
    {
        DB::table('course_room_rotation_user')->where('rotation_id', $this->rotation->id)->delete();

        $this->actingAs($this->admin)->delete(route('rotations.initRoomsInAllCourses', $this->rotation))->assertSessionHas('success');

        $this->assertSame([1, 0, 0], $this->rowsOf($this->rotation));
        $this->assertSame([1, 1, 1], $this->rowsOf(Rotation::firstWhere('name', 'Second')));
    }

    public function test_an_exam_is_deleted_only_while_its_own_rooms_have_no_staff(): void
    {
        $this->actingAs($this->admin);
        $algebra = DB::table('courses')->value('id');
        $physics = DB::table('courses')->insertGetId(['course_name' => 'Physics', 'semester' => 1, 'studing_year' => 1, 'faculty_id' => $this->rotation->faculty_id]);
        $this->rotation->coursesProgram()->attach($physics, ['date' => today(), 'time' => '12:00:00', 'duration' => '01:30', 'students_number' => 30]);
        $delete = fn (int $course) => $this->delete(route('rotations.course.delete_course_from_program', [$this->rotation, $course]));

        $delete($physics)->assertSessionHas('success');
        $this->assertSame([1, 1, 1], $this->rowsOf($this->rotation));

        $delete($algebra)->assertSessionHas('warning');
        $this->assertSame([1, 1, 1], $this->rowsOf($this->rotation));

        $this->rotation->users()->detach();
        $delete($algebra)->assertSessionHas('success');
        $this->assertSame([0, 0, 0], $this->rowsOf($this->rotation));

        $this->assertSame([1, 1, 1], $this->rowsOf(Rotation::firstWhere('name', 'Second')));
        $this->assertDatabaseHas('courses', ['id' => $algebra]);
    }

    public function test_a_rotation_is_deleted_without_touching_the_others(): void
    {
        $this->actingAs($this->admin)->delete(route('rotations.destroy', $this->rotation))->assertSessionHas('success');

        $this->assertModelMissing($this->rotation);
        $this->assertSame([1, 1, 1], $this->rowsOf(Rotation::firstWhere('name', 'Second')));
    }

    #[DataProvider('resets')]
    public function test_opening_the_address_or_being_a_member_resets_nothing(string $route): void
    {
        $this->actingAs($this->admin)->get(route($route, $this->rotation))->assertStatus(405);
        $this->actingAs($this->member)->delete(route($route, $this->rotation))->assertForbidden();

        $this->assertSame([1, 1, 1], $this->rowsOf($this->rotation));
    }

    public function test_the_page_offers_the_resets_that_are_possible(): void
    {
        $offered = fn () => array_values(array_filter(
            ['initExamProgram', 'initRoomsInAllCourses', 'initUsersObservationsInAllCourses'],
            fn ($reset) => str_contains($this->get("/rotations/{$this->rotation->id}/show")->assertOk()->getContent(), 'action="'.route("rotations.$reset", $this->rotation).'"')
        ));

        $this->actingAs($this->admin);
        $this->assertSame(['initExamProgram', 'initUsersObservationsInAllCourses'], $offered());

        DB::table('course_room_rotation_user')->delete();
        $this->assertSame(['initRoomsInAllCourses'], $offered());

        $this->actingAs($this->member);
        $this->assertSame([], $offered());
    }

    /**
     * @return int[] number of exams, rooms and staff
     */
    private function rowsOf(Rotation $rotation): array
    {
        return array_map(
            fn ($table) => DB::table($table)->where('rotation_id', $rotation->id)->count(),
            ['course_rotation', 'course_room_rotation', 'course_room_rotation_user']
        );
    }
}
