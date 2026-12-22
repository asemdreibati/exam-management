<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public function test_a_database_without_the_unique_keys_gets_them(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('MySQL and MariaDB cannot take back a change to the tables after the test.');
        }

        $keys = ['course_rotation' => ['rotation_id', 'course_id'], 'course_room_rotation' => ['rotation_id', 'course_id', 'room_id']];
        foreach ($keys as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropUnique($columns));
        }
        DB::table('migrations')->where('migration', '2026_12_22_000000_add_unique_keys_for_foreign_keys')->delete();

        $this->artisan('migrate')->assertSuccessful();

        foreach ($keys as $table => $columns) {
            $this->assertTrue(Schema::hasIndex($table, $columns, 'unique'), $table);
        }
    }
}
