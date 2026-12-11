<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppdb_school_refs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('npsn', 16)->unique();
            $table->string('name');
            $table->string('level', 8)->nullable(); // smp | mts
            $table->string('status', 16)->default('negeri'); // negeri | swasta
            $table->string('address')->nullable();
            $table->string('village', 80)->nullable();
            $table->string('district', 80)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('kode_kecamatan', 10)->nullable();
            $table->string('kode_kabupaten', 10)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('coordinates_synced_at')->nullable();
            $table->timestamps();

            $table->index('kode_kabupaten');
            $table->index(['kode_kecamatan', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppdb_school_refs');
    }
};
