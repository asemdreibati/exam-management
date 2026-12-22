<?php

namespace Tests\Feature;

use App\Models\Rotation;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UsersListTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_shows_the_role_each_member_was_chosen_for(): void
    {
        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $admin = User::factory()->admin()->create(['faculty_id' => $facultyId]);
        [$head, $secretary, $both, $observer, $inactive] = User::factory()->count(5)->create(['faculty_id' => $facultyId])->all();
        $inactive->update(['is_active' => 0]);
        $rotation = Rotation::create([
            'name' => 'Main', 'year' => 2026, 'faculty_id' => $facultyId, 'start_date' => '2026-01-10', 'end_date' => '2026-01-20',
        ]);

        // The boxes of the form: 1 for head of a room, 2 for secretary.
        $this->actingAs($admin)->post("/rotations/$rotation->id/initial_members", ['users' => [
            $head->id => ['1' => 'on'],
            $secretary->id => ['2' => 'on'],
            $both->id => ['1' => 'on', '2' => 'on'],
        ]])->assertRedirect("/rotations/$rotation->id/show");

        $this->assertSame([
            $head->id => 'رئيس قاعة',
            $secretary->id => 'أمين سر - مراقب',
            $both->id => 'رئيس قاعة - أمين سر',
            $observer->id => 'مراقب',
            $inactive->id => '',
        ], $this->rolesInTheList([$head, $secretary, $both, $observer, $inactive]));
    }

    public function test_the_dialog_with_all_names_has_every_member_once(): void
    {
        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $admin = User::factory()->admin()->create(['faculty_id' => $facultyId]);
        User::factory()->count(12)->create(['faculty_id' => $facultyId]);

        $names = [];
        foreach ($this->actingAs($admin)->usersPage()->query("//div[@id='usersList']//div[@class='user']") as $member) {
            $names[] = trim($member->textContent);
        }

        $this->assertSame(User::orderBy('id')->pluck('username')->all(), $names);
    }

    public function test_the_number_of_observations_is_set_for_a_role_or_for_everybody(): void
    {
        $facultyId = DB::table('faculties')->insertGetId(['name' => 'Faculty']);
        $admin = User::factory()->admin()->create(['faculty_id' => $facultyId, 'username' => 'admin', 'role' => 'موظف إداري', 'number_of_observation' => 1]);
        User::factory()->create(['faculty_id' => $facultyId, 'username' => 'doctor', 'role' => 'دكتور', 'number_of_observation' => 1]);
        User::factory()->create(['faculty_id' => $facultyId, 'username' => 'engineer', 'role' => 'مهندس', 'property' => 'عضو هيئة فنية', 'number_of_observation' => 1]);

        foreach ([
            ['دكتور', 5, ['admin' => 1, 'doctor' => 5, 'engineer' => 1]],
            ['عضو هيئة فنية', 6, ['admin' => 1, 'doctor' => 5, 'engineer' => 6]],
            ['all_users', 7, ['admin' => 7, 'doctor' => 7, 'engineer' => 7]],
        ] as [$role, $number, $expected]) {
            $this->actingAs($admin)->patch('/users/setObservations', ['role_user' => $role, 'reset_vlaue' => $number])->assertSessionHas('success');
            $this->assertEquals($expected, User::orderBy('username')->pluck('number_of_observation', 'username')->all());
        }
    }

    /**
     * @param User[] $users
     * @return array<int, string>
     */
    private function rolesInTheList(array $users): array
    {
        $page = $this->usersPage();

        $roles = [];
        foreach ($users as $user) {
            $roles[$user->id] = trim($page->query("//tr[@id='$user->id']//span[contains(@class, 'bg-dark')]")->item(0)->textContent);
        }

        return $roles;
    }

    private function usersPage(): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$this->get('/users')->assertOk()->getContent());

        return new DOMXPath($document);
    }
}
