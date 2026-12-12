<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_renewal_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('book_loan_id')->constrained()->cascadeOnDelete();
            $table->string('idempotency_key', 64)->unique();
            $table->timestamps();
        });

        // Preserve the one key per loan that the previous implementation stored.
        DB::table('book_loans')
            ->whereNotNull('last_renewal_key')
            ->select(['id', 'last_renewal_key'])
            ->orderBy('id')
            ->get()
            ->each(function ($loan) {
                DB::table('loan_renewal_keys')->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'book_loan_id' => $loan->id,
                    'idempotency_key' => $loan->last_renewal_key,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

        Schema::table('book_loans', function (Blueprint $table) {
            $table->dropColumn('last_renewal_key');
        });
    }

    public function down(): void
    {
        Schema::table('book_loans', function (Blueprint $table) {
            $table->string('last_renewal_key', 64)->nullable();
        });

        Schema::dropIfExists('loan_renewal_keys');
    }
};
