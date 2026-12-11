<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_policies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('school_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('loan_days')->default(14);
            $table->unsignedSmallInteger('renewal_days')->default(7);
            $table->unsignedSmallInteger('max_renewals')->default(1);
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->decimal('fine_per_day', 12, 2)->default(0);
            $table->decimal('fine_max', 12, 2)->nullable();
            $table->timestamps();
        });

        Schema::table('book_loans', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->string('condition_on_return', 24)->nullable();
            $table->decimal('fine_amount', 12, 2)->default(0);
            $table->timestamp('fine_paid_at')->nullable();
            $table->unsignedSmallInteger('renewals')->default(0);
            $table->string('last_renewal_key', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('book_loans', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn([
                'idempotency_key',
                'condition_on_return',
                'fine_amount',
                'fine_paid_at',
                'renewals',
                'last_renewal_key',
            ]);
        });

        Schema::dropIfExists('library_policies');
    }
};
