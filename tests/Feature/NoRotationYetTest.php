<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Room;
use App\Models\Rotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A new installation has no rotation, and deleting the only one leaves the
 * system in the same state. Everything needed to create the first rotation
 * has to work without one.
 */
class NoRotationYetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->admin = User::factory()->admin()->create(['faculty_id' => $facultyId]);
        $this->member = User::factory()->create(['faculty_id' => $facultyId, 'role' => 'دكتور']);
        DB::table('courses')->insert(['id' => 1, 'course_name' => 'Algorithms', 'semester' => 1, 'studing_year' => 2, 'faculty_id' => $facultyId]);
        DB::table('rooms')->insert(['id' => 1, 'room_name' => 'R1', 'capacity' => 40, 'faculty_id' => $facultyId]);
    }

    public static function adminPages(): array
    {
        return [
            'home' => ['/'],
            'users' => ['/users'],
            'users search' => ['/users/search?se=a'],
            'create user' => ['/users/create'],
            'show user' => ['/users/{member}/show'],
            'edit user' => ['/users/{member}/edit'],
            'user profile' => ['/users/{member}/profile'],
            'user observations' => ['/users/{member}/observations'],
            'user objections' => ['/objections/user/{member}/index'],
            'add teaching courses' => ['/users/{member}/create_user_courses'],
            'edit teaching courses' => ['/users/{member}/edit_user_courses'],
            'courses' => ['/courses'],
            'create course' => ['/courses/create'],
            'edit course' => ['/courses/1/edit'],
            'rooms' => ['/rooms/index'],
            'create room' => ['/rooms/create'],
            'edit room' => ['/rooms/1/edit'],
            'rotations' => ['/rotations/index'],
            'create rotation' => ['/rotations/create'],
        ];
    }

    #[DataProvider('adminPages')]
    public function test_page_renders_for_an_admin(string $uri): void
    {
        $this->actingAs($this->admin)->get($this->uri($uri))->assertOk();
    }

    public static function memberPages(): array
    {
        return [
            'home' => ['/'],
            'users' => ['/users'],
            'own profile' => ['/users/{member}/profile'],
            'own account' => ['/users/{member}/edit'],
            'own observations' => ['/users/{member}/observations'],
            'own objections' => ['/objections/user/{member}/index'],
        ];
    }

    #[DataProvider('memberPages')]
    public function test_page_renders_for_a_member(string $uri): void
    {
        $this->actingAs($this->member)->get($this->uri($uri))->assertOk();
    }

    public function test_an_inactive_member_can_open_the_home_page(): void
    {
        $this->member->update(['is_active' => 0, 'number_of_observation' => 0]);

        $this->actingAs($this->member)->get('/')->assertOk();
    }

    public function test_a_member_can_be_deactivated_and_activated_again(): void
    {
        $this->actingAs($this->admin)->patch("/users/{$this->member->id}/isActive")->assertRedirect('/users');
        $this->assertSame(0, (int) $this->member->fresh()->is_active);

        $this->actingAs($this->admin)->patch("/users/{$this->member->id}/isActive")->assertRedirect('/users');
        $this->assertSame(1, (int) $this->member->fresh()->is_active);
    }

    private function uri(string $uri): string
    {
        return str_replace('{member}', $this->member->id, $uri);
    }
}
