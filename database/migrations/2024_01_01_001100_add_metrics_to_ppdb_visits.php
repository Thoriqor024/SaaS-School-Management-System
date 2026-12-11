<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_visits', function (Blueprint $table) {
            $table->unsignedInteger('accuracy_meters')->nullable()->after('checkin_longitude');
            $table->unsignedInteger('brochure_count')->default(0)->after('method');
            $table->unsignedInteger('audience_count')->default(0)->after('brochure_count');
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_visits', function (Blueprint $table) {
            $table->dropColumn(['accuracy_meters', 'brochure_count', 'audience_count']);
        });
    }
};
