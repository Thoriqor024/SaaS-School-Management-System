<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetMaintenance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AssetMaintenanceController extends Controller
{
    public const TYPES = ['preventive', 'corrective', 'inspection'];

    public function index(Request $request, Asset $asset): Response
    {
        abort_unless($this->canAccess($request, $asset->school_id), 403);

        $asset->load(['school:id,name', 'branch:id,name', 'category:id,name']);

        $maintenances = $asset->maintenances()
            ->with('recorder:id,name')
            ->orderByDesc('performed_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (AssetMaintenance $maintenance) => [
                'id' => $maintenance->id,
                'type' => $maintenance->type,
                'performed_at' => $maintenance->performed_at?->toDateString(),
                'cost' => $maintenance->cost !== null ? (float) $maintenance->cost : null,
                'vendor' => $maintenance->vendor,
                'performed_by' => $maintenance->performed_by,
                'notes' => $maintenance->notes,
                'recorded_by' => $maintenance->recorder?->name,
            ]);

        return Inertia::render('Assets/Maintenances', [
            'asset' => [
                'id' => $asset->id,
                'asset_code' => $asset->asset_code,
                'name' => $asset->name,
                'school' => $asset->school?->name,
                'branch' => $asset->branch?->name,
                'category' => $asset->category?->name,
                'condition' => $asset->condition,
                'status' => $asset->status,
                'purchase_date' => $asset->purchase_date?->toDateString(),
                'depreciation' => $asset->depreciation(),
            ],
            'maintenances' => $maintenances,
            'types' => self::TYPES,
            'canManage' => $request->user()->hasPermission('assets.manage'),
        ]);
    }

    public function store(Request $request, Asset $asset): RedirectResponse
    {
        abort_unless($this->canAccess($request, $asset->school_id), 403);

        $data = $this->validated($request);
        AssetMaintenance::create([
            ...$data,
            'asset_id' => $asset->id,
            'school_id' => $asset->school_id,
            'recorded_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Riwayat pemeliharaan ditambahkan.');
    }

    public function update(Request $request, AssetMaintenance $maintenance): RedirectResponse
    {
        abort_unless($this->canAccess($request, $maintenance->school_id), 403);

        $maintenance->update($this->validated($request));

        return back()->with('success', 'Riwayat pemeliharaan diperbarui.');
    }

    public function destroy(Request $request, AssetMaintenance $maintenance): RedirectResponse
    {
        abort_unless($this->canAccess($request, $maintenance->school_id), 403);

        $maintenance->delete();

        return back()->with('success', 'Riwayat pemeliharaan dihapus.');
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(self::TYPES)],
            'performed_at' => ['required', 'date'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'vendor' => ['nullable', 'string', 'max:120'],
            'performed_by' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
