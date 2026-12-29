<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A draft of a page can go to the archive. A page that is online cannot: the database refuses that too. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', static fn (Blueprint $table) => $table->softDeletes());
        DB::statement('ALTER TABLE pages ADD CONSTRAINT pages_only_drafts_deleted CHECK (deleted_at IS NULL OR is_draft)');
    }

    /** Without the column every page in the archive would be a draft again, so empty the archive first. */
    public function down(): void
    {
        if (DB::table('pages')->whereNotNull('deleted_at')->exists()) {
            throw new RuntimeException('The archive still has pages.');
        }
        // The constraint goes with the column.
        Schema::table('pages', static function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
