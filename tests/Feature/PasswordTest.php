<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Choosing and changing passwords.
 */
class PasswordTest extends TestCase
{
    use RefreshDatabase;

    private User $member;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->member = User::factory()->create(['username' => 'member', 'password' => 'old-password', 'faculty_id' => $facultyId]);
        $this->admin = User::factory()->admin()->create(['username' => 'admin', 'password' => 'admin-password', 'faculty_id' => $facultyId]);
    }

    public function test_a_member_changes_their_password(): void
    {
        $this->actingAs($this->member)->get(route('users.edit', $this->member))->assertOk()->assertSee(route('users.password', $this->member), false);

        // The space at the end belongs to the password: the login form keeps it as well.
        $this->change($this->member, 'new-password ', 'old-password')->assertRedirect(route('users.edit', $this->member))->assertSessionHas('success');

        auth()->logout();
        $this->post('/login', ['username' => 'member', 'password' => 'new-password ']);
        $this->assertAuthenticatedAs($this->member);
    }

    public static function refusedChanges(): array
    {
        return [
            'wrong current password' => [['current_password' => 'wrong'], 'كلمة المرور الحالية غير صحيحة'],
            'no current password' => [['current_password' => ''], 'أدخل كلمة المرور الحالية'],
            'too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'كلمة المرور قصيرة، أدخل 8 أحرف على الأقل'],
            'different confirmation' => [['password_confirmation' => 'other-password'], 'التأكيد لا يطابق كلمة المرور الجديدة'],
            'empty' => [['password' => '', 'password_confirmation' => ''], 'أدخل كلمة المرور الجديدة'],
        ];
    }

    #[DataProvider('refusedChanges')]
    public function test_a_refused_change_says_why(array $input, string $reason): void
    {
        $this->actingAs($this->member)->followingRedirects()
            ->patch(route('users.password', $this->member), $input + ['current_password' => 'old-password', 'password' => 'new-password', 'password_confirmation' => 'new-password'])
            ->assertOk()->assertSee($reason);

        $this->assertPassword('old-password', $this->member);
    }

    public function test_members_cannot_change_the_password_of_others(): void
    {
        $this->actingAs($this->member);
        $this->change($this->admin, 'new-password', 'old-password')->assertForbidden();

        $this->assertPassword('admin-password', $this->admin);
    }

    public function test_a_change_ends_the_other_sessions_of_the_account(): void
    {
        $this->post('/login', ['username' => 'member', 'password' => 'old-password']);
        $this->get(route('users.profile', $this->member))->assertOk();

        $this->member->update(['password' => 'new-password']); // on another device

        auth()->forgetGuards();
        $this->get(route('users.profile', $this->member))->assertRedirect(route('login.show'));
        $this->assertGuest();
    }

    public function test_the_session_that_changed_the_password_stays_open(): void
    {
        $this->post('/login', ['username' => 'member', 'password' => 'old-password']);
        $this->change($this->member, 'new-password', 'old-password')->assertSessionHas('success');

        auth()->forgetGuards();
        $this->get(route('users.edit', $this->member))->assertOk()->assertSee('تم تغيير كلمة المرور.');
    }

    public function test_a_new_account_needs_a_password_of_eight_characters(): void
    {
        $account = ['email' => 'new@example.com', 'username' => 'new', 'role' => 'مهندس', 'faculty_id' => $this->member->faculty_id, 'number_of_observation' => 3, 'city' => 'City', 'property' => '0'];
        $this->actingAs($this->admin);

        foreach ([[], ['password' => 'short']] as $password) {
            $this->post(route('users.store'), $account + $password)->assertSessionHasErrors('password');
        }
        $this->assertDatabaseMissing('users', ['username' => 'new']);

        $this->post(route('users.store'), $account + ['password' => 'long-enough'])->assertSessionHasNoErrors();
        $this->assertPassword('long-enough', User::firstWhere('username', 'new'));
    }

    private function change(User $user, string $password, ?string $current = null): TestResponse
    {
        return $this->patch(route('users.password', $user), ['current_password' => $current, 'password' => $password, 'password_confirmation' => $password]);
    }

    private function assertPassword(string $password, User $user): void
    {
        $this->assertTrue(Hash::check($password, $user->fresh()->password));
    }
}
