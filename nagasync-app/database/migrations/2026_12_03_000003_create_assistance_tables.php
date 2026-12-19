<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistance_programs', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('module', 20)->index(); // educational | aics
            $table->string('agency', 80);
            $table->string('term', 40)->nullable();
            $table->json('eligible_levels')->nullable();
            $table->json('grant_tiers')->nullable();
            $table->unsignedTinyInteger('household_cap')->nullable();
            $table->decimal('budget_allocated', 12, 2)->default(0);
            $table->decimal('budget_reserved', 12, 2)->default(0);
            $table->decimal('budget_disbursed', 12, 2)->default(0);
            $table->boolean('requires_4ps')->default(false);
            $table->boolean('excludes_national_grant')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('assistance_applications', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_number', 32)->unique();
            $table->foreignId('assistance_program_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('barangay_id')->constrained()->restrictOnDelete();
            $table->string('category', 30)->index(); // educational | medical | burial | food_transport
            $table->boolean('is_emergency')->default(false)->index();
            $table->timestamp('sla_due_at')->nullable()->index();
            $table->string('status', 30)->default('submitted')->index();

            // Beneficiary & eligibility attributes
            $table->string('beneficiary_name');
            $table->string('student_lrn', 20)->nullable()->index();
            $table->string('education_level', 30)->nullable();
            $table->string('school_name')->nullable();
            $table->boolean('has_other_national_grant')->default(false);
            $table->string('supporting_notes', 500)->nullable();
            $table->string('remarks', 500)->nullable();

            // Two-tier workflow state
            $table->foreignId('indigency_document_id')->nullable()->constrained('document_requests')->nullOnDelete();
            $table->foreignId('barangay_endorsed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('barangay_endorsed_at')->nullable();
            $table->json('gis_data')->nullable();
            $table->decimal('grant_amount', 10, 2)->nullable();
            $table->string('payout_mode', 30)->default('cash'); // cash | ewallet | guarantee_letter
            $table->string('partner_facility')->nullable();
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assessed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('disbursed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disbursed_at')->nullable();
            $table->string('disbursement_ref', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('assistance_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistance_application_id')->constrained()->cascadeOnDelete();
            $table->string('document_label', 120);
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistance_attachments');
        Schema::dropIfExists('assistance_applications');
        Schema::dropIfExists('assistance_programs');
    }
};
