<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Figures of Microsoft Clarity, kept because Clarity only hands out the last days. One row for the whole site
        // (ClarityDay::SITE) and one per page; an address outside the sitemap has the path ''.
        Schema::create('clarity_days', function (Blueprint $table): void {
            $table->date('day');
            $table->string('path');
            $table->unsignedInteger('sessions');
            // Percent of the page, already times the sessions, so that days can be added up.
            $table->float('scroll');
            $table->unsignedInteger('seconds');
            // Sessions in which this happened at least once.
            $table->unsignedInteger('dead_clicks');
            $table->unsignedInteger('rage_clicks');
            $table->unsignedInteger('quick_backs');
            $table->unsignedInteger('errors');
            $table->primary(['day', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clarity_days');
    }
};
