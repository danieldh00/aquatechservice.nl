<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The content of the old CMS as it was on 2026-12-29, with the ids it had there. A migration, so that it is put in
 * exactly once and never over later changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        /** @var array<string, list<array<string, mixed>>> $content */
        $content = json_decode((string) file_get_contents(database_path('content/site.json')), true, flags: JSON_THROW_ON_ERROR);
        $now = now();

        foreach ($content as $table => $rows) {
            foreach ($rows as $row) {
                DB::table($table)->insert([...$row, 'created_at' => $now, 'updated_at' => $now]);
            }
            // New rows continue after the highest imported id.
            DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), (SELECT max(id) FROM {$table}))");
        }
    }

    public function down(): void
    {
        // The tables go away with the migration that makes them.
    }
};
