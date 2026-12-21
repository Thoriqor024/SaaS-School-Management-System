<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function createAsset(User $user): Asset
    {
        $school = School::where('id', $user->school_id ?? School::orderBy('code')->value('id'))->firstOrFail();
        $branch = $school->branches()->firstOrFail();

        $this->actingAs($user)->post('/assets', [
            'school_id' => $school->id,
            'branch_id' => $branch->id,
            'asset_code' => 'AST-MAINT-1',
            'name' => 'Proyektor Pemeliharaan',
            'type' => 'fixed',
            'quantity' => 1,
            'unit' => 'unit',
            'condition' => 'good',
            'status' => 'in_use',
            'purchase_date' => now()->subMonths(12)->toDateString(),
            'purchase_price' => 12000000,
            'useful_life_years' => 4,
            'salvage_value' => 2000000,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Asset::where('asset_code', 'AST-MAINT-1')->firstOrFail();
    }

    public function test_maintenance_history_crud_and_depreciation_summary(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $asset = $this->createAsset($admin);

        $page = $this->get('/assets/'.$asset->id.'/maintenances')->assertOk();
        $this->assertSame('Assets/Maintenances', $page->viewData('page')['component']);
        $props = $page->viewData('page')['props'];

        $depreciation = $props['asset']['depreciation'];
        $this->assertEquals(12000000, $depreciation['purchase_price']);
        $this->assertEquals(4, $depreciation['useful_life_years']);
        $this->assertEquals(12, $depreciation['age_months']);
        $this->assertEqualsWithDelta(208333.33, $depreciation['monthly_depreciation'], 0.01);
        $this->assertEqualsWithDelta(2500000, $depreciation['accumulated_depreciation'], 0.01);
        $this->assertEqualsWithDelta(9500000, $depreciation['book_value'], 0.01);

        $this->post('/assets/'.$asset->id.'/maintenances', [
            'type' => 'preventive',
            'performed_at' => now()->toDateString(),
            'cost' => 350000,
            'vendor' => 'CV Servis Proyektor',
            'performed_by' => 'Teknisi Budi',
            'notes' => 'Bersihkan filter dan ganti lampu',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $maintenance = AssetMaintenance::where('asset_id', $asset->id)->firstOrFail();
        $this->assertSame($asset->school_id, $maintenance->school_id);
        $this->assertSame('preventive', $maintenance->type);
        $this->assertSame($admin->id, $maintenance->recorded_by);

        $this->put('/assets/maintenances/'.$maintenance->id, [
            'type' => 'corrective',
            'performed_at' => now()->toDateString(),
            'cost' => 500000,
            'vendor' => 'CV Servis Proyektor',
            'performed_by' => 'Teknisi Budi',
            'notes' => 'Ganti lampu',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $maintenance->refresh();
        $this->assertSame('corrective', $maintenance->type);
        $this->assertEquals(500000, (float) $maintenance->cost);

        $pageWithData = $this->get('/assets/'.$asset->id.'/maintenances')->viewData('page')['props'];
        $this->assertCount(1, $pageWithData['maintenances']);
        $this->assertSame('corrective', $pageWithData['maintenances'][0]['type']);

        $this->delete('/assets/maintenances/'.$maintenance->id)->assertRedirect();
        $this->assertDatabaseMissing('asset_maintenances', ['id' => $maintenance->id]);
    }

    public function test_maintenance_validation_rejects_unknown_type(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $asset = $this->createAsset($admin);

        $this->post('/assets/'.$asset->id.'/maintenances', [
            'type' => 'salah',
            'performed_at' => now()->toDateString(),
        ])->assertSessionHasErrors('type');

        $this->assertDatabaseCount('asset_maintenances', 0);
    }

    public function test_school_admin_cannot_manage_maintenance_for_another_school(): void
    {
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $asset = $this->createAsset($admin);

        $principal = User::where('email', 'principal@siswahub.test')->firstOrFail();
        $foreignAsset = Asset::where('school_id', '!=', $principal->school_id)->firstOrFail();

        $this->actingAs($principal);

        $this->get('/assets/'.$foreignAsset->id.'/maintenances')->assertForbidden();
        $this->post('/assets/'.$foreignAsset->id.'/maintenances', [
            'type' => 'inspection',
            'performed_at' => now()->toDateString(),
        ])->assertForbidden();
        $this->assertDatabaseCount('asset_maintenances', 0);

        $this->post('/assets/'.$asset->id.'/maintenances', [
            'type' => 'inspection',
            'performed_at' => now()->toDateString(),
        ])->assertForbidden();

        $teacher = User::where('email', 'teacher@siswahub.test')->firstOrFail();
        $this->actingAs($teacher)->get('/assets/'.$asset->id.'/maintenances')->assertForbidden();
    }
}
