<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The exam program is shown on three pages, with one column per study year.
 */
class ExamProgramTableTest extends TestCase
{
    use RefreshDatabase;

    private Rotation $rotation;
    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->rotation = Rotation::create(['name' => 'First', 'year' => 2027, 'start_date' => '2027-01-10', 'end_date' => '2027-01-30', 'faculty_id' => $facultyId]);
        $this->admin = User::factory()->admin()->create(['faculty_id' => $facultyId]);
        $this->member = User::factory()->create(['faculty_id' => $facultyId]);
    }

    public static function pages(): array
    {
        return ['program' => ['show'], 'new objections' => ['user/%d/objections/create'], 'edit objections' => ['user/%d/objections/edit']];
    }

    #[DataProvider('pages')]
    public function test_every_exam_is_in_the_column_of_its_study_year(string $page): void
    {
        $this->exam('Year 1 late', 1, '2027-01-11', '12:00');
        $this->exam('Year 1 early', 1, '2027-01-11', '09:00');
        $this->exam('Year 2', 2, '2027-01-11');
        $this->exam('Year 5', 5, '2027-01-11');
        $this->exam('Only year 4', 4, '2027-01-13');
        $this->exam('Year 2 first', 2, '2027-01-12');
        $this->exam('Year 2 second', 2, '2027-01-12');
        $this->exam('Year 3', 3, '2027-01-12');

        $html = $this->actingAs($this->admin)->get("/rotations/{$this->rotation->id}/".sprintf($page, $this->member->id))->assertOk()->getContent();

        $this->assertSame([
            [['Year 1 early', 'Year 1 late'], ['Year 2'], [], [], ['Year 5']],
            [[], ['Year 2 first', 'Year 2 second'], ['Year 3'], [], []],
            [[], [], [], ['Only year 4'], []],
        ], $this->courseColumns($html));
    }

    public function test_only_admins_can_remove_an_exam(): void
    {
        $this->exam('Algebra', 1, '2027-01-11');
        $delete = route('rotations.course.delete_course_from_program', [$this->rotation->id, DB::table('courses')->value('id')]);

        $this->actingAs($this->admin)->get("/rotations/{$this->rotation->id}/show")->assertSee($delete, false);
        $this->actingAs($this->member)->get("/rotations/{$this->rotation->id}/show")->assertOk()->assertSee('Algebra')->assertDontSee($delete, false)->assertDontSee('حذف');
    }

    public function test_the_edit_page_marks_the_exams_already_objected_to(): void
    {
        $this->exam('Algebra', 1, '2027-01-11');
        $this->exam('Physics', 2, '2027-01-11');
        $this->actingAs($this->admin)->post("/rotations/{$this->rotation->id}/user/{$this->member->id}/objections/create", [
            'courses_objections_ids' => [DB::table('courses')->where('course_name', 'Physics')->value('id')],
        ]);
        $this->exam('History', 3, '2027-01-12');

        $html = $this->get("/rotations/{$this->rotation->id}/user/{$this->member->id}/objections/edit")->assertOk()->getContent();

        // Algebra is held at the same time as Physics, so it is covered too.
        $checked = fn (string $row) => $this->query($html, "//tbody/tr[$row]//td[contains(@class, 'course')]//input[@checked]/@value");
        $this->assertCount(2, $checked('1'));
        $this->assertCount(0, $checked('2'));
        $this->assertCount(1, $this->query($html, '//tbody/tr/td[1]//input[@checked]'));
    }

    /**
     * @return array<array<string[]>> course names per day and study year
     */
    private function courseColumns(string $html): array
    {
        $days = [];
        foreach ($this->query($html, '//tbody/tr') as $row) {
            $columns = [];
            foreach ($this->query($html, $row->getNodePath().'/td[position() > 1]') as $cell) {
                $columns[] = array_map(fn ($name) => trim($name->textContent), $this->query($html, $cell->getNodePath()."//*[contains(@class, 'course-name')]"));
            }
            $days[] = $columns;
        }

        return $days;
    }

    /**
     * @return \DOMNode[]
     */
    private function query(string $html, string $xpath): array
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return iterator_to_array((new DOMXPath($document))->query($xpath));
    }

    private function exam(string $course, int $year, string $date, string $time = '09:00'): void
    {
        DB::table('course_rotation')->insert([
            'course_id' => DB::table('courses')->insertGetId(['course_name' => $course, 'semester' => 1, 'studing_year' => $year, 'faculty_id' => $this->rotation->faculty_id]),
            'rotation_id' => $this->rotation->id, 'date' => $date, 'time' => "$time:00", 'duration' => '01:30', 'students_number' => 30,
        ]);
    }
}
