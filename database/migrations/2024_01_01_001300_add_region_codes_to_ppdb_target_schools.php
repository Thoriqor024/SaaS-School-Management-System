<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_target_schools', function (Blueprint $table) {
            $table->string('source', 24)->default('manual')->after('notes'); // manual | kemendikdasmen
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_target_schools', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
