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

    public function test_stock_card_exports_csv_and_pdf_for_the_selected_period(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $school = School::orderBy('code')->firstOrFail();

        $this->post('/cafeteria/inventory', [
            'school_id' => $school->id,
            'name' => 'Stock Card Export Rice',
            'category' => 'dry_goods',
            'unit' => 'kg',
            'quantity' => 10,
            'min_quantity' => 2,
        ])->assertRedirect();

        $item = CafeteriaInventoryItem::where('name', 'Stock Card Export Rice')->firstOrFail();

        $this->post('/cafeteria/inventory/'.$item->id.'/restock', ['quantity' => 5, 'reference' => 'PO-EXPORT'])->assertRedirect();
        $this->post('/cafeteria/inventory/'.$item->id.'/stock-out', ['quantity' => 3, 'reason' => 'usage'])->assertRedirect();
        $this->post('/cafeteria/inventory/'.$item->id.'/opname', ['counted_quantity' => 11])->assertRedirect();

        $today = now()->toDateString();
        $csv = $this->get('/cafeteria/inventory/'.$item->id.'/stock-card/export?format=csv&from='.$today.'&to='.$today)->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString('Stok Awal', $body);
        $this->assertStringContainsString('Stock In', $body);
        $this->assertStringContainsString('Stock Out', $body);
        $this->assertStringContainsString('End Stock (Opname)', $body);
        $this->assertStringContainsString('Selisih (Variance)', $body);
        $this->assertStringContainsString('PO-EXPORT', $body);

        // A period with no movements still exports the summary with an opening balance.
        $tomorrow = now()->addDay()->toDateString();
        $emptyCsv = $this->get('/cafeteria/inventory/'.$item->id.'/stock-card/export?format=csv&from='.$tomorrow.'&to='.$tomorrow)->assertOk();
        $this->assertStringContainsString('11', $emptyCsv->streamedContent());

        $this->get('/cafeteria/inventory/'.$item->id.'/stock-card/export?format=pdf&from='.$today.'&to='.$today)->assertOk();
    }

    public function test_reports_show_kitchen_stock_movement_summary(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin);

        $school = School::orderBy('code')->firstOrFail();
        $before = $this->get('/reports')->assertOk()->viewData('page')['props']['cafeteriaStock'];

        $this->post('/cafeteria/inventory', [
            'school_id' => $school->id,
            'name' => 'Report Stock Rice',
            'category' => 'dry_goods',
            'unit' => 'kg',
            'quantity' => 10,
            'min_quantity' => 2,
        ])->assertRedirect();

        $item = CafeteriaInventoryItem::where('name', 'Report Stock Rice')->firstOrFail();
        $this->post('/cafeteria/inventory/'.$item->id.'/restock', ['quantity' => 5])->assertRedirect();
        $this->post('/cafeteria/inventory/'.$item->id.'/stock-out', ['quantity' => 4, 'reason' => 'usage'])->assertRedirect();
        $this->post('/cafeteria/inventory/'.$item->id.'/opname', ['counted_quantity' => 9])->assertRedirect();

        $props = $this->get('/reports')->assertOk()->viewData('page')['props'];
        $this->assertArrayHasKey('cafeteriaStock', $props);
        $this->assertEquals($before['stock_in'] + 15, $props['cafeteriaStock']['stock_in']);
        $this->assertEquals($before['stock_out'] + 4, $props['cafeteriaStock']['stock_out']);
        $this->assertEquals($before['opname_variance'] - 2, $props['cafeteriaStock']['opname_variance']);
        $this->assertEquals($before['opname_count'] + 1, $props['cafeteriaStock']['opname_count']);

        $csv = $this->get('/reports/export?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Kitchen stock movements', $csv);
        $this->assertStringContainsString('Opname variance', $csv);

        $this->get('/reports/export?format=pdf')->assertOk();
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
