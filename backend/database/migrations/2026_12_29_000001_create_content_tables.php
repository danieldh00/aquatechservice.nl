<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The content of the site. The columns follow the forms of the old CMS: every field there is one here. */
return new class extends Migration
{
    public function up(): void
    {
        // For the search of LocationPages, which ignores accents.
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');

        Schema::create('pages', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('meta_title')->nullable();
            $table->text('meta_description')->nullable();
            $table->text('meta_keywords')->nullable();
            $table->string('meta_author')->nullable();
            $table->string('title')->nullable();
            $table->string('title2')->nullable();
            $table->string('title3')->nullable();
            $table->text('text1')->nullable();
            $table->text('text2')->nullable();
            $table->text('text3')->nullable();
            $table->text('text4')->nullable();
            $table->text('text5')->nullable();
            $table->text('text6')->nullable();
            $table->string('image1')->nullable();
            $table->string('image2')->nullable();
            $table->string('image3')->nullable();
            $table->string('image4')->nullable();
            $table->string('image5')->nullable();
            $table->string('image6')->nullable();
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table): void {
            $table->id();
            $table->text('meta_description')->nullable();
            $table->text('meta_keywords')->nullable();
            $table->string('meta_author')->nullable();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('intro')->nullable();
            $table->text('text1')->nullable();
            $table->text('text2')->nullable();
            $table->text('text3')->nullable();
            $table->text('text4')->nullable();
            $table->text('text5')->nullable();
            $table->text('text6')->nullable();
            $table->string('image')->nullable();
            $table->string('image2')->nullable();
            $table->string('image3')->nullable();
            $table->string('image4')->nullable();
            $table->timestamps();
        });

        Schema::create('service_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->index()->constrained()->cascadeOnDelete();
            $table->string('image');
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->text('meta_description')->nullable();
            $table->text('meta_keywords')->nullable();
            $table->string('meta_author')->nullable();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('author')->nullable();
            $table->string('intro')->nullable();
            $table->string('place')->nullable();
            $table->text('text1')->nullable();
            $table->text('text2')->nullable();
            $table->text('text3')->nullable();
            $table->text('text4')->nullable();
            $table->text('text5')->nullable();
            $table->text('text6')->nullable();
            $table->string('image')->nullable();
            $table->timestamps();
        });

        Schema::create('project_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->index()->constrained()->cascadeOnDelete();
            $table->string('image');
            $table->text('text')->nullable();
            $table->timestamps();
        });

        Schema::create('steps', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('text');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['reviews', 'steps', 'project_photos', 'projects', 'service_photos', 'services', 'pages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
