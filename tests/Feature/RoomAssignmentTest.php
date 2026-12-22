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
        $names = array_map(fn (string $name) => "observers $name", array_keys($this->members));
        $this->assertSame($names, array_values(preg_grep('/^observers/', $this->boxes('A', 'R1'))));

        // Two members become heads of the exam division, who is not on the list otherwise. One of them is in this room.
        User::whereKey([$this->members['observer'], $this->members['elsewhere']])->update(['temporary_role' => 'رئيس شعبة الامتحانات']);
        $this->assertContains('observers observer', $this->boxes('A', 'R1', 'checked'));
        $this->assertNotContains('observers elsewhere', $this->boxes('A', 'R1'));

        // The first user of an installation can be a member like any other.
        $first = User::firstOrFail();
        $first->update(['temporary_role' => null]);
        $this->actingAs(User::factory()->admin()->create(['faculty_id' => $this->facultyId]));
        $this->assertContains("observers $first->username", $this->boxes('A', 'R1'));
    }

    public function test_members_who_are_in_another_room_at_that_time_cannot_be_chosen(): void
    {
        // E starts the minute B ends. The distribution lets a member go from one to the other.
        $this->courses['E'] = DB::table('courses')->insertGetId(['course_name' => 'E', 'studing_year' => 1, 'semester' => 1, 'faculty_id' => $this->facultyId]);
        $this->exam('E', '11:30', 'R2', ['observer', 'new observer']);

        $this->assertSame(['roomheads elsewhere', 'secertaries elsewhere', 'observers elsewhere'], $this->boxes('B', 'R1', 'disabled'));
        $this->save('B', 'R1', 20, ['head'], ['secretary'], ['observer', 'new observer'])->assertSessionHas('success');
    }

    public static function wrongInput(): array
    {
        return [
            'no number of students' => ['', ['new head'], [], 'num_student_in_room'],
            'negative number' => [-7, ['new head'], [], 'num_student_in_room'],
            'more students than the other exam leaves places for' => [31, ['new head'], [], 'num_student_in_room'],
            'one member in two roles' => [20, ['new head'], ['new head'], 'staff'],
            'a member that does not exist' => [20, ['deleted'], [], 'staff'],
            'a member who is in another room at that time' => [20, ['new head'], ['elsewhere'], 'staff'],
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
        $this->assertSame(['roomheads head', 'secertaries secretary', 'observers observer'], $this->boxes('C', 'R1', 'checked'));
    }

    public function test_an_exam_keeps_a_room_that_is_switched_off_later(): void
    {
        $before = $this->assignments();
        DB::table('rooms')->where('id', $this->rooms['R1'])->update(['is_active' => 0]);
        $boxes = function (string $course, string $state) {
            $html = $this->get("/rotations/{$this->rotation->id}/course/{$this->courses[$course]}/edit")->assertOk()->getContent();
            preg_match_all("/<input[^>]*name=\"rooms\[(\d+)\]\"[^>]*$state/", $html, $found);

            return array_map('intval', $found[1]);
        };

        $this->assertSame([$this->rooms['R1']], $boxes('A', 'checked'));
        $this->assertNotContains($this->rooms['R1'], $boxes('C', ''));

        // An admin adds a room and leaves the others as the page shows them.
        $this->chooseRooms('A', [...$boxes('A', 'checked'), $this->rooms['R4']])->assertSessionHas('success');
        $this->assertSame(['2026 A R4' => '0 students'], array_diff_assoc($this->assignments(), $before));
        $this->assertSame([], array_diff_assoc($before, $this->assignments()));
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
     * @return string[] the boxes on the page, or only those that are "checked" or "disabled", as "field member"
     */
    private function boxes(string $course, string $room, string $state = ''): array
    {
        $html = $this->get($this->page($course, $room))->assertOk()->getContent();
        preg_match_all('/<input[^>]*name="(roomheads|secertaries|observers)\[(\d+)\]"[^>]*>/', $html, $boxes, PREG_SET_ORDER);
        $names = User::pluck('username', 'id');

        return array_values(array_map(
            fn (array $box) => "$box[1] {$names[$box[2]]}",
            array_filter($boxes, fn (array $box) => $state === '' || preg_match("/\s$state\b/", $box[0])),
        ));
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
