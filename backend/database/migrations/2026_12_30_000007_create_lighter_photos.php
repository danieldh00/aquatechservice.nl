<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paths inside /storage/. Both files stay, see App\Domains\Cms\LighterPhoto.
        Schema::create('lighter_photos', function (Blueprint $table): void {
            $table->id();
            $table->string('heavy')->unique();
            $table->string('lighter')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lighter_photos');
    }
};
