<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only totals per day: nothing in here is about one visitor.
        Schema::create('page_views', function (Blueprint $table): void {
            $table->date('day');
            // As in the sitemap with a slash in front; empty for every other address.
            $table->string('path');
            // Where a visit started from (App\Domains\Statistics\Source); empty for a next page of the same visit.
            $table->string('source', 20);
            $table->unsignedInteger('views');
            $table->primary(['day', 'path', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_views');
    }
};
