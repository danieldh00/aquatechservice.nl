<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_requests', function (Blueprint $table): void {
            // Made up at the first attempt: the Hub takes a request with the same key only once.
            $table->uuid('hub_key')->nullable();
            // The number the request got there; null as long as the Hub does not have it.
            $table->string('hub_number', 40)->nullable();
            // The next attempt; null before the first one.
            $table->timestamp('hub_due_at')->nullable();
            $table->unsignedSmallInteger('hub_attempts')->default(0);
            $table->string('hub_error', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contact_requests', function (Blueprint $table): void {
            $table->dropColumn(['hub_key', 'hub_number', 'hub_due_at', 'hub_attempts', 'hub_error']);
        });
    }
};
