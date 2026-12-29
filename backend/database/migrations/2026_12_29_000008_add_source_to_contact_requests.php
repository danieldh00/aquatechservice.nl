<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_requests', function (Blueprint $table): void {
            // Where the visit started from (App\Domains\Statistics\Source); null when that is not known.
            $table->string('source', 20)->nullable();
            // Name or number of the campaign, for a visit from an advertisement.
            $table->string('campaign', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contact_requests', function (Blueprint $table): void {
            $table->dropColumn(['source', 'campaign']);
        });
    }
};
