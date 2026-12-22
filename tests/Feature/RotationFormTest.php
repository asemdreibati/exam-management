<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RotationFormTest extends TestCase
{
    use RefreshDatabase;

    private int $facultyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->actingAs(User::factory()->admin()->create(['faculty_id' => $this->facultyId]));
    }

    public function test_a_rotation_gets_the_name_and_year_the_admin_enters(): void
    {
        // January's session, entered in December while this year's first session already exists.
        $this->makeRotation(['name' => 'الدورة الفصلية الأولى', 'year' => 2026]);

        $this->post('/rotations/create', $this->form(['name' => 'الدورة الفصلية الأولى', 'year' => 2027]))
            ->assertRedirect('/rotations/index');
        $this->post('/rotations/create', $this->form(['name' => 'دورة استثنائية', 'year' => 2027]))
            ->assertRedirect('/rotations/index');

        $this->assertDatabaseHas('rotations', ['name' => 'الدورة الفصلية الأولى', 'year' => 2027, 'start_date' => '2027-01-10', 'end_date' => '2027-01-30']);
        $this->assertDatabaseHas('rotations', ['name' => 'دورة استثنائية', 'year' => 2027]);
    }

    public function test_a_name_is_used_once_a_year(): void
    {
        $rotation = $this->makeRotation(['name' => 'First', 'year' => 2027]);
        $other = $this->makeRotation(['name' => 'Second', 'year' => 2027]);

        $this->post('/rotations/create', $this->form(['name' => 'First', 'year' => 2027]))->assertSessionHasErrors('name');
        $this->patch("/rotations/$other->id/update", $this->form(['name' => 'First', 'year' => 2027]))->assertSessionHasErrors('name');
        $this->patch("/rotations/$rotation->id/update", $this->form(['name' => 'First', 'year' => 2027]))->assertSessionHasNoErrors();

        $this->assertSame(['First', 'Second'], Rotation::orderBy('id')->pluck('name')->all());
    }

    public function test_more_than_three_rotations_fit_in_a_year(): void
    {
        foreach (['A', 'B', 'C'] as $name) {
            $this->makeRotation(['name' => $name, 'year' => (int) date('Y')]);
        }

        $this->get('/rotations/index')->assertOk()
            ->assertSee('<a href="'.route('rotations.create').'" class="btn btn-primary float-right">', false);
        $this->post('/rotations/create', $this->form(['name' => 'D', 'year' => (int) date('Y')]))->assertRedirect('/rotations/index');

        $this->assertSame(4, Rotation::count());
    }

    public function test_every_field_can_be_corrected(): void
    {
        $rotation = $this->makeRotation(['name' => 'Wrong', 'year' => 2026]);
        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Other']);

        $this->get('/rotations/index')->assertSee(route('rotations.edit', $rotation), false);
        $this->get("/rotations/$rotation->id/edit")->assertOk()->assertSee('value="Wrong"', false)->assertSee('value="2026"', false);
        $this->patch("/rotations/$rotation->id/update", $form = $this->form(['name' => 'Right', 'year' => 2027, 'faculty_id' => $facultyId]))
            ->assertRedirect('/rotations/index');

        $this->assertDatabaseHas('rotations', ['id' => $rotation->id] + $form);
    }

    public function test_invalid_dates_and_years_are_refused(): void
    {
        $this->post('/rotations/create', $this->form(['end_date' => '2027-01-10']))->assertSessionHasErrors('end_date');
        $this->post('/rotations/create', $this->form(['start_date' => 'soon']))->assertSessionHasErrors('start_date');
        $this->post('/rotations/create', $this->form(['year' => 27]))->assertSessionHasErrors('year');
        $this->post('/rotations/create', $this->form(['year' => '']))->assertSessionHasErrors('year');
        $this->post('/rotations/create', $this->form(['faculty_id' => 999]))->assertSessionHasErrors('faculty_id');

        $this->assertSame(0, Rotation::count());
    }

    public function test_new_dates_must_keep_every_exam_inside_the_rotation(): void
    {
        $rotation = $this->makeRotation();
        $courseId = DB::table('courses')->insertGetId(['course_name' => 'Algorithms', 'semester' => 1, 'studing_year' => 1, 'faculty_id' => $this->facultyId]);
        DB::table('course_rotation')->insert(['rotation_id' => $rotation->id, 'course_id' => $courseId, 'date' => '2027-01-12', 'time' => '09:00:00', 'students_number' => 10, 'duration' => '01:30']);

        $this->patch("/rotations/$rotation->id/update", $this->form(['start_date' => '2027-01-13']))->assertSessionHasErrors('start_date');
        $this->assertSame('2027-01-10', $rotation->fresh()->start_date);

        $this->patch("/rotations/$rotation->id/update", $this->form(['start_date' => '2027-01-12']))->assertSessionHasNoErrors();
        $this->assertSame('2027-01-12', $rotation->fresh()->start_date);
    }

    public function test_a_rotation_with_an_exam_outside_its_dates_can_still_be_renamed(): void
    {
        $rotation = $this->makeRotation();
        $courseId = DB::table('courses')->insertGetId(['course_name' => 'Algorithms', 'semester' => 1, 'studing_year' => 1, 'faculty_id' => $this->facultyId]);
        DB::table('course_rotation')->insert(['rotation_id' => $rotation->id, 'course_id' => $courseId, 'date' => '2025-01-12', 'time' => '09:00:00', 'students_number' => 10, 'duration' => '01:30']);

        $this->patch("/rotations/$rotation->id/update", $this->form(['name' => 'Renamed']))->assertSessionHasNoErrors();

        $this->assertSame('Renamed', $rotation->fresh()->name);
    }

    private function makeRotation(array $attributes = []): Rotation
    {
        return Rotation::create($this->form($attributes));
    }

    private function form(array $fields = []): array
    {
        return $fields + [
            'name' => 'First',
            'year' => 2027,
            'start_date' => '2027-01-10',
            'end_date' => '2027-01-30',
            'faculty_id' => $this->facultyId,
        ];
    }
}
