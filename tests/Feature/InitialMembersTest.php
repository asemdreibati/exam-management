<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The members who take part in a rotation as heads of rooms or secretaries.
 */
class InitialMembersTest extends TestCase
{
    use RefreshDatabase;

    private Rotation $rotation;
    /** @var array<string, int> */
    private array $members = ['deleted' => 999];

    protected function setUp(): void
    {
        parent::setUp();

        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $this->rotation = Rotation::create(['name' => 'Main', 'year' => 2026, 'faculty_id' => $facultyId, 'start_date' => '2026-06-01', 'end_date' => '2026-06-20']);
        foreach (['doctor', 'engineer', 'clerk'] as $name) {
            $this->members[$name] = User::factory()->create(['username' => $name, 'faculty_id' => $facultyId])->id;
        }

        $this->actingAs(User::factory()->admin()->create(['faculty_id' => $facultyId]));
    }

    public function test_the_list_can_be_created_and_changed(): void
    {
        $this->save('post', 'store', ['doctor' => [1 => 'on'], 'engineer' => [1 => 'on', 2 => 'on']])
            ->assertRedirect(route('rotations.program.show', $this->rotation))->assertSessionHas('success');
        $this->assertMembers(heads: ['doctor', 'engineer'], secretaries: ['engineer']);

        $this->save('patch', 'update', ['engineer' => [2 => 'on'], 'clerk' => [2 => 'on']])->assertSessionHas('success');
        $this->assertMembers(heads: [], secretaries: ['clerk', 'engineer']);
    }

    public function test_the_first_form_can_be_submitted_again(): void
    {
        $this->save('post', 'store', ['doctor' => [1 => 'on'], 'clerk' => [2 => 'on']]);
        $this->save('post', 'store', ['doctor' => [1 => 'on'], 'engineer' => [2 => 'on']])->assertSessionHas('success');

        $this->assertMembers(heads: ['doctor'], secretaries: ['engineer']);
    }

    public function test_a_member_who_was_deleted_does_not_cost_the_others(): void
    {
        $this->save('post', 'store', ['doctor' => [1 => 'on'], 'clerk' => [2 => 'on']]);

        $this->save('patch', 'update', ['deleted' => [1 => 'on'], 'doctor' => [1 => 'on'], 'clerk' => [2 => 'on']])->assertSessionHas('success');

        $this->assertMembers(heads: ['doctor'], secretaries: ['clerk']);
    }

    public function test_an_empty_list_is_refused(): void
    {
        $this->save('post', 'store', ['doctor' => [1 => 'on']]);

        foreach (['store' => 'post', 'update' => 'patch'] as $action => $method) {
            $this->save($method, $action, [])->assertSessionHas('warning');
            $this->assertMembers(heads: ['doctor'], secretaries: []);
        }
    }

    public function test_a_doctor_who_takes_part_again_is_a_head_of_a_room(): void
    {
        $doctor = User::find($this->members['doctor']);
        $doctor->update(['role' => 'دكتور']);
        $this->patch(route('users.isActive', $doctor))->assertSessionHas('success');
        $this->assertFalse((bool) $doctor->fresh()->is_active);

        // A page that was opened earlier can still put them on the list.
        $this->save('post', 'store', ['doctor' => [2 => 'on']]);
        $this->patch(route('users.isActive', $doctor))->assertSessionHas('success');

        $this->assertTrue((bool) $doctor->fresh()->is_active);
        $this->assertMembers(heads: ['doctor'], secretaries: []);
    }

    private function save(string $method, string $action, array $roles)
    {
        session()->forget(['success', 'warning']);
        $users = collect($roles)->mapWithKeys(fn (array $boxes, string $name) => [$this->members[$name] => $boxes])->all();

        return $this->$method(route("rotations.{$action}_initial_members", $this->rotation), array_filter(['users' => $users]));
    }

    private function assertMembers(array $heads, array $secretaries): void
    {
        $this->assertSame($heads, $this->rotation->roomHeads()->orderBy('username')->pluck('username')->all());
        $this->assertSame($secretaries, $this->rotation->secretaries()->orderBy('username')->pluck('username')->all());
    }
}
