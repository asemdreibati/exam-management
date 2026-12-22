<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExistingDatabaseMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_tables_that_exist_without_a_migration_record_do_not_stop_migrate(): void
    {
        $migration = '2021_09_07_112352_create_permission_tables';
        DB::table('permissions')->insert(['name' => 'kept', 'guard_name' => 'web']);
        DB::table('migrations')->where('migration', $migration)->delete();

        $this->artisan('migrate')->assertSuccessful();

        $this->assertDatabaseHas('migrations', ['migration' => $migration]);
        $this->assertDatabaseHas('permissions', ['name' => 'kept']);
    }
}
