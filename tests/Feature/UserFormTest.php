<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserFormTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $facultyId;
    private int $departmentId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->departmentId = DB::table('departments')->insertGetId(['id' => 41, 'name' => 'Networks', 'faculty_id' => $this->facultyId]);
        $this->admin = User::factory()->admin()->create(['faculty_id' => $this->facultyId, 'username' => 'exam-office']);
    }

    public function test_the_forms_list_the_departments_of_this_installation(): void
    {
        $member = User::factory()->create(['faculty_id' => $this->facultyId, 'department_id' => $this->departmentId]);

        $this->actingAs($this->admin)->get('/users/create')->assertOk()
            ->assertSee('<option value="41" >Networks</option>', false);
        $this->actingAs($this->admin)->get("/users/$member->id/edit")->assertOk()
            ->assertSee('<option value="41" selected>Networks</option>', false);
    }

    public function test_a_user_is_saved_with_their_department(): void
    {
        $this->actingAs($this->admin)->post('/users/create', $this->form(['department_id' => 41]))->assertRedirect('/users');
        $member = User::firstWhere('username', 'member');
        $this->assertSame(41, (int) $member->department_id);

        $this->actingAs($this->admin)->patch("/users/$member->id/update", $this->form(['department_id' => '']))->assertRedirect('/users');
        $this->assertNull($member->fresh()->department_id);
    }

    public function test_an_unknown_department_or_faculty_is_refused(): void
    {
        $this->actingAs($this->admin)->post('/users/create', $this->form(['department_id' => 1]))->assertSessionHasErrors('department_id');
        $this->actingAs($this->admin)->post('/users/create', $this->form(['faculty_id' => 999]))->assertSessionHasErrors('faculty_id');

        $this->assertNull(User::firstWhere('username', 'member'));
    }

    public function test_every_admin_sees_the_tools_the_server_lets_them_use(): void
    {
        $member = User::factory()->create(['faculty_id' => $this->facultyId]);

        $this->actingAs($this->admin)->get('/users')->assertOk()
            ->assertSee("isActiveForm$member->id", false)
            ->assertSee(route('users.setObservations'), false);
        $this->actingAs($member)->get('/users')->assertOk()
            ->assertDontSee("isActiveForm$member->id", false)
            ->assertDontSee(route('users.setObservations'), false);
    }

    private function form(array $fields): array
    {
        return $fields + [
            'email' => 'member@example.com',
            'username' => 'member',
            'password' => 'member-secret',
            'role' => 'مهندس',
            'temporary_role' => '',
            'faculty_id' => $this->facultyId,
            'department_id' => '',
            'number_of_observation' => 5,
            'city' => 'City',
            'property' => '1',
        ];
    }
}
