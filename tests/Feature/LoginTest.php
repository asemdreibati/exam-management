<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Failed logins take at least 0.2 seconds, so that the time does not tell whether the account exists.
        config(['auth.timebox_duration' => 0]);
        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->user = User::factory()->create(['username' => 'member', 'email' => 'member@example.com', 'password' => 'right-password', 'faculty_id' => $facultyId]);
    }

    public function test_the_username_and_the_email_both_work(): void
    {
        foreach (['member', 'member@example.com'] as $name) {
            $this->login($name, 'right-password')->assertRedirect('/');
            $this->assertAuthenticatedAs($this->user);
            auth()->logout();
        }
    }

    public function test_the_form_says_why_the_login_failed(): void
    {
        $this->followingRedirects()->login('member', 'wrong')->assertOk()
            ->assertSee('These credentials do not match our records.')
            ->assertSee('value="member"', false);
        $this->assertGuest();
    }

    public function test_five_failures_block_the_account_for_a_minute(): void
    {
        $this->failTimes(5);
        $this->login('member', 'right-password')->assertSessionHasErrors('username');
        $this->assertStringStartsWith('Too many login attempts.', session('errors')->first('username'));
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->login('member', 'right-password')->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_the_email_is_not_a_second_chance(): void
    {
        $this->failTimes(5);

        $this->login('member@example.com', 'right-password');
        $this->assertGuest();
    }

    public function test_a_block_does_not_affect_other_accounts_or_addresses(): void
    {
        $other = User::factory()->create(['username' => 'other', 'password' => 'right-password', 'faculty_id' => $this->user->faculty_id]);
        $this->failTimes(5);

        $this->login('other', 'right-password');
        $this->assertAuthenticatedAs($other);
        auth()->logout();

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->login('member', 'right-password');
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_signing_in_resets_the_count(): void
    {
        for ($i = 0; $i < 2; $i++) {
            $this->failTimes(4);
            $this->login('member', 'right-password');
            $this->assertAuthenticated();
            auth()->logout();
        }
    }

    public function test_one_address_cannot_try_many_accounts(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->login("guess-$i", 'password')->assertRedirect();
        }

        $this->login('member', 'right-password')->assertTooManyRequests();
    }

    public function test_only_text_is_accepted(): void
    {
        $this->post('/login', ['username' => ['member'], 'password' => ['x']])->assertSessionHasErrors(['username', 'password']);
    }

    private function login(string $name, string $password): TestResponse
    {
        return $this->from('/login')->post('/login', ['username' => $name, 'password' => $password]);
    }

    private function failTimes(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->login('member', 'wrong')->assertSessionHasErrors(['username' => 'These credentials do not match our records.']);
        }
    }
}
