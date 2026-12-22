<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use App\Services\Distribution\DistributionWriter;
use App\Services\Distribution\MembersDistributor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\DistributionScenario;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every page renders for an admin on a rotation with a saved distribution,
 * and logging in works. Guards against framework and package upgrades
 * breaking views, routes or authentication.
 */
class PageSmokeTest extends TestCase
{
    use RefreshDatabase;

    private Rotation $rotation;
    private User $admin;
    private int $memberId;
    private int $courseId;
    private int $roomId;

    protected function setUp(): void
    {
        parent::setUp();

        $scenario = DistributionScenario::random(1);
        $this->rotation = $scenario->build();
        $result = app(MembersDistributor::class)->distribute($this->rotation);
        (new DistributionWriter())->save($this->rotation, $result);

        $this->admin = User::factory()->admin()->create(['faculty_id' => $this->rotation->faculty_id]);
        $this->memberId = $scenario->userId('H1');
        $this->courseId = $scenario->courseId('C1');
        $this->roomId = DB::table('course_room_rotation')->where('course_id', $this->courseId)->value('room_id');
    }

    public static function pages(): array
    {
        return [
            'home' => ['home.index', []],
            'users' => ['users.index', []],
            'users search' => ['users.search', ['se' => 'H']],
            'create user' => ['users.create', []],
            'show user' => ['users.show', ['user' => 'member']],
            'edit user' => ['users.edit', ['user' => 'member']],
            'user profile' => ['users.profile', ['user' => 'member']],
            'user observations' => ['users.observations', ['user' => 'member']],
            'add teaching courses' => ['users.create_user_courses', ['user' => 'member']],
            'edit teaching courses' => ['users.edit_user_courses', ['user' => 'member']],
            'courses' => ['courses.index', []],
            'create course' => ['courses.create', []],
            'edit course' => ['courses.edit', ['course' => 'course']],
            'rooms' => ['rooms.index', []],
            'create room' => ['rooms.create', []],
            'edit room' => ['rooms.edit', ['room' => 'room']],
            'rotations' => ['rotations.index', []],
            'create rotation' => ['rotations.create', []],
            'edit rotation' => ['rotations.edit', ['rotation' => 'rotation']],
            'exam program' => ['rotations.program.show', ['rotation' => 'rotation']],
            'add course to program' => ['rotations.program.add_course_to_the_program', ['rotation' => 'rotation']],
            'program course' => ['rotations.course.show', ['rotation' => 'rotation', 'course' => 'course']],
            'edit program course' => ['rotations.course.edit', ['rotation' => 'rotation', 'course' => 'course']],
            'course room' => ['rotations.get_room_for_course', ['rotation' => 'rotation', 'course' => 'course', 'specific_room' => 'room']],
            'initial members' => ['rotations.create_initial_members', ['rotation' => 'rotation']],
            'edit initial members' => ['rotations.edit_initial_members', ['rotation' => 'rotation']],
            'create objections' => ['rotations.objections.create', ['rotation' => 'rotation', 'user' => 'member']],
            'edit objections' => ['rotations.objections.edit', ['rotation' => 'rotation', 'user' => 'member']],
            'user objections' => ['objections.user.index', ['user' => 'member']],
            'user objections in rotation' => ['objections.user.show', ['rotation' => 'rotation', 'user' => 'member']],
            'user observations in rotation' => ['rotations.observations.user.show', ['rotation' => 'rotation', 'user' => 'member']],
        ];
    }

    #[DataProvider('pages')]
    public function test_page_renders_for_admin(string $route, array $parameters): void
    {
        $this->actingAs($this->admin)
            ->get(route($route, $this->resolve($parameters)))
            ->assertOk()
            // No page may carry a password hash or a "remember me" token in its source.
            ->assertDontSee('$2y$', false)
            ->assertDontSee('remember_token', false);
    }

