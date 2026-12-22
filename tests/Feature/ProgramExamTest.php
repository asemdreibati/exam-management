<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Adding an exam to a rotation's program.
 */
class ProgramExamTest extends TestCase
{
    use RefreshDatabase;

    private Rotation $rotation;
    private int $courseId;

    protected function setUp(): void
    {
        parent::setUp();

        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->rotation = Rotation::create(['name' => 'First', 'year' => 2027, 'start_date' => '2027-01-10', 'end_date' => '2027-01-30', 'faculty_id' => $facultyId]);
        $this->courseId = DB::table('courses')->insertGetId(['course_name' => 'Algebra', 'semester' => 1, 'studing_year' => 1, 'faculty_id' => $facultyId]);
        DB::table('rooms')->insert(['room_name' => 'R1', 'capacity' => 40, 'extra_capacity' => 10, 'faculty_id' => $facultyId]);
        $this->actingAs(User::factory()->admin()->create(['faculty_id' => $facultyId]));
    }

    public function test_an_exam_is_added_as_entered(): void
    {
        $this->get("/rotations/{$this->rotation->id}/create")->assertOk()
            ->assertSee('min="2027-01-10" max="2027-01-30"', false)
            ->assertSee('<option value="01:30" selected>', false);

        $this->add()->assertRedirect("/rotations/{$this->rotation->id}/show")->assertSessionHasNoErrors();

        $this->assertDatabaseHas('course_rotation', [
            'rotation_id' => $this->rotation->id, 'course_id' => $this->courseId,
            'date' => '2027-01-10', 'time' => '09:00', 'duration' => '02:00', 'students_number' => 50,
        ]);
    }

    public function test_a_course_has_one_exam_in_a_rotation(): void
    {
        $this->add();

        $this->add(['date' => '2027-01-30'])->assertSessionHasErrors('course_name');

        $this->assertSame(['2027-01-10'], DB::table('course_rotation')->pluck('date')->all());
    }

    public static function invalidFields(): array
    {
        return [
            'unknown course' => ['course_name', 'Alchemy'],
            'no course' => ['course_name', ''],
            'the day before the rotation' => ['date', '2027-01-09'],
            'the day after the rotation' => ['date', '2027-01-31'],
            'not a date' => ['date', 'soon'],
            'not a time' => ['time', '25:00'],
            'no students' => ['students_number', 0],
            'negative students' => ['students_number', -5],
            'more students than the rooms hold' => ['students_number', 51],
            'a duration the form does not offer' => ['duration', '00:10'],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_values_are_refused_next_to_their_field(string $field, string|int $value): void
    {
        $page = "/rotations/{$this->rotation->id}/create";

        $this->from($page)->add([$field => $value])->assertRedirect($page)->assertSessionHasErrors($field);
        $message = session('errors')->first($field);

        $this->assertSame(0, DB::table('course_rotation')->count());
        $this->get($page)->assertSee('<span class="text-danger text-left">'.e($message).'</span>', false);
    }

    public function test_the_form_keeps_what_was_entered(): void
    {
        $page = "/rotations/{$this->rotation->id}/create";

        $this->from($page)->followingRedirects()->add(['date' => '2027-02-01'])
            ->assertSee('value="Algebra" class="form-control"', false)
            ->assertSee('<option value="02:00" selected>', false);
    }

    private function add(array $fields = [])
    {
        return $this->post("/rotations/{$this->rotation->id}/store", $fields + [
            'course_name' => 'Algebra', 'date' => '2027-01-10', 'time' => '09:00', 'duration' => '02:00', 'students_number' => 50,
        ]);
    }
}
