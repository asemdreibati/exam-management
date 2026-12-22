<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The courses a member teaches. The distribution keeps doctors away from the exams of these courses.
 */
class TeachingCoursesTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private Course $networks;
    private Course $databases;

    protected function setUp(): void
    {
        parent::setUp();

        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        [$this->networks, $this->databases] = array_map(
            fn (string $name) => Course::create(['course_name' => $name, 'studing_year' => 1, 'semester' => 1, 'faculty_id' => $facultyId]),
            ['Networks', 'Databases'],
        );
        $this->doctor = User::factory()->create(['faculty_id' => $facultyId, 'role' => 'دكتور']);
        $this->doctor->teaches()->attach($this->networks, ['section_type' => 'نظري']);

        $this->actingAs(User::factory()->admin()->create(['faculty_id' => $facultyId]));
    }

    public function test_courses_can_be_added_changed_and_removed(): void
    {
        $this->add('Databases', [2 => 'on'])->assertRedirect("/users/{$this->doctor->id}/edit_user_courses")->assertSessionHas('success');
        $this->assertSame(['Databases' => 'عملي', 'Networks' => 'نظري'], $this->taught());

        $this->change([$this->networks->id => [1 => 'on', 2 => 'on'], $this->databases->id => [1 => 'on']])->assertSessionHas('success');
        $this->assertSame(['Databases' => 'نظري', 'Networks' => 'نظري - عملي'], $this->taught());

        $this->delete("/users/{$this->doctor->id}/courses_teach/{$this->networks->id}/destroy_user_courses")->assertSessionHas('success');
        $this->assertSame(['Databases' => 'نظري'], $this->taught());
    }

    public static function wrongAdditions(): array
    {
        return [
            'no course' => ['', [1 => 'on'], 'course_user_teach'],
            'a course that does not exist' => ['Network', [1 => 'on'], 'course_user_teach'],
            'a course that is in the list' => ['Networks', [1 => 'on'], 'course_user_teach'],
            'neither theory nor practice' => ['Databases', [], 'sections_types'],
        ];
    }

    #[DataProvider('wrongAdditions')]
    public function test_a_wrong_course_is_not_added(string $name, array $sections, string $field): void
    {
        $this->add($name, $sections)->assertSessionHasErrors($field);

        $this->assertSame(['Networks' => 'نظري'], $this->taught());
    }

    public function test_every_course_keeps_a_section(): void
    {
        $this->add('Databases', [2 => 'on']);
        session()->flush();

        foreach ([[], [$this->networks->id => [2 => 'on']]] as $boxes) {
            $this->change($boxes)->assertSessionHas('warning');
            $this->assertSame(['Databases' => 'عملي', 'Networks' => 'نظري'], $this->taught());
        }
    }

    private function add(string $name, array $sections)
    {
        return $this->post("/users/{$this->doctor->id}/store_user_courses", ['course_user_teach' => $name, 'sections_types' => $sections]);
    }

    private function change(array $boxes)
    {
        return $this->patch("/users/{$this->doctor->id}/update_user_courses", ['sections_types' => $boxes]);
    }

    /**
     * @return array<string, string> section per course
     */
    private function taught(): array
    {
        return $this->doctor->teaches()->orderBy('course_name')->pluck('section_type', 'course_name')->all();
    }
}
