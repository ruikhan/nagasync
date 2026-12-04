<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sectoral_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_number', 32)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('barangay_id')->constrained()->restrictOnDelete();
            $table->string('sector_type', 20)->index(); // senior | pwd | solo_parent
            $table->string('status', 30)->default('registry_pending')->index();
            $table->string('full_name');
            $table->date('birth_date');
            $table->string('disability_type', 120)->nullable();
            $table->string('solo_parent_reason', 120)->nullable();
            $table->unsignedTinyInteger('dependents_count')->default(0);
            $table->boolean('is_indigent')->default(false)->index();
            $table->string('id_number', 40)->nullable()->unique();
            $table->date('renewal_due_at')->nullable()->index();
            $table->timestamp('last_reminder_sent_at')->nullable();
            $table->string('pvc_print_status', 20)->default('none'); // none | queued | printed | claimed
            $table->string('remarks', 500)->nullable();
            $table->foreignId('brgy_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('brgy_confirmed_at')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sectoral_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sectoral_registration_id')->constrained()->cascadeOnDelete();
            $table->string('document_label', 120);
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->timestamps();
        });

        Schema::create('sectoral_payrolls', function (Blueprint $table) {
            $table->id();
            $table->string('payroll_code', 32)->unique();
            $table->string('quarter', 16)->index();
            $table->decimal('stipend_amount', 10, 2);
            $table->string('status', 20)->default('open')->index(); // open | completed
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sectoral_payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sectoral_payroll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sectoral_registration_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('barangay_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('status', 20)->default('pending')->index(); // pending | disbursed
            $table->string('disbursement_ref', 64)->nullable();
            $table->foreignId('disbursed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disbursed_at')->nullable();
            $table->timestamps();

            $table->unique(['sectoral_payroll_id', 'sectoral_registration_id'], 'sectoral_payroll_unique_member');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sectoral_payroll_items');
        Schema::dropIfExists('sectoral_payrolls');
        Schema::dropIfExists('sectoral_attachments');
        Schema::dropIfExists('sectoral_registrations');
    }
};
