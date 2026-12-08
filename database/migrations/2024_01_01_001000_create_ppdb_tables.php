<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppdb_target_schools', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('school_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('npsn', 16)->nullable();
            $table->string('level', 16)->default('smp'); // smp | mts
            $table->string('status', 16)->default('negeri'); // negeri | swasta
            $table->string('district', 80)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('estimated_students')->nullable();
            $table->foreignUuid('pic_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('aliases')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'npsn']);
            $table->index(['school_id', 'district']);
            $table->index(['school_id', 'pic_user_id']);
        });

        Schema::create('ppdb_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('school_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('target_school_id')->constrained('ppdb_target_schools')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('outcome', 16)->default('visited'); // visited | not_reached
            $table->date('visit_date');
            $table->string('method', 24)->nullable(); // brochure | presentation | exhibition
            $table->decimal('checkin_latitude', 10, 7)->nullable();
            $table->decimal('checkin_longitude', 10, 7)->nullable();
            $table->unsignedInteger('distance_meters')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->string('photo_path')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'visit_date']);
            $table->index(['target_school_id', 'is_verified']);
        });

        Schema::create('ppdb_origin_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('school_id')->constrained()->cascadeOnDelete();
            $table->string('period_label', 80);
            $table->string('original_name');
            $table->string('file_path')->nullable();
            $table->string('format', 8)->default('pdf'); // pdf | csv
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('matched_rows')->default(0);
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('parsed_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'period_label']);
        });

        Schema::create('ppdb_origin_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('import_id')->constrained('ppdb_origin_imports')->cascadeOnDelete();
            $table->string('raw_name');
            $table->string('normalized_name')->nullable();
            $table->foreignUuid('target_school_id')->nullable()->constrained('ppdb_target_schools')->nullOnDelete();
            $table->unsignedInteger('applicant_count')->default(1);
            $table->string('match_type', 16)->default('none'); // exact | alias | fuzzy | manual | none
            $table->decimal('confidence', 5, 2)->nullable();
            $table->unsignedInteger('page')->nullable();
            $table->timestamps();

            $table->index(['import_id', 'match_type']);
            $table->index('target_school_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppdb_origin_rows');
        Schema::dropIfExists('ppdb_origin_imports');
        Schema::dropIfExists('ppdb_visits');
        Schema::dropIfExists('ppdb_target_schools');
    }
};
