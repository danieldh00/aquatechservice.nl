<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The blocks of a page that is made in the page builder. The texts in `pages` stay, so a page can go back to them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_layouts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->unique()->constrained('pages')->cascadeOnDelete();
            $table->jsonb('draft')->nullable();
            $table->jsonb('published')->nullable();
            $table->jsonb('previous')->nullable();
            $table->boolean('live')->default(false);
            $table->unsignedBigInteger('version');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_layouts');
    }
};
