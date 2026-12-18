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
        Schema::create('cafeteria_stock_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('school_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('cafeteria_inventory_item_id')->constrained('cafeteria_inventory_items')->cascadeOnDelete();
            $table->date('movement_date');
            $table->string('type', 16)->default('in'); // opening | in | out | opname
            $table->decimal('quantity_in', 10, 2)->default(0);
            $table->decimal('quantity_out', 10, 2)->default(0);
            $table->decimal('balance_after', 10, 2)->default(0);
            $table->decimal('variance', 10, 2)->nullable();
            $table->string('reason', 24)->nullable(); // usage | damaged | expired | other
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->uuid('recorded_by')->nullable()->index();
            $table->timestamps();

            $table->index(['cafeteria_inventory_item_id', 'movement_date'], 'caf_stock_item_date_idx');
        });

        // Stock that already exists becomes the opening balance for the stock card.
        $now = now();

        foreach (DB::table('cafeteria_inventory_items')->orderBy('id')->get() as $item) {
            if ((float) $item->quantity <= 0) {
                continue;
            }

            DB::table('cafeteria_stock_movements')->insert([
                'id' => (string) Str::uuid(),
                'school_id' => $item->school_id,
                'branch_id' => $item->branch_id,
                'cafeteria_inventory_item_id' => $item->id,
                'movement_date' => $now->toDateString(),
                'type' => 'opening',
                'quantity_in' => $item->quantity,
                'quantity_out' => 0,
                'balance_after' => $item->quantity,
                'note' => 'Opening balance',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cafeteria_stock_movements');
    }
};
