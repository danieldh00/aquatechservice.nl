<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only totals per day: nothing in here is about one visitor.
        Schema::create('cookie_answers', function (Blueprint $table): void {
            $table->date('day');
            // App\Domains\Statistics\CookieEvent.
            $table->string('event', 10);
            $table->unsignedInteger('times');
            $table->primary(['day', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cookie_answers');
    }
};
