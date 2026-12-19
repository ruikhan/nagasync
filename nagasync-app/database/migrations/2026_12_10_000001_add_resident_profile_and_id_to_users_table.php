<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('birth_date')->nullable()->after('barangay_id');
            $table->string('civil_status', 30)->nullable()->after('birth_date');
            $table->string('address', 255)->nullable()->after('civil_status');
            $table->unsignedSmallInteger('years_of_residency')->nullable()->after('address');
            $table->unsignedSmallInteger('household_members')->nullable()->after('years_of_residency');
            $table->decimal('monthly_income', 12, 2)->nullable()->after('household_members');
            $table->string('occupation', 120)->nullable()->after('monthly_income');

            $table->string('valid_id_type', 80)->nullable()->after('occupation');
            $table->string('valid_id_path')->nullable()->after('valid_id_type');
            $table->string('valid_id_original_name')->nullable()->after('valid_id_path');
            $table->string('valid_id_mime_type', 100)->nullable()->after('valid_id_original_name');
            $table->unsignedInteger('valid_id_size')->nullable()->after('valid_id_mime_type');

            $table->string('id_photo_path')->nullable()->after('valid_id_size');
            $table->string('id_photo_original_name')->nullable()->after('id_photo_path');
            $table->string('id_photo_mime_type', 100)->nullable()->after('id_photo_original_name');
            $table->unsignedInteger('id_photo_size')->nullable()->after('id_photo_mime_type');

            $table->string('resident_rejection_remarks', 500)->nullable()->after('resident_verified_by');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'birth_date',
                'civil_status',
                'address',
                'years_of_residency',
                'household_members',
                'monthly_income',
                'occupation',
                'valid_id_type',
                'valid_id_path',
                'valid_id_original_name',
                'valid_id_mime_type',
                'valid_id_size',
                'id_photo_path',
                'id_photo_original_name',
                'id_photo_mime_type',
                'id_photo_size',
                'resident_rejection_remarks',
            ]);
        });
    }
};
