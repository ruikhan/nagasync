<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Each column is checked first, so a half-finished run can be safely repeated.
        $this->addIfMissing('fee_total', fn (Blueprint $table) => $table->decimal('fee_total', 10, 2)->nullable());
        $this->addIfMissing('fee_breakdown', fn (Blueprint $table) => $table->json('fee_breakdown')->nullable());
        $this->addIfMissing('fee_computed_at', fn (Blueprint $table) => $table->timestamp('fee_computed_at')->nullable());
        $this->addIfMissing('amount_paid', fn (Blueprint $table) => $table->decimal('amount_paid', 10, 2)->nullable());
        $this->addIfMissing('official_receipt_no', fn (Blueprint $table) => $table->string('official_receipt_no', 50)->nullable());
        $this->addIfMissing('released_at', fn (Blueprint $table) => $table->timestamp('released_at')->nullable());
        $this->addIfMissing('released_by', fn (Blueprint $table) => $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete());

        // SHOW COLUMNS and MODIFY ... ENUM only exist in MySQL and MariaDB.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        // If `status` is an ENUM, add 'released' while keeping every existing value.
        $col = DB::selectOne("SHOW COLUMNS FROM document_requests WHERE Field = 'status'");
        if ($col && str_starts_with(strtolower($col->Type), 'enum(')) {
            preg_match_all("/'([^']+)'/", $col->Type, $m);
            $values = array_values(array_unique([...$m[1], 'released']));
            $list = "'" . implode("','", $values) . "'";
            DB::statement("ALTER TABLE document_requests MODIFY status ENUM($list) NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        Schema::table('document_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('released_by');
            $table->dropColumn(['fee_total', 'fee_breakdown', 'fee_computed_at', 'amount_paid', 'official_receipt_no', 'released_at']);
        });
    }

    private function addIfMissing(string $column, Closure $definition): void
    {
        if (! Schema::hasColumn('document_requests', $column)) {
            Schema::table('document_requests', $definition);
        }
    }
};