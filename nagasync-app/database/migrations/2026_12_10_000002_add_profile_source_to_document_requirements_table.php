<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_requirements', function (Blueprint $table) {
            // When set ('valid_id' | 'id_photo'), a verified resident's registration asset satisfies this item.
            $table->string('profile_source', 30)->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('document_requirements', function (Blueprint $table) {
            $table->dropColumn('profile_source');
        });
    }
};
