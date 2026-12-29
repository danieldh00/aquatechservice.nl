<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Both encrypted with the key of the app. Without a secret the user has no MFA yet.
            $table->text('mfa_secret')->nullable();
            $table->text('mfa_recovery_codes')->nullable();
            // The half minute of the last code that was used, so that a code works only once.
            $table->bigInteger('mfa_last_step')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['mfa_secret', 'mfa_recovery_codes', 'mfa_last_step']);
        });
    }
};
