<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether a page whose name does not start with "hvtberegening_" is on the sitemap too; null as long as nobody chose. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', static fn (Blueprint $table) => $table->boolean('on_sitemap')->nullable());
    }

    public function down(): void
    {
        Schema::table('pages', static fn (Blueprint $table) => $table->dropColumn('on_sitemap'));
    }
};
