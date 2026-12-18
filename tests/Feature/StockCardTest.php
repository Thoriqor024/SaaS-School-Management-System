<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CafeteriaInventoryItem;
use App\Models\CafeteriaStockMovement;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_stock_card_records_opening_restock_stock_out_and_opname(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $school = School::orderBy('code')->firstOrFail();
        $branch = Branch::where('school_id', $school->id)->firstOrFail();

        $this->post('/cafeteria/inventory', [
            'school_id' => $school->id,
            'branch_id' => $branch->id,
            'name' => 'Stock Card Rice',
            'category' => 'dry_goods',
            'unit' => 'kg',
            'quantity' => 10,
            'min_quantity' => 2,
        ])->assertRedirect();

        $item = CafeteriaInventoryItem::where('name', 'Stock Card Rice')->firstOrFail();
        $this->assertSame(1, $item->stockMovements()->where('type', 'opening')->count());
        $this->assertSame(10.0, (float) $item->stockMovements()->where('type', 'opening')->value('balance_after'));

        $this->post('/cafeteria/inventory/'.$item->id.'/restock', [
            'quantity' => 5,
            'reference' => 'PO-001',
        ])->assertRedirect();
        $this->assertSame(15.0, (float) $item->refresh()->quantity);
        $this->assertDatabaseHas('cafeteria_stock_movements', [
            'cafeteria_inventory_item_id' => $item->id,
            'type' => 'in',
            'reference' => 'PO-001',
        ]);

        $this->post('/cafeteria/inventory/'.$item->id.'/stock-out', [
            'quantity' => 4,
            'reason' => 'usage',
            'note' => 'Lunch service',
        ])->assertRedirect();
        $this->assertSame(11.0, (float) $item->refresh()->quantity);

        // Stock out above the current stock is rejected and leaves the balance unchanged.
        $this->post('/cafeteria/inventory/'.$item->id.'/stock-out', [
            'quantity' => 100,
            'reason' => 'usage',
        ])->assertSessionHasErrors('quantity');
        $this->assertSame(11.0, (float) $item->refresh()->quantity);

        $this->post('/cafeteria/inventory/'.$item->id.'/opname', [
            'counted_quantity' => 9,
            'note' => 'Monthly count',
        ])->assertRedirect();
        $this->assertSame(9.0, (float) $item->refresh()->quantity);

        $opname = CafeteriaStockMovement::where('cafeteria_inventory_item_id', $item->id)->where('type', 'opname')->firstOrFail();
        $this->assertSame(-2.0, (float) $opname->variance);
        $this->assertSame(9.0, (float) $opname->balance_after);

        $page = $this->get('/cafeteria/inventory/'.$item->id.'/stock-card')->assertOk();
        $this->assertSame('Cafeteria/StockCard', $page->viewData('page')['component']);
        $props = $page->viewData('page')['props'];

        $this->assertEquals(0, $props['summary']['opening']);
        $this->assertEquals(15, $props['summary']['stock_in']);
        $this->assertEquals(4, $props['summary']['stock_out']);
        $this->assertEquals(9, $props['summary']['end_stock']);
        $this->assertEquals(-2, $props['summary']['variance']);
        $this->assertEquals(9, $props['summary']['system_stock']);
        $this->assertCount(4, $props['movements']);

        // A later period starts from the balance left by the previous movements.
        $tomorrow = now()->addDay()->toDateString();
        $later = $this->get('/cafeteria/inventory/'.$item->id.'/stock-card?from='.$tomorrow.'&to='.$tomorrow)->assertOk();
        $laterProps = $later->viewData('page')['props'];
        $this->assertEquals(9, $laterProps['summary']['opening']);
        $this->assertEquals(0, $laterProps['summary']['stock_in']);
        $this->assertEquals(0, $laterProps['summary']['stock_out']);
        $this->assertNull($laterProps['summary']['end_stock']);
        $this->assertNull($laterProps['summary']['variance']);
        $this->assertCount(0, $laterProps['movements']);
    }

    public function test_editing_item_quantity_is_recorded_as_opname_adjustment(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $school = School::orderBy('code')->firstOrFail();

        $this->post('/cafeteria/inventory', [
            'school_id' => $school->id,
            'name' => 'Stock Card Sugar',
            'category' => 'dry_goods',
            'unit' => 'kg',
            'quantity' => 8,
            'min_quantity' => 2,
        ])->assertRedirect();

        $item = CafeteriaInventoryItem::where('name', 'Stock Card Sugar')->firstOrFail();

        $this->put('/cafeteria/inventory/'.$item->id, [
            'school_id' => $school->id,
            'name' => 'Stock Card Sugar',
            'category' => 'dry_goods',
            'unit' => 'kg',
            'quantity' => 6,
            'min_quantity' => 2,
        ])->assertRedirect();

        $this->assertSame(6.0, (float) $item->refresh()->quantity);

        $adjustment = CafeteriaStockMovement::where('cafeteria_inventory_item_id', $item->id)->where('type', 'opname')->firstOrFail();
        $this->assertSame(-2.0, (float) $adjustment->variance);
        $this->assertSame(6.0, (float) $adjustment->balance_after);
    }

    public function test_stock_card_requires_cafeteria_view_permission(): void
    {
        $school = School::orderBy('code')->firstOrFail();
        $item = CafeteriaInventoryItem::where('school_id', $school->id)->firstOrFail();

        $student = User::whereHas('roles', fn ($q) => $q->where('slug', 'student'))->first()
            ?? User::where('email', '!=', 'admin@siswahub.test')->firstOrFail();

        $this->actingAs($student)->get('/cafeteria/inventory/'.$item->id.'/stock-card')->assertForbidden();
    }
}
