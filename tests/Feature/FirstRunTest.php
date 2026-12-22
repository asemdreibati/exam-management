<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Room;
use App\Models\Rotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * From an empty database to the first rotation, the way a new faculty
 * installs the system.
 */
class FirstRunTest extends TestCase
{
    use RefreshDatabase;

    private const OPTIONS = [
        '--faculty' => 'كلية الهندسة',
        '--department' => ['برمجيات', 'شبكات'],
        '--username' => 'admin',
        '--email' => 'admin@example.com',
    ];

    public function test_setup_creates_the_faculty_its_departments_and_an_admin(): void
    {
        $this->artisan('exam:setup')
            ->expectsQuestion('Faculty name', 'كلية الهندسة')
            ->expectsQuestion('Departments, separated by commas', 'برمجيات, شبكات')
            ->expectsQuestion('Admin username', 'admin')
            ->expectsQuestion('Admin email', 'admin@example.com')
            ->expectsQuestion('Admin password (leave empty to generate one)', 'first-secret')
            ->expectsQuestion('Repeat the password', 'first-secret')
            ->assertSuccessful();

        $faculty = Faculty::sole();
        $this->assertSame('كلية الهندسة', $faculty->name);
        $this->assertSame(['برمجيات', 'شبكات'], $faculty->departments()->orderBy('id')->pluck('name')->all());
        $admin = User::sole();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->faculty->is($faculty));
        $this->assertTrue(Hash::check('first-secret', $admin->password));
        $this->assertSame('', $admin->city);
        $this->actingAs($admin)->get('/users')->assertOk()->assertSee('أعضاء كلية الهندسة')->assertDontSee('المعلوماتية');
    }

    public function test_setup_generates_a_password_when_none_is_given(): void
    {
        $password = $this->setUpWithGeneratedPassword();

        $this->assertSame(16, strlen($password));
        $this->assertTrue(Hash::check($password, User::sole()->password));
    }

    public function test_setup_changes_nothing_when_an_admin_exists(): void
    {
        $this->setUpWithGeneratedPassword();
        $password = User::sole()->password;

        $this->artisan('exam:setup', ['--username' => 'second', '--email' => 'second@example.com'] + self::OPTIONS)
            ->assertFailed();

        $this->assertSame($password, User::sole()->password);
    }

    public function test_setup_changes_nothing_when_the_input_is_invalid(): void
    {
        $this->artisan('exam:setup', ['--email' => 'not an email'] + self::OPTIONS)
            ->expectsQuestion('Admin password (leave empty to generate one)', 'first-secret')
            ->expectsQuestion('Repeat the password', 'mistyped')
            ->assertFailed();

        $this->assertSame(0, User::count());
        $this->assertSame(0, Faculty::count());
        $this->assertSame(0, Department::count());
    }

    public function test_the_first_admin_can_enter_everything_up_to_the_first_rotation(): void
    {
        $password = $this->setUpWithGeneratedPassword();
        $facultyId = Faculty::sole()->id;
        $departmentId = Department::firstWhere('name', 'شبكات')->id;

        $this->post('/login', ['username' => 'admin', 'password' => $password]);
        $this->assertAuthenticated();
        $this->get('/')->assertOk()->assertSee('لا توجد دورة امتحانية بعد');

        $this->get('/rooms/create')->assertOk();
        $this->post('/rooms/create', ['room_name' => 'R1', 'capacity' => 40, 'faculty_id' => $facultyId])
            ->assertRedirect('/rooms/index');
        $this->get('/courses/create')->assertOk()->assertSee('شبكات');
        $this->post('/courses/create', ['course_name' => 'Algorithms', 'studing_year' => 2, 'semester' => 1, 'faculty_id' => $facultyId, 'department_ids' => [$departmentId => $departmentId]])
            ->assertRedirect('/courses');
        $this->get('/users/create')->assertOk()->assertSee('شبكات');
        $this->post('/users/create', ['email' => 'member@example.com', 'username' => 'member', 'password' => 'member-secret', 'role' => 'مهندس', 'temporary_role' => '', 'faculty_id' => $facultyId, 'department_id' => $departmentId, 'number_of_observation' => 5, 'city' => 'City', 'property' => '1'])
            ->assertRedirect('/users');
        $this->get('/rotations/create')->assertOk();
        $this->post('/rotations/create', ['name' => 'الدورة الفصلية الأولى', 'start_date' => '2027-01-10', 'end_date' => '2027-01-30', 'year' => 2027, 'faculty_id' => $facultyId])
            ->assertRedirect('/rotations/index');

        $this->assertSame('R1', Room::sole()->room_name);
        $this->assertSame([$departmentId], Course::sole()->departments->pluck('id')->all());
        $this->assertSame($departmentId, (int) User::firstWhere('username', 'member')->department_id);
        $this->get('/rotations/'.Rotation::sole()->id.'/show')->assertOk();
        $this->get('/')->assertOk()->assertDontSee('لا توجد دورة امتحانية بعد');
        $this->get('/users')->assertOk();
    }

    /**
     * Run the command without prompts and return the password it printed.
     */
    private function setUpWithGeneratedPassword(): string
    {
        $this->assertSame(0, Artisan::call('exam:setup', self::OPTIONS + ['--no-interaction' => true]));
        $this->assertSame(1, preg_match('/^Password: (\S+)$/m', Artisan::output(), $match));

        return $match[1];
    }
}
