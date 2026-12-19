<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEPARTMENTS = ['zoning', 'health', 'engineering', 'bfp'];
    private const PERMIT_TYPES = ['Business Permit (New)', 'Business Permit (Renewal)'];

    public function up(): void
    {
        Schema::create('business_endorsements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_request_id')->constrained()->cascadeOnDelete();
            $table->string('department', 20);
            $table->string('status', 20)->default('pending')->index();
            $table->string('remarks', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['document_request_id', 'department']);
        });

        // Backfill endorsements for any existing business permit requests
        $permits = DB::table('document_requests')
            ->whereIn('document_type', self::PERMIT_TYPES)
            ->get(['id', 'status']);

        $now = now();
        foreach ($permits as $permit) {
            $status = in_array($permit->status, ['approved', 'released'], true) ? 'cleared' : 'pending';
            foreach (self::DEPARTMENTS as $dept) {
                DB::table('business_endorsements')->insertOrIgnore([
                    'document_request_id' => $permit->id,
                    'department'          => $dept,
                    'status'              => $status,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('business_endorsements');
    }
};
