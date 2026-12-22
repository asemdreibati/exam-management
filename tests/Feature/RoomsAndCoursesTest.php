<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Creating, changing and deleting rooms and courses.
 */
class RoomsAndCoursesTest extends TestCase
{
    use RefreshDatabase;

    private Room $room;
    private Course $course;
    private int $facultyId;
    /** @var int[] */
    private array $departmentIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        foreach (['Networks', 'Software'] as $name) {
            $this->departmentIds[] = DB::table('departments')->insertGetId(['name' => $name, 'faculty_id' => $this->facultyId]);
        }
        Room::create($this->roomInput(['room_name' => 'Taken']));
        $this->room = Room::create($this->roomInput());
        Course::create(['course_name' => 'Taken', 'studing_year' => 1, 'semester' => 1, 'faculty_id' => $this->facultyId]);
        $this->course = Course::create(['course_name' => 'Course', 'studing_year' => 1, 'semester' => 1, 'faculty_id' => $this->facultyId]);
        $this->course->departments()->attach($this->departmentIds[0]);

        $this->actingAs(User::factory()->admin()->create(['faculty_id' => $this->facultyId]));
    }

    public function test_a_room_can_be_changed_switched_off_and_deleted(): void
    {
        $this->patch("/rooms/{$this->room->id}/update", $this->roomInput(['room_name' => 'Hall', 'capacity' => '70', 'extra_capacity' => '']))
            ->assertRedirect('/rooms/index')->assertSessionHas('success');
        $this->assertSame(['Hall', 70, null], [$this->room->refresh()->room_name, $this->room->capacity, $this->room->extra_capacity]);

        $this->patch("/rooms/{$this->room->id}/isActive");
        $this->assertEquals(0, $this->room->refresh()->is_active);
        $this->patch("/rooms/{$this->room->id}/isActive");
        $this->assertEquals(1, $this->room->refresh()->is_active);

        $this->delete("/rooms/{$this->room->id}/delete")->assertSessionHas('success');
        $this->assertModelMissing($this->room);
    }

    public function test_a_course_can_be_changed_and_deleted(): void
    {
        $this->patch("/courses/{$this->course->id}/update", $this->courseInput(['course_name' => 'Renamed', 'studing_year' => '3']))
            ->assertRedirect('/courses')->assertSessionHas('success');
        $this->assertSame(['Renamed', 3], [$this->course->refresh()->course_name, $this->course->studing_year]);
        $this->assertSame([$this->departmentIds[1]], $this->course->departments()->pluck('id')->all());

        $this->delete("/courses/{$this->course->id}/delete")->assertSessionHas('success');
        $this->assertModelMissing($this->course);
    }

    public static function wrongRooms(): array
    {
        return [
            'no name' => ['room_name', ''],
            'the name of another room' => ['room_name', 'Taken'],
            'capacity is not a number' => ['capacity', 'many'],
            'negative capacity' => ['capacity', '-5'],
            'negative extra places' => ['extra_capacity', '-5'],
        ];
    }

    #[DataProvider('wrongRooms')]
    public function test_a_wrong_room_is_refused(string $field, string $value): void
    {
        $rooms = Room::all()->toArray();
        $input = $this->roomInput(['room_name' => 'Other', $field => $value]);

        $this->post('/rooms/create', $input)->assertSessionHasErrors($field);
        $this->patch("/rooms/{$this->room->id}/update", $input)->assertSessionHasErrors($field);

        $this->assertSame($rooms, Room::all()->toArray());
    }

    public static function wrongCourses(): array
    {
        return [
            'no name' => ['course_name', ''],
            'the name of another course' => ['course_name', 'Taken'],
            'a year that does not exist' => ['studing_year', '9'],
            'no semester' => ['semester', ''],
        ];
    }

    #[DataProvider('wrongCourses')]
    public function test_a_wrong_course_is_refused(string $field, string $value): void
    {
        $courses = Course::with('departments')->get()->toArray();
        $input = $this->courseInput(['course_name' => 'Other', $field => $value]);

        $this->post('/courses/create', $input)->assertSessionHasErrors($field);
        $this->patch("/courses/{$this->course->id}/update", $input)->assertSessionHasErrors($field);

        $this->assertSame($courses, Course::with('departments')->get()->toArray());
    }

    public function test_the_forms_keep_what_was_entered_after_a_refusal(): void
    {
        $input = $this->courseInput(['course_name' => 'Taken', 'studing_year' => '4', 'semester' => '2']);

        foreach (['/courses/create' => 'post', "/courses/{$this->course->id}/edit" => 'patch'] as $page => $method) {
            $this->from($page)->$method(str_replace('/edit', '/update', $page), $input);
            $html = $this->get($page)->assertOk()->assertSee('يوجد مقرر آخر بهذا الاسم')->getContent();

            $this->assertMatchesRegularExpression("/value='4'\s+selected/", $html);
            $this->assertMatchesRegularExpression("/value='2'\s+selected>فصل/u", $html);
            $this->assertSame(1, preg_match_all('/<input type="checkbox"[^>]*department_ids[^>]*checked/', $html, $ticked));
            $this->assertStringContainsString("department_ids[{$this->departmentIds[1]}]", $ticked[0][0]);
        }
    }

    private function roomInput(array $changes = []): array
    {
        return $changes + ['room_name' => 'Room', 'capacity' => 40, 'extra_capacity' => 10, 'location' => null, 'notes' => null, 'faculty_id' => $this->facultyId];
    }

    private function courseInput(array $changes = []): array
    {
        return $changes + ['studing_year' => 1, 'semester' => 1, 'faculty_id' => $this->facultyId, 'department_ids' => [$this->departmentIds[1] => 'on']];
    }
}
