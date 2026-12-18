<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('school_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('library_member_id')->constrained('library_members')->cascadeOnDelete();
            $table->timestamp('visited_at');
            $table->string('purpose', 120);
            $table->text('notes')->nullable();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'visited_at']);
            $table->index(['library_member_id', 'visited_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_visits');
    }
};