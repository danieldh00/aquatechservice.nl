<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only the number, nothing of the visitor: enough to keep a new import from bringing a deleted request back.
        Schema::create('deleted_old_contact_requests', function (Blueprint $table): void {
            $table->unsignedInteger('old_id')->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_old_contact_requests');
    }
};
