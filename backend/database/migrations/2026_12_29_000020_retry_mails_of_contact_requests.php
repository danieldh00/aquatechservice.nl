<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_requests', function (Blueprint $table): void {
            // When the mail is sent, or tried again. Null: nothing to do, also for a request that the previous release took in,
            // because that one mails it itself.
            $table->timestamp('mail_due_at')->nullable()->index();
            $table->unsignedSmallInteger('mail_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('contact_requests', function (Blueprint $table): void {
            $table->dropColumn(['mail_due_at', 'mail_attempts']);
        });
    }
};
