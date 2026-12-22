<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Changing the rooms of an exam, and the students and the staff of one room, by hand.
 */
class RoomAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private int $facultyId;
    private Rotation $rotation;
    /** @var array<string, int> */
    private array $courses = [];
    /** @var array<string, int> */
    private array $rooms = [];
    /** @var array<string, int> */
    private array $members = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $admin = User::factory()->admin()->create(['faculty_id' => $this->facultyId]);
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->courses[$name] = DB::table('courses')->insertGetId(['course_name' => $name, 'studing_year' => 1, 'semester' => 1, 'faculty_id' => $this->facultyId]);
        }
        foreach (['R1', 'R2', 'R3', 'R4'] as $name) {
            $this->rooms[$name] = DB::table('rooms')->insertGetId(['room_name' => $name, 'capacity' => 40, 'extra_capacity' => 10, 'faculty_id' => $this->facultyId]);
        }
        foreach (['head', 'secretary', 'observer', 'new head', 'new secretary', 'new observer', 'elsewhere'] as $name) {
            $this->members[$name] = User::factory()->create(['username' => $name, 'faculty_id' => $this->facultyId])->id;
        }

        // In both rotations A and B share R1, C is in R3 at the same time, and D is in R1 later that day.
        foreach ([2025, 2026] as $year) {
            $this->rotation = Rotation::create(['name' => 'Main', 'year' => $year, 'faculty_id' => $this->facultyId, 'start_date' => "$year-06-01", 'end_date' => "$year-06-20"]);
            $this->exam('A', '09:00', 'R1', ['head', 'secretary', 'observer']);
            $this->exam('B', '10:00', 'R1', ['head', 'secretary', 'observer']);
            $this->exam('C', '09:00', 'R3', ['elsewhere']);
            $this->exam('D', '14:00', 'R1', ['elsewhere']);
        }

        $this->actingAs($admin);
    }

    public function test_a_change_applies_to_the_exams_in_the_room_at_that_time_only(): void
    {
        $before = $this->assignments();

        $this->save('A', 'R1', 15, ['new head'], ['new secretary'], ['new observer', 'observer'])->assertSessionHas('success');

        $this->assertSame([
            '2026 A R1' => '15 students, RoomHead new head, Secertary new secretary, Observer observer, Observer new observer',
            '2026 B R1' => '20 students, RoomHead new head, Secertary new secretary, Observer observer, Observer new observer',
        ], array_diff_assoc($this->assignments(), $before));
    }

    public function test_an_exam_joins_a_room_that_another_exam_uses(): void
    {
        $before = $this->assignments();

        // The page shows the staff that is already there with their boxes ticked.
        $this->save('B', 'R3', 5, [], [], ['elsewhere'])->assertSessionHas('success');

        $this->assertSame(['2026 B R3' => '5 students, Observer elsewhere'], array_diff_assoc($this->assignments(), $before));
    }

    public function test_an_exam_gets_an_empty_room(): void
    {
        $before = $this->assignments();

        $this->save('A', 'R2', 5, ['new head'], [], [])->assertSessionHas('success');

        $this->assertSame(['2026 A R2' => '5 students, RoomHead new head'], array_diff_assoc($this->assignments(), $before));
    }

    public function test_no_student_gets_two_seats(): void
    {
        DB::table('course_rotation')->where('course_id', $this->courses['A'])->update(['students_number' => 22]);

        // 20 of them are in R1.
        $this->save('A', 'R2', 3, [], [], [])->assertSessionHasErrors('num_student_in_room');
        $this->save('A', 'R2', 2, [], [], [])->assertSessionHas('success');
    }

    public function test_the_page_lists_everybody_who_is_in_the_room(): void
    {
        $boxes = fn () => preg_match_all('/<input[^>]*name="observers\[(\d+)\]"/', $this->get($this->page('A', 'R1'))->assertOk()->getContent(), $found) ? $found[1] : [];
        $this->assertEqualsCanonicalizing(array_values($this->members), $boxes());

        // The observer becomes the head of the exam division, who is not on the list otherwise, as the admin above.
        User::find($this->members['observer'])->update(['temporary_role' => 'رئيس شعبة الامتحانات']);
        $this->assertEqualsCanonicalizing(array_values($this->members), $boxes());
        User::find($this->members['elsewhere'])->update(['temporary_role' => 'رئيس شعبة الامتحانات']);
        $this->assertEqualsCanonicalizing(array_values(array_diff_key($this->members, ['elsewhere' => 1])), $boxes());

        // The first user of an installation can be a member like any other.
        User::firstOrFail()->update(['temporary_role' => null]);
        $this->actingAs(User::factory()->admin()->create(['faculty_id' => $this->facultyId]));
        $this->assertContains((string) User::min('id'), $boxes());
    }

    public static function wrongInput(): array
    {
        return [
            'no number of students' => ['', ['new head'], [], 'num_student_in_room'],
            'negative number' => [-7, ['new head'], [], 'num_student_in_room'],
            'more students than the other exam leaves places for' => [31, ['new head'], [], 'num_student_in_room'],
            'one member in two roles' => [20, ['new head'], ['new head'], 'staff'],
            'a member that does not exist' => [20, ['deleted'], [], 'staff'],
        ];
    }

    #[DataProvider('wrongInput')]
    public function test_wrong_input_is_refused_and_changes_nothing(int|string $students, array $heads, array $observers, string $field): void
    {
        $before = $this->assignments();
        $page = $this->page('A', 'R1');

        $this->from($page)->save('A', 'R1', $students, $heads, [], $observers)->assertRedirect($page)->assertSessionHasErrors($field);
        $message = session('errors')->first($field);
        $this->get($page)->assertSee($message);

        $this->assertSame($before, $this->assignments());
    }

    private function exam(string $course, string $time, string $room, array $staff): void
    {
        $exam = ['rotation_id' => $this->rotation->id, 'course_id' => $this->courses[$course]];
        DB::table('course_rotation')->insert($exam + ['date' => "{$this->rotation->year}-06-05", 'time' => $time, 'duration' => '01:30', 'students_number' => 60]);
        DB::table('course_room_rotation')->insert($exam + ['room_id' => $this->rooms[$room], 'num_student_in_room' => 20]);
        foreach ($staff as $member) {
            $role = ['head' => 'RoomHead', 'secretary' => 'Secertary'][$member] ?? 'Observer';
            DB::table('course_room_rotation_user')->insert($exam + ['room_id' => $this->rooms[$room], 'user_id' => $this->members[$member], 'roleIn' => $role]);
        }
    }

    public function test_choosing_the_rooms_of_an_exam_leaves_the_others_as_they_are(): void
    {
        $this->save('A', 'R2', 5, ['new head'], [], []);
        $before = $this->assignments();

        // One room stays, one is given up, one is new, and one was deleted while the page was open.
        $this->chooseRooms('A', [$this->rooms['R1'], $this->rooms['R4'], 999])->assertSessionHas('success');

        $after = $this->assignments();
        $this->assertSame(['2026 A R4' => '0 students'], array_diff_assoc($after, $before));
        $this->assertSame(['2026 A R2' => '5 students, RoomHead new head'], array_diff_assoc($before, $after));
    }

    public function test_an_exam_that_gets_a_used_room_gets_the_staff_that_is_there(): void
    {
        $before = $this->assignments();

        $this->chooseRooms('C', [$this->rooms['R1'], $this->rooms['R3']]);

        // A and B are in R1 at that time. D is there later with other members.
        $this->assertSame(
            ['2026 C R1' => '0 students, RoomHead head, Secertary secretary, Observer observer'],
            array_diff_assoc($this->assignments(), $before),
        );
        $html = $this->get($this->page('C', 'R1'))->assertOk()->getContent();
        $this->assertSame(3, preg_match_all('/<input[^>]*name="(roomheads|secertaries|observers)\[[^>]*checked/', $html));
    }

    public function test_an_exam_keeps_at_least_one_room(): void
    {
        $before = $this->assignments();

        foreach ([[], [999]] as $rooms) {
            $this->chooseRooms('A', $rooms)->assertSessionHas('danger');
            $this->assertSame($before, $this->assignments());
        }
    }

    private function chooseRooms(string $course, array $ids)
    {
        return $this->patch("/rotations/{$this->rotation->id}/course/{$this->courses[$course]}/update", ['rooms' => array_combine($ids, $ids)]);
    }

    private function save(string $course, string $room, int|string $students, array $heads, array $secretaries, array $observers)
    {
        $boxes = function (array $names) {
            $ids = array_map(fn (string $name) => $this->members[$name] ?? 999, $names);

            return array_combine($ids, $ids);
        };

        return $this->patch($this->page($course, $room), [
            'num_student_in_room' => $students,
            'roomheads' => $boxes($heads),
            'secertaries' => $boxes($secretaries),
            'observers' => $boxes($observers),
        ]);
    }

    private function page(string $course, string $room): string
    {
        return "/rotations/{$this->rotation->id}/course/{$this->courses[$course]}/room/{$this->rooms[$room]}";
    }

    /**
     * @return array<string, string> number of students and staff per "year course room"
     */
    private function assignments(): array
    {
        $staff = DB::table('course_room_rotation_user')->join('users', 'users.id', '=', 'user_id')->get()
            ->sortBy(fn (object $row) => [array_search($row->roleIn, ['RoomHead', 'Secertary', 'Observer']), $row->user_id])
            ->groupBy(fn (object $row) => "$row->rotation_id $row->course_id $row->room_id")
            ->map(fn ($rows) => $rows->map(fn (object $row) => ", $row->roleIn $row->username")->implode(''));

        return DB::table('course_room_rotation')
            ->join('rotations', 'rotations.id', '=', 'rotation_id')->join('courses', 'courses.id', '=', 'course_id')->join('rooms', 'rooms.id', '=', 'room_id')
            ->orderBy('year')->orderBy('course_name')->orderBy('room_name')->get()
            ->mapWithKeys(fn (object $row) => [
                "$row->year $row->course_name $row->room_name" => "$row->num_student_in_room students".($staff["$row->rotation_id $row->course_id $row->room_id"] ?? ''),
            ])->all();
    }
}
