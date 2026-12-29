<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What is deleted in the admin stays in its table, marked with deleted_at. */
return new class extends Migration
{
    private const array TABLES = ['services', 'service_photos', 'projects', 'project_photos', 'steps', 'reviews', 'contact_requests', 'users'];

    /** An archived item does not keep its address from being used again. */
    private const array UNIQUE = ['services' => 'slug', 'projects' => 'slug', 'users' => 'email'];

    public function up(): void
    {
        // One by one: PHPStan reads the columns from here.
        Schema::table('services', static fn (Blueprint $table) => $table->softDeletes());
        Schema::table('service_photos', static fn (Blueprint $table) => $table->softDeletes());
        Schema::table('projects', static fn (Blueprint $table) => $table->softDeletes());
        Schema::table('project_photos', static fn (Blueprint $table) => $table->softDeletes());
        Schema::table('steps', static fn (Blueprint $table) => $table->softDeletes());
        Schema::table('reviews', static fn (Blueprint $table) => $table->softDeletes());
        Schema::table('contact_requests', static fn (Blueprint $table) => $table->softDeletes());
        Schema::table('users', static fn (Blueprint $table) => $table->softDeletes());
        foreach (self::UNIQUE as $name => $column) {
            Schema::table($name, static function (Blueprint $table) use ($column): void {
                $table->dropUnique([$column]);
            });
            DB::statement("CREATE UNIQUE INDEX {$name}_{$column}_unique ON {$name} ({$column}) WHERE deleted_at IS NULL");
        }
    }

    /** Without the column everything in the archive would be on the site again, so empty the archive first. */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (DB::table($name)->whereNotNull('deleted_at')->exists()) {
                throw new RuntimeException("The archive still has items of {$name}.");
            }
        }
        foreach (self::UNIQUE as $name => $column) {
            DB::statement("DROP INDEX {$name}_{$column}_unique");
            Schema::table($name, static function (Blueprint $table) use ($column): void {
                $table->unique($column);
            });
        }
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }
};
