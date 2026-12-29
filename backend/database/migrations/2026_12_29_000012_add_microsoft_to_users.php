<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // The fixed IDs of the linked Microsoft account; its name can change and is only shown.
            $table->uuid('microsoft_tenant_id')->nullable();
            $table->uuid('microsoft_id')->nullable();
            $table->string('microsoft_name')->nullable();
            $table->unique(['microsoft_tenant_id', 'microsoft_id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['microsoft_tenant_id', 'microsoft_id']);
            $table->dropColumn(['microsoft_tenant_id', 'microsoft_id', 'microsoft_name']);
        });
    }
};
