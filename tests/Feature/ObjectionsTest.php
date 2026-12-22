<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The times at which a member cannot invigilate.
 */
class ObjectionsTest extends TestCase
{
    use RefreshDatabase;

    private Rotation $rotation;
    private User $member;
    /** @var array<string, int> */
    private array $courses = [];

    protected function setUp(): void
    {
        parent::setUp();

        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->member = User::factory()->create(['faculty_id' => $facultyId, 'username' => 'member']);
        $colleague = User::factory()->create(['faculty_id' => $facultyId, 'username' => 'colleague']);
        foreach (['A', 'B', 'C'] as $name) {
            $this->courses[$name] = DB::table('courses')->insertGetId(['course_name' => $name, 'studing_year' => 1, 'semester' => 1, 'faculty_id' => $facultyId]);
        }

        // A and B start together, C is later. Everybody has objected to C before, the member in an earlier rotation.
        foreach ([2025 => $this->member, 2026 => $colleague] as $year => $user) {
            $this->rotation = Rotation::create(['name' => 'Main', 'year' => $year, 'faculty_id' => $facultyId, 'start_date' => "$year-06-01", 'end_date' => "$year-06-20"]);
            foreach (['A' => '09:00', 'B' => '09:00', 'C' => '12:00'] as $name => $time) {
                DB::table('course_rotation')->insert(['rotation_id' => $this->rotation->id, 'course_id' => $this->courses[$name], 'date' => "$year-06-02", 'time' => $time, 'duration' => '02:00', 'students_number' => 10]);
            }
            DB::table('course_rotation_user')->insert(['rotation_id' => $this->rotation->id, 'course_id' => $this->courses['C'], 'user_id' => $user->id]);
        }

        $this->actingAs($this->member);
    }

    public function test_an_objection_covers_all_exams_at_that_time(): void
    {
        $this->create(['A'])->assertRedirect($this->page('edit'))->assertSessionHas('success');

        $this->assertObjections(['A', 'B']);
        $html = $this->get($this->page('edit'))->assertOk()->getContent();
        $this->assertSame(2, preg_match_all('/<input[^>]*courses_objections_ids[^>]*checked/', $html));
    }

    public function test_the_form_can_be_submitted_again(): void
    {
        $this->create(['A']);
        $this->create(['B', 'C'])->assertSessionHas('success');

        $this->assertObjections(['A', 'B', 'C']);
    }

    public function test_objections_can_be_changed_and_withdrawn(): void
    {
        $this->create(['A']);

        $this->change(['C'])->assertSessionHas('success');
        $this->assertObjections(['C']);

        $this->change([])->assertSessionHas('warning');
        $this->assertObjections([]);
    }

    public function test_an_exam_that_left_the_program_does_not_cost_the_other_objections(): void
    {
        $this->create(['A']);
        DB::table('course_rotation')->where('rotation_id', $this->rotation->id)->where('course_id', $this->courses['C'])->delete();

        $this->change(['A', 'C'])->assertSessionHas('success');

        $this->assertSame(['2025 member C', '2026 member A', '2026 member B'], $this->objections());
    }

    public function test_the_first_form_asks_for_an_exam(): void
    {
        $this->create([])->assertSessionHas('warning');

        $this->assertObjections([]);
    }

    private function create(array $courses)
    {
        session()->forget('success');

        return $this->post($this->page('create'), $this->form($courses));
    }

    private function change(array $courses)
    {
        session()->forget('success');

        return $this->patch($this->page('update'), $this->form($courses));
    }

    /**
     * What a browser sends: nothing at all when no box is ticked.
     */
    private function form(array $courses): array
    {
        $ids = array_map(fn (string $name) => $this->courses[$name], $courses);

        return array_filter(['courses_objections_ids' => array_combine($ids, $ids)]);
    }

    private function page(string $action): string
    {
        return "/rotations/{$this->rotation->id}/user/{$this->member->id}/objections/$action";
    }

    /**
     * The objections of the member in this rotation, while those of others and of other rotations stay.
     */
    private function assertObjections(array $courses): void
    {
        $expected = ['2025 member C', '2026 colleague C', ...array_map(fn (string $name) => "2026 member $name", $courses)];

        $this->assertSame($expected, $this->objections());
    }

    /**
     * @return string[] "year member course"
     */
    private function objections(): array
    {
        return DB::table('course_rotation_user as o')
            ->join('rotations', 'rotations.id', 'o.rotation_id')->join('users', 'users.id', 'o.user_id')->join('courses', 'courses.id', 'o.course_id')
            ->get(['year', 'username', 'course_name'])
            ->map(fn ($row) => "$row->year $row->username $row->course_name")->sort()->values()->all();
    }
}
