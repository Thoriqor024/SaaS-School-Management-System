<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('reporter_id')->index();
            $table->uuid('school_id')->nullable()->index();
            $table->string('addressee', 150);
            $table->text('content');
            $table->string('urgency', 16)->default('biasa')->index();
            $table->string('status', 20)->default('baru')->index();
            $table->text('response')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->uuid('responded_by')->nullable();
            $table->timestamps();

            $table->foreign('reporter_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('staff_report_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('staff_report_id')->index();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();

            $table->foreign('staff_report_id')->references('id')->on('staff_reports')->cascadeOnDelete();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuidMorphs('notifiable');
            $table->string('type');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('staff_report_attachments');
        Schema::dropIfExists('staff_reports');
    }
};