    #[DataProvider('pages')]
    public function test_every_dialog_button_opens_its_own_dialog(string $route, array $parameters): void
    {
        $page = new \DOMDocument();
        @$page->loadHTML($this->actingAs($this->admin)->get(route($route, $this->resolve($parameters)))->getContent());
        $xpath = new \DOMXPath($page);

        $wrong = [];
        foreach ($xpath->query('//*[@data-bs-toggle="modal"]') as $button) {
            $id = ltrim($button->getAttribute('data-bs-target') ?: $button->getAttribute('href'), '#');
            $dialogs = $xpath->query("//*[@id='$id']")->length;
            // The browser opens the first element with the id, whatever the button is next to.
            if ($dialogs !== 1) {
                $wrong[$id] = "$id: $dialogs dialogs";
            }
        }

        $this->assertSame([], $wrong);
    }

    public function test_delete_buttons_post_to_the_delete_routes(): void
    {
        $this->actingAs($this->admin)
            ->get(route('users.index'))
            ->assertSee('action="' . route('users.destroy', User::orderBy('id')->first()) . '"', false);

        // An exam can be deleted from the program page until staff are assigned.
        DB::table('course_room_rotation_user')->delete();
        $this->actingAs($this->admin)
            ->get(route('rotations.program.show', $this->rotation))
            ->assertSee('action="' . route('rotations.course.delete_course_from_program', [$this->rotation, $this->courseId]) . '"', false);
    }

    public function test_observations_export_downloads_a_spreadsheet(): void
    {
        $this->actingAs($this->admin)
            ->get(route('observations.export', $this->rotation))
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_login_page_renders_for_guests(): void
    {
        $this->get(route('login.show'))->assertOk();
    }

    public function test_member_can_log_in_with_username_or_email(): void
    {
        $user = User::factory()->create(['faculty_id' => $this->rotation->faculty_id, 'password' => 'secret-pass']);

        $this->post(route('login.perform'), ['username' => $user->username, 'password' => 'secret-pass'])->assertRedirect();
        $this->assertAuthenticatedAs($user);

        auth()->logout();
        $this->post(route('login.perform'), ['username' => $user->email, 'password' => 'secret-pass'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_existing_password_hash_keeps_working_after_login_and_save(): void
    {
        // Production hashes were made by the old mutator: bcrypt with cost 10,
        // the cost that config/hashing.php uses outside the tests.
        $legacyHash = password_hash('secret-pass', PASSWORD_BCRYPT, ['cost' => 10]);
        $user = User::factory()->create(['faculty_id' => $this->rotation->faculty_id]);
        DB::table('users')->where('id', $user->id)->update(['password' => $legacyHash]);
        Hash::setRounds(10);

        $this->post(route('login.perform'), ['username' => $user->username, 'password' => 'secret-pass'])->assertRedirect();
        $this->assertAuthenticatedAs($user);

        $user->refresh()->update(['city' => 'جبلة']);
        $this->assertSame($legacyHash, $user->fresh()->password);
    }

    public function test_a_password_keeps_working_when_the_hash_cost_changes(): void
    {
        $user = User::factory()->create(['faculty_id' => $this->rotation->faculty_id, 'password' => 'secret-pass']);
        $oldHash = $user->password;
        Hash::setRounds(5);

        // The first login stores a new hash; the second one uses it.
        foreach ([1, 2] as $login) {
            $this->post(route('login.perform'), ['username' => $user->username, 'password' => 'secret-pass']);
            $this->assertAuthenticatedAs($user);
            auth()->logout();
            $this->assertNotSame($oldHash, $user->fresh()->password);
        }
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['faculty_id' => $this->rotation->faculty_id, 'password' => 'secret-pass']);

        $this->post(route('login.perform'), ['username' => $user->username, 'password' => 'wrong'])->assertRedirect('login');
        $this->assertGuest();
    }

    private function resolve(array $parameters): array
    {
        $values = [
            'member' => $this->memberId,
            'course' => $this->courseId,
            'room' => $this->roomId,
            'rotation' => $this->rotation->id,
        ];

        return array_map(fn ($value) => $values[$value] ?? $value, $parameters);
    }
}
