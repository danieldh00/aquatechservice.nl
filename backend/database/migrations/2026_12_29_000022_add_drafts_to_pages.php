<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A page that visitors do not see yet. Every page that is there already stays online. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', static function (Blueprint $table): void {
            $table->boolean('is_draft')->default(false);
        });
    }

    /** Without the column every draft would be on the site, so put them online or remove them first. */
    public function down(): void
    {
        if (DB::table('pages')->where('is_draft', true)->exists()) {
            throw new RuntimeException('There are still drafts of pages.');
        }
        Schema::table('pages', static function (Blueprint $table): void {
            $table->dropColumn('is_draft');
        });
    }
};
