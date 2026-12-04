<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disaster_events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('incident_code', 60)->nullable();
            $table->string('event_type', 30)->default('typhoon');
            $table->string('severity', 30)->default('alert');
            $table->string('status', 30)->default('active');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['status', 'started_at']);
        });

        Schema::create('damage_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disaster_event_id')->constrained('disaster_events')->cascadeOnDelete();
            $table->foreignId('household_id')->nullable()->constrained('households')->nullOnDelete();
            $table->foreignId('barangay_id')->constrained('barangays')->cascadeOnDelete();
            $table->foreignId('reported_by')->constrained('users')->cascadeOnDelete();
            $table->string('damage_level', 30)->default('minor');
            $table->string('evacuation_status', 30)->default('home');
            $table->string('evac_center_name')->nullable();
            $table->decimal('gps_lat', 10, 7)->nullable();
            $table->decimal('gps_lng', 10, 7)->nullable();
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('synced_from_offline')->default(false);
            $table->timestamp('reported_at')->nullable();
            $table->timestamps();

            $table->index(['disaster_event_id', 'barangay_id']);
            $table->index(['damage_level', 'evacuation_status']);
        });

        Schema::create('relief_waves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disaster_event_id')->constrained('disaster_events')->cascadeOnDelete();
            $table->foreignId('barangay_id')->nullable()->constrained('barangays')->nullOnDelete();
            $table->string('wave_name');
            $table->string('pack_contents')->nullable();
            $table->unsignedInteger('total_packs_allocated')->default(0);
            $table->unsignedInteger('packs_distributed')->default(0);
            $table->decimal('unit_cost', 10, 2)->default(0);
            $table->string('status', 30)->default('open');
            $table->timestamp('opened_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['disaster_event_id', 'status']);
        });

        Schema::create('relief_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('relief_wave_id')->constrained('relief_waves')->cascadeOnDelete();
            $table->foreignId('household_id')->constrained('households')->cascadeOnDelete();
            $table->foreignId('distributed_by')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('packs_count')->default(1);
            $table->string('claim_method', 30)->default('qr_scan');
            $table->timestamp('claimed_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['relief_wave_id', 'household_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('relief_claims');
        Schema::dropIfExists('relief_waves');
        Schema::dropIfExists('damage_reports');
        Schema::dropIfExists('disaster_events');
    }
};
