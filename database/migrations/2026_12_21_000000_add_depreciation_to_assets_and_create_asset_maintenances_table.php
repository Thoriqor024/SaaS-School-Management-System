<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->unsignedSmallInteger('useful_life_years')->nullable()->after('purchase_price');
            $table->decimal('salvage_value', 15, 2)->nullable()->after('useful_life_years');
        });

        Schema::create('asset_maintenances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('asset_id')->index();
            $table->uuid('school_id')->index();
            $table->string('type', 24)->default('preventive');
            $table->date('performed_at');
            $table->decimal('cost', 15, 2)->nullable();
            $table->string('vendor', 120)->nullable();
            $table->string('performed_by', 120)->nullable();
            $table->text('notes')->nullable();
            $table->uuid('recorded_by')->nullable()->index();
            $table->timestamps();

            $table->foreign('asset_id')->references('id')->on('assets')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign('recorded_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['asset_id', 'performed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_maintenances');

        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn(['useful_life_years', 'salvage_value']);
        });
    }
};
