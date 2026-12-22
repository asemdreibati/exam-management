<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use App\Services\Seating\ExamSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Which rooms the students of each exam get (docs/seating.md).
 */
class StudentSeatingTest extends TestCase
{
    use RefreshDatabase;

    private int $facultyId;
    private Rotation $rotation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->rotation = $this->makeRotation('First');
        $this->actingAs(User::factory()->admin()->create(['faculty_id' => $this->facultyId]));
    }

    public function test_rooms_are_filled_in_order_until_everyone_has_a_seat(): void
    {
        $this->rooms(['R1' => [30, 10], 'R2' => [20, null], 'R3' => [40, 0]]);
        $this->exam('Algebra', students: 45);

        $this->assertSame(['Algebra' => ['R1' => 30, 'R2' => 15]], $this->seat());
    }

    public function test_years_four_and_five_sit_on_every_other_seat(): void
    {
        $this->rooms(['R1' => [30, 10], 'R2' => [20, null]]);
        $this->exam('Compilers', students: 30, year: 4);

        $this->assertSame(['Compilers' => ['R1' => 21, 'R2' => 9]], $this->seat());
    }

    public function test_an_exam_larger_than_the_ordinary_seats_uses_the_extra_ones(): void
    {
        $this->rooms(['R1' => [30, 10], 'R2' => [20, 5]]);
        $this->exam('Algebra', students: 60);

        $this->assertSame(['Algebra' => ['R1' => 40, 'R2' => 20]], $this->seat());
    }

    public function test_every_other_seat_stays_empty_only_while_there_is_space(): void
    {
        $this->rooms(['R1' => [45, null], 'R2' => [45, null]]);
        $this->exam('Compilers', students: 90, year: 4);

        $this->assertSame(['Compilers' => ['R1' => 45, 'R2' => 45]], $this->seat());
    }

    public function test_exams_at_the_same_time_make_space_for_each_other(): void
    {
        $this->rooms(['R1' => [20, 20], 'R2' => [20, 20]]);
        $this->exam('Algebra', students: 40);
        $this->exam('Physics', students: 40);

        $this->assertSame(['Algebra' => ['R1' => 40], 'Physics' => ['R2' => 40]], $this->seat());
    }

    public function test_a_small_exam_leaves_the_hall_to_the_one_that_needs_it(): void
    {
        $this->rooms(['Hall' => [100, null], 'Small' => [10, null]]);
        $this->exam('Seminar', students: 10);
        $this->exam('Algebra', students: 100);

        $this->assertSame(['Seminar' => ['Small' => 10], 'Algebra' => ['Hall' => 100]], $this->seat());
    }

    public function test_a_shortage_does_not_crowd_exams_at_other_times(): void
    {
        $this->rooms(['R1' => [20, 20], 'R2' => [20, 20]]);
        $this->exam('Algebra', students: 40);
        $this->exam('Physics', students: 40);
        $this->exam('History', students: 40, time: '14:00');

        $this->assertSame(['R1' => 20, 'R2' => 20], $this->seat()['History']);
    }

    public function test_a_shortage_does_not_crowd_later_exams_through_the_ones_in_between(): void
    {
        $this->rooms(['R1' => [10, 10], 'R2' => [10, 10], 'R3' => [10, 10], 'R4' => [5, null]]);
        $this->exam('Algebra', students: 30, time: '09:00');
        $this->exam('Physics', students: 20, time: '09:00');
        $this->exam('History', students: 5, time: '10:30');
        $this->exam('Compilers', students: 22, year: 4, time: '12:00');

        $seats = $this->seat();
        $this->assertSame(77, array_sum(array_map('array_sum', $seats)));
        $this->assertSame(['R1' => 11, 'R2' => 11], $seats['Compilers']);
    }

    public function test_an_exam_does_not_use_the_room_of_a_longer_one_still_running(): void
    {
        $this->rooms(['R1' => [30, null], 'R2' => [30, null]]);
        $this->exam('Algebra', students: 30, time: '09:00', duration: '3:00');
        $this->exam('Physics', students: 30, time: '11:00', duration: '1:00');

        $this->assertSame(['Algebra' => ['R1' => 30], 'Physics' => ['R2' => 30]], $this->seat());
    }

    public function test_the_edit_page_shows_a_longer_exam_still_running_in_a_room(): void
    {
        $this->rooms(['R1' => [30, null], 'R2' => [30, null]]);
        $this->exam('Algebra', students: 30, time: '09:00', duration: '3:00');
        $this->exam('Physics', students: 30, time: '11:00', duration: '1:00');
        $this->seat();
        $ids = DB::table('courses')->pluck('id', 'course_name');
        $room = DB::table('rooms')->where('room_name', 'R1')->value('id');

        $this->get("/rotations/{$this->rotation->id}/course/{$ids['Physics']}/edit")->assertOk()
            ->assertSee(route('rotations.get_room_for_course', [$this->rotation->id, $ids['Algebra'], $room]), false);
    }

    public function test_a_room_is_used_again_once_its_exam_is_over(): void
    {
        $this->rooms(['R1' => [30, null], 'R2' => [30, null]]);
        $this->exam('Algebra', students: 30, time: '09:00', duration: '1:30');
        $this->exam('Back to back', students: 30, time: '10:30', duration: '3:00');
        $this->exam('Later', students: 30, time: '10:45', duration: '3:00');
        $this->exam('Next day', students: 30, date: '2027-01-12');

        $this->assertSame([
            'Algebra' => ['R1' => 30],
            'Back to back' => ['R2' => 30],
            'Later' => ['R1' => 30],
            'Next day' => ['R1' => 30],
        ], $this->seat());
    }

    public function test_inactive_rooms_stay_empty(): void
    {
        $this->rooms(['R1' => [30, null], 'R2' => [30, null]]);
        DB::table('rooms')->where('room_name', 'R1')->update(['is_active' => 0]);
        $this->exam('Algebra', students: 30);

        $this->assertSame(['Algebra' => ['R2' => 30]], $this->seat());
    }

    public function test_exams_without_enough_seats_are_named_with_the_number_left_out(): void
    {
        $this->rooms(['R1' => [30, 10]]);
        $this->exam('Algebra', students: 40);
        $this->exam('Physics', students: 25);
        $this->exam('History', students: 52, date: '2027-01-10');
        $this->exam('Biology', students: 30, date: '2027-01-12');

        $this->assertSame(['Algebra' => ['R1' => 40], 'Biology' => ['R1' => 30], 'History' => ['R1' => 40]], collect($this->seat())->sortKeys()->all());

        $page = "/rotations/{$this->rotation->id}/show";
        $this->get($page)->assertOk()
            ->assertSee('History (12)، Physics (25).')
            ->assertDontSee('successfully');

        // The message is gone on the next visit; the program itself still says it, to admins.
        $this->get($page)->assertDontSee('History (12)')->assertSeeInOrder(['طلاب بلا مقعد: 12', 'طلاب بلا مقعد: 25']);
        $this->actingAs(User::factory()->create(['faculty_id' => $this->facultyId]))->get($page)->assertOk()->assertDontSee('طلاب بلا مقعد');
    }

    public function test_seats_are_not_reported_missing_before_students_are_seated(): void
    {
        $this->exam('Algebra', students: 40);

        $this->get("/rotations/{$this->rotation->id}/show")->assertOk()->assertSee('Algebra')->assertDontSee('طلاب بلا مقعد');
    }

    public function test_success_is_reported_when_everyone_has_a_seat(): void
    {
        $this->rooms(['R1' => [30, 10]]);
        $this->exam('Algebra', students: 40);
        $this->seat();

        $this->get("/rotations/{$this->rotation->id}/show")->assertOk()->assertSee('successfully')->assertDontSee('Algebra (');
    }

    public function test_seating_again_replaces_the_earlier_seats_of_this_rotation_only(): void
    {
        $this->rooms(['R1' => [30, null], 'R2' => [30, null]]);
        $this->exam('Algebra', students: 60);
        $other = $this->makeRotation('Second');
        $this->exam('Physics', students: 30, rotation: $other);
        $this->seat($other);
        $this->seat();
        DB::table('course_rotation')->where('rotation_id', $this->rotation->id)->update(['students_number' => 25]);

        $this->assertSame(['Algebra' => ['R1' => 25]], $this->seat());
        $this->assertSame(['Physics' => ['R1' => 30]], $this->seats($other));
    }

    public function test_rooms_with_staff_are_not_replaced_or_reset(): void
    {
        $this->rooms(['R1' => [30, null]]);
        $this->exam('Algebra', students: 30);
        $seats = $this->seat();
        DB::table('course_room_rotation_user')->insert(
            ['user_id' => auth()->id(), 'roleIn' => 'Observer'] + (array) DB::table('course_room_rotation')->first(['rotation_id', 'course_id', 'room_id'])
        );
        $page = "/rotations/{$this->rotation->id}";

        $this->from("$page/show")->post("$page/distributeStudents")->assertRedirect("$page/show")->assertSessionHas('warning');
        $this->from("$page/show")->delete("$page/initRoomsInAllCourses")->assertRedirect("$page/show")->assertSessionHas('warning');

        $this->assertSame($seats, $this->seats($this->rotation));
        $this->assertSame(1, DB::table('course_room_rotation_user')->count());
    }

    public function test_random_programs_never_overfill_or_double_book_a_room(): void
    {
        mt_srand(1);
        $rooms = [];
        foreach (range(1, 6) as $room) {
            $rooms["R$room"] = [mt_rand(10, 50), [null, 0, 5, 10][mt_rand(0, 3)]];
        }
        $this->rooms($rooms);
        foreach (range(1, 40) as $exam) {
            $this->exam("C$exam", mt_rand(10, 150), mt_rand(1, 5), '2027-01-1'.mt_rand(1, 9), sprintf('%02d:%02d', mt_rand(8, 15), 15 * mt_rand(0, 3)), ['1:00', '1:30', '2:00', '4:00'][mt_rand(0, 3)]);
        }

        $exams = DB::table('course_rotation')->join('courses', 'courses.id', '=', 'course_id')->get()->keyBy('course_name');
        $slotsInRoom = [];
        foreach ($this->seat() as $exam => $seats) {
            $this->assertLessThanOrEqual($exams[$exam]->students_number, array_sum($seats));
            foreach ($seats as $room => $students) {
                $this->assertLessThanOrEqual(array_sum($rooms[$room]), $students);
                $slot = ExamSlot::of($exams[$exam]);
                foreach ($slotsInRoom[$room] ?? [] as $other) {
                    $this->assertFalse($slot->overlaps($other), "$room is double-booked");
                }
                $slotsInRoom[$room][] = $slot;
            }
        }
        $this->assertNotEmpty($slotsInRoom);
    }

    /**
     * @return array<string, array<string, int>> students per exam and room, both by name
     */
    private function seat(?Rotation $rotation = null): array
    {
        $rotation ??= $this->rotation;
        $this->post("/rotations/$rotation->id/distributeStudents")->assertRedirect("/rotations/$rotation->id/show");

        return $this->seats($rotation);
    }

    private function seats(Rotation $rotation): array
    {
        return DB::table('course_room_rotation')
            ->join('courses', 'courses.id', '=', 'course_id')
            ->join('rooms', 'rooms.id', '=', 'room_id')
            ->where('rotation_id', $rotation->id)
            ->orderBy('course_id')->orderBy('room_id')
            ->get(['course_name', 'room_name', 'num_student_in_room'])
            ->groupBy('course_name')
            ->map(fn ($rows) => $rows->pluck('num_student_in_room', 'room_name')->all())
            ->all();
    }

    /**
     * @param array<string, array{int, ?int}> $rooms capacity and extra capacity per name
     */
    private function rooms(array $rooms): void
    {
        foreach ($rooms as $name => [$capacity, $extra]) {
            DB::table('rooms')->insert(['room_name' => $name, 'capacity' => $capacity, 'extra_capacity' => $extra, 'faculty_id' => $this->facultyId]);
        }
    }

    private function exam(string $course, int $students, int $year = 1, string $date = '2027-01-11', string $time = '09:00', string $duration = '1:30', ?Rotation $rotation = null): void
    {
        DB::table('course_rotation')->insert([
            'course_id' => DB::table('courses')->insertGetId(['course_name' => $course, 'semester' => 1, 'studing_year' => $year, 'faculty_id' => $this->facultyId]),
            'rotation_id' => ($rotation ?? $this->rotation)->id,
            'date' => $date,
            'time' => "$time:00",
            'duration' => $duration,
            'students_number' => $students,
        ]);
    }

    private function makeRotation(string $name): Rotation
    {
        return Rotation::create(['name' => $name, 'year' => 2027, 'start_date' => '2027-01-10', 'end_date' => '2027-01-30', 'faculty_id' => $this->facultyId]);
    }
}
