<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistance_programs', function (Blueprint $table) {
            $table->string('tier_scope', 30)->nullable()->after('agency');
            $table->json('required_documents')->nullable()->after('grant_tiers');
        });

        Schema::table('assistance_applications', function (Blueprint $table) {
            $table->string('release_schedule_status', 20)->default('tba')->after('payout_mode');
            $table->string('release_announcement', 255)->nullable()->after('release_schedule_status');
            $table->string('landbank_card_last4', 4)->nullable()->after('release_announcement');
        });
    }

    public function down(): void
    {
        Schema::table('assistance_applications', function (Blueprint $table) {
            $table->dropColumn(['release_schedule_status', 'release_announcement', 'landbank_card_last4']);
        });

        Schema::table('assistance_programs', function (Blueprint $table) {
            $table->dropColumn(['tier_scope', 'required_documents']);
        });
    }
};
