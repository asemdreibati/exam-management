<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Databases created before 2026-12-22 lack the unique keys their foreign keys
 * refer to. They work, but a dump of them cannot be loaded into MySQL 8.4.
 */
return new class extends Migration
{
    private const KEYS = [
        'course_rotation' => ['rotation_id', 'course_id'],
        'course_room_rotation' => ['rotation_id', 'course_id', 'room_id'],
    ];

    public function up(): void
    {
        foreach (self::KEYS as $table => $columns) {
            if (! Schema::hasIndex($table, $columns, 'unique')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->unique($columns));
            }
        }
    }

    public function down(): void
    {
        // The tables are created with these keys now, so there is nothing to undo.
    }
};
