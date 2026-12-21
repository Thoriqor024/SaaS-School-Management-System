<?php

namespace App\Http\Controllers;

use App\Models\CafeteriaInventoryItem;
use App\Models\CafeteriaMenu;
use App\Models\CafeteriaStockMovement;
use App\Models\MealLog;
use App\Support\Csv;
use App\Support\OptionLists;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CafeteriaController extends Controller
{
    public function menus(Request $request): Response
    {
        $user = $request->user();

        $menus = CafeteriaMenu::query()
            ->visibleTo($user)
            ->with(['items:id,cafeteria_menu_id,name,category,calories,allergens', 'branch:id,name'])
            ->when($request->input('school_id'), fn ($q, $v) => $q->where('school_id', $v))
            ->when($request->input('meal_type'), fn ($q, $v) => $q->where('meal_type', $v))
            ->when($request->input('from'), fn ($q, $v) => $q->whereDate('menu_date', '>=', $v))
            ->orderByDesc('menu_date')
            ->get()
            ->map(fn (CafeteriaMenu $menu) => [
                ...$menu->only(['id', 'school_id', 'branch_id', 'title', 'menu_date', 'meal_type', 'description', 'is_published']),
                'menu_date' => $menu->menu_date?->toDateString(),
                'branch' => $menu->branch?->name,
                'items' => $menu->items,
            ]);

        $base = CafeteriaMenu::query()->visibleTo($user);

        return Inertia::render('Cafeteria/Menus', [
            'menus' => $menus,
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'filters' => $request->only(['school_id', 'meal_type', 'from']),
            'mealTypes' => ['breakfast', 'lunch', 'snack', 'dinner'],
            'counts' => [
                'total' => (clone $base)->count(),
                'this_week' => (clone $base)->whereBetween('menu_date', [Carbon::today()->startOfWeek(), Carbon::today()->endOfWeek()])->count(),
                'published' => (clone $base)->where('is_published', true)->count(),
                'items' => \App\Models\MenuItem::query()->whereHas('menu', fn ($q) => $q->visibleTo($user))->count(),
            ],
        ]);
    }

    public function storeMenu(Request $request): RedirectResponse
    {
        $data = $this->validateMenu($request);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $items = $data['items'] ?? [];
        unset($data['items']);

        DB::transaction(function () use ($data, $items, $request) {
            $menu = CafeteriaMenu::create([...$data, 'created_by' => $request->user()->id]);
            foreach ($items as $item) {
                $menu->items()->create($item);
            }
        });

        return back()->with('success', 'Menu ditambahkan ke perencana makan.');
    }

    public function updateMenu(Request $request, CafeteriaMenu $menu): RedirectResponse
    {
        $data = $this->validateMenu($request);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);
        $items = $data['items'] ?? [];
        unset($data['items']);

        DB::transaction(function () use ($menu, $data, $items) {
            $menu->update($data);
            $menu->items()->delete();
            foreach ($items as $item) {
                $menu->items()->create($item);
            }
        });

        return back()->with('success', 'Menu diperbarui.');
    }

    public function destroyMenu(Request $request, CafeteriaMenu $menu): RedirectResponse
    {
        abort_unless($request->user()->hasGroupScope() || $menu->school_id === $request->user()->school_id, 403);

        $menu->delete();

        return back()->with('success', 'Menu dihapus.');
    }

    public function inventory(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $items = CafeteriaInventoryItem::query()
            ->visibleTo($user)
            ->with('branch:id,name')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($request->input('category'), fn ($q, $v) => $q->where('category', $v))
            ->when($request->input('low_stock'), fn ($q) => $q->whereColumn('quantity', '<=', 'min_quantity'))
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (CafeteriaInventoryItem $item) => [
                ...$item->only(['id', 'school_id', 'branch_id', 'name', 'category', 'unit', 'quantity', 'min_quantity', 'supplier', 'expiry_date', 'last_restocked_at', 'notes']),
                'quantity' => (float) $item->quantity,
                'min_quantity' => (float) $item->min_quantity,
                'branch' => $item->branch?->name,
                'is_low_stock' => $item->isLowStock(),
            ]);

        $base = CafeteriaInventoryItem::query()->visibleTo($user);

        return Inertia::render('Cafeteria/Inventory', [
            'items' => $items,
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'filters' => $request->only(['search', 'category', 'low_stock']),
            'categories' => ['dry_goods', 'fresh', 'beverage', 'utensil', 'other'],
            'counts' => [
                'total' => (clone $base)->count(),
                'low_stock' => (clone $base)->whereColumn('quantity', '<=', 'min_quantity')->count(),
                'expiring' => (clone $base)->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', Carbon::today()->addDays(14))->count(),
            ],
        ]);
    }

    public function storeInventory(Request $request): RedirectResponse
    {
        $data = $this->validateInventory($request);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        DB::transaction(function () use ($data, $request) {
            $item = CafeteriaInventoryItem::create($data);

            if ((float) $item->quantity > 0) {
                $this->recordMovement($item, [
                    'type' => 'opening',
                    'quantity_in' => (float) $item->quantity,
                    'balance_after' => (float) $item->quantity,
                    'note' => 'Opening balance',
                ], $request->user()?->id);
            }
        });

        return back()->with('success', 'Barang inventaris ditambahkan.');
    }

    public function updateInventory(Request $request, CafeteriaInventoryItem $item): RedirectResponse
    {
        abort_unless($this->canAccess($request, $item->school_id), 403);

        $data = $this->validateInventory($request);
        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        DB::transaction(function () use ($item, $data, $request) {
            $locked = CafeteriaInventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $before = (float) $locked->quantity;
            $after = round((float) $data['quantity'], 2);
            $locked->update($data);

            // Changing stock from the item form is kept on the stock card as an opname adjustment.
            if (abs($after - $before) > 0.0001) {
                $this->recordMovement($locked, [
                    'type' => 'opname',
                    'quantity_in' => max(0, $after - $before),
                    'quantity_out' => max(0, $before - $after),
                    'balance_after' => $after,
                    'variance' => round($after - $before, 2),
                    'note' => 'Stok disesuaikan dari formulir item',
                ], $request->user()?->id);
            }
        });

        return back()->with('success', $item->name.' sudah diperbarui.');
    }

    public function restockInventory(Request $request, CafeteriaInventoryItem $item): RedirectResponse
    {
        abort_unless($this->canAccess($request, $item->school_id), 403);

        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'movement_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ensureRecordScope($request, $item->school_id, $item->branch_id);

        DB::transaction(function () use ($item, $data, $request) {
            $locked = CafeteriaInventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $date = $this->parseDate($data['movement_date'] ?? null) ?? Carbon::today();
            $after = round((float) $locked->quantity + (float) $data['quantity'], 2);

            $locked->update(['quantity' => $after, 'last_restocked_at' => $date->toDateString()]);

            $this->recordMovement($locked, [
                'type' => 'in',
                'movement_date' => $date,
                'quantity_in' => (float) $data['quantity'],
                'balance_after' => $after,
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
            ], $request->user()?->id);
        });

        return back()->with('success', $data['quantity'].' '.$item->unit.' ditambahkan ke '.$item->name.'.');
    }

    public function stockOut(Request $request, CafeteriaInventoryItem $item): RedirectResponse
    {
        abort_unless($this->canAccess($request, $item->school_id), 403);

        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'reason' => ['required', Rule::in(CafeteriaStockMovement::REASONS)],
            'movement_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ensureRecordScope($request, $item->school_id, $item->branch_id);

        $error = null;

        DB::transaction(function () use ($item, $data, $request, &$error) {
            $locked = CafeteriaInventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $current = (float) $locked->quantity;
            $quantity = round((float) $data['quantity'], 2);

            if ($quantity > $current + 0.0001) {
                $error = "Stock out cannot exceed the current stock ({$current} {$locked->unit}).";

                return;
            }

            $after = round($current - $quantity, 2);
            $date = $this->parseDate($data['movement_date'] ?? null) ?? Carbon::today();

            $locked->update(['quantity' => $after]);

            $this->recordMovement($locked, [
                'type' => 'out',
                'movement_date' => $date,
                'quantity_out' => $quantity,
                'balance_after' => $after,
                'reason' => $data['reason'],
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
            ], $request->user()?->id);
        });

        if ($error !== null) {
            throw ValidationException::withMessages(['quantity' => $error]);
        }

        return back()->with('success', $data['quantity'].' '.$item->unit.' dikeluarkan dari '.$item->name.'.');
    }

    public function opname(Request $request, CafeteriaInventoryItem $item): RedirectResponse
    {
        abort_unless($this->canAccess($request, $item->school_id), 403);

        $data = $request->validate([
            'counted_quantity' => ['required', 'numeric', 'min:0', 'max:100000'],
            'movement_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ensureRecordScope($request, $item->school_id, $item->branch_id);

        $variance = 0.0;

        DB::transaction(function () use ($item, $data, $request, &$variance) {
            $locked = CafeteriaInventoryItem::query()->lockForUpdate()->findOrFail($item->id);
            $current = (float) $locked->quantity;
            $counted = round((float) $data['counted_quantity'], 2);
            $variance = round($counted - $current, 2);
            $date = $this->parseDate($data['movement_date'] ?? null) ?? Carbon::today();

            $locked->update(['quantity' => $counted]);

            $this->recordMovement($locked, [
                'type' => 'opname',
                'movement_date' => $date,
                'quantity_in' => max(0, $variance),
                'quantity_out' => max(0, -$variance),
                'balance_after' => $counted,
                'variance' => $variance,
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
            ], $request->user()?->id);
        });

        $sign = $variance > 0 ? '+' : '';

        return back()->with('success', 'Opname disimpan. Selisih stok: '.$sign.$variance.' '.$item->unit.'.');
    }

    public function stockCard(Request $request, CafeteriaInventoryItem $item): Response
    {
        abort_unless($this->canAccess($request, $item->school_id), 403);

        [$from, $to] = $this->periodDates($request);

        return Inertia::render('Cafeteria/StockCard', [
            ...$this->buildStockCardData($item, $from, $to),
            'canManage' => $request->user()->hasPermission('cafeteria.manage'),
        ]);
    }

    public function stockCardExport(Request $request, CafeteriaInventoryItem $item): HttpResponse|StreamedResponse
    {
        abort_unless($this->canAccess($request, $item->school_id), 403);

        $validated = $request->validate([
            'format' => ['nullable', 'in:csv,pdf'],
        ]);

        [$from, $to] = $this->periodDates($request);
        $data = $this->buildStockCardData($item, $from, $to);
        $stamp = now()->format('Ymd-His');
        $slug = \Illuminate\Support\Str::slug($item->name) ?: 'item';
        $format = $validated['format'] ?? 'csv';

        if ($format === 'pdf') {
            return Pdf::loadView('cafeteria.stock-card-pdf', $data)
                ->setPaper('a4')
                ->download("stock-card-{$slug}-{$stamp}.pdf");
        }

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it correctly.

            Csv::write($out, ['Kartu stok dapur', $data['item']['name']]);
            Csv::write($out, ['Satuan', $data['item']['unit']]);
            Csv::write($out, ['Periode', $data['filters']['from'].' s.d. '.$data['filters']['to']]);
            Csv::write($out, []);

            Csv::write($out, ['Stok Awal', 'Stok Masuk', 'Stok Keluar', 'Stok Akhir (Opname)', 'Selisih (Varians)']);
            Csv::write($out, [
                $data['summary']['opening'],
                $data['summary']['stock_in'],
                $data['summary']['stock_out'],
                $data['summary']['end_stock'] ?? '—',
                $data['summary']['variance'] ?? '—',
            ]);
            Csv::write($out, []);

            Csv::write($out, ['Tanggal', 'Jenis', 'Masuk', 'Keluar', 'Saldo', 'Varians', 'Alasan', 'Referensi', 'Catatan', 'Dicatat oleh']);
            foreach ($data['movements'] as $movement) {
                Csv::write($out, [
                    $movement['movement_date'],
                    $movement['type'],
                    $movement['quantity_in'],
                    $movement['quantity_out'],
                    $movement['balance_after'],
                    $movement['variance'] ?? '',
                    $movement['reason'] ?? '',
                    $movement['reference'] ?? '',
                    $movement['note'] ?? '',
                    $movement['recorded_by'] ?? '',
                ]);
            }

            fclose($out);
        }, "stock-card-{$slug}-{$stamp}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    protected function buildStockCardData(CafeteriaInventoryItem $item, Carbon $from, Carbon $to): array
    {
        $movements = CafeteriaStockMovement::query()
            ->where('cafeteria_inventory_item_id', $item->id)
            ->with('recorder:id,name')
            ->orderBy('movement_date')
            ->orderBy('created_at')
            ->get();

        $opening = round((float) $movements
            ->filter(fn (CafeteriaStockMovement $movement) => $movement->movement_date->lt($from))
            ->sum(fn (CafeteriaStockMovement $movement) => (float) $movement->quantity_in - (float) $movement->quantity_out), 2);

        $period = $movements
            ->filter(fn (CafeteriaStockMovement $movement) => $movement->movement_date->betweenIncluded($from, $to))
            ->values();

        $stockIn = round((float) $period->whereIn('type', ['opening', 'in'])->sum('quantity_in'), 2);
        $stockOut = round((float) $period->where('type', 'out')->sum('quantity_out'), 2);
        $lastOpname = $period->where('type', 'opname')->last();
        $adjustments = round((float) $period->where('type', 'opname')->sum('variance'), 2);

        return [
            'item' => [
                'id' => $item->id,
                'name' => $item->name,
                'category' => $item->category,
                'unit' => $item->unit,
                'quantity' => (float) $item->quantity,
                'min_quantity' => (float) $item->min_quantity,
                'branch' => $item->branch?->name,
                'is_low_stock' => $item->isLowStock(),
            ],
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'summary' => [
                'opening' => $opening,
                'stock_in' => $stockIn,
                'stock_out' => $stockOut,
                'end_stock' => $lastOpname ? (float) $lastOpname->balance_after : null,
                'variance' => $lastOpname && $lastOpname->variance !== null ? (float) $lastOpname->variance : null,
                'system_stock' => round($opening + $stockIn - $stockOut + $adjustments, 2),
            ],
            'movements' => $period->map(fn (CafeteriaStockMovement $movement) => [
                'id' => $movement->id,
                'movement_date' => $movement->movement_date?->toDateString(),
                'type' => $movement->type,
                'quantity_in' => (float) $movement->quantity_in,
                'quantity_out' => (float) $movement->quantity_out,
                'balance_after' => (float) $movement->balance_after,
                'variance' => $movement->variance !== null ? (float) $movement->variance : null,
                'reason' => $movement->reason,
                'reference' => $movement->reference,
                'note' => $movement->note,
                'recorded_by' => $movement->recorder?->name,
            ])->all(),
        ];
    }

    public function destroyInventory(Request $request, CafeteriaInventoryItem $item): RedirectResponse
    {
        abort_unless($request->user()->hasGroupScope() || $item->school_id === $request->user()->school_id, 403);

        $item->delete();

        return back()->with('success', 'Barang inventaris dihapus.');
    }

    public function mealLogs(Request $request): Response
    {
        $user = $request->user();

        $logs = MealLog::query()
            ->visibleTo($user)
            ->with(['menu:id,title', 'branch:id,name'])
            ->when($request->input('from'), fn ($q, $v) => $q->whereDate('meal_date', '>=', $v))
            ->when($request->input('meal_type'), fn ($q, $v) => $q->where('meal_type', $v))
            ->orderByDesc('meal_date')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (MealLog $log) => [
                'id' => $log->id,
                'meal_date' => $log->meal_date?->toDateString(),
                'meal_type' => $log->meal_type,
                'menu' => $log->menu?->title,
                'menu_id' => $log->cafeteria_menu_id,
                'branch' => $log->branch?->name,
                'students_served' => $log->students_served,
                'staff_served' => $log->staff_served,
                'guests_served' => $log->guests_served,
                'total_served' => $log->totalServed(),
                'notes' => $log->notes,
            ]);

        $base = MealLog::query()->visibleTo($user);
        $todayBase = (clone $base)->whereDate('meal_date', Carbon::today());

        $last7 = collect(range(6, 0))->map(function (int $daysAgo) use ($base) {
            $day = Carbon::today()->subDays($daysAgo);

            return [
                'date' => $day->toDateString(),
                'label' => ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'][$day->dayOfWeek],
                'students' => (int) (clone $base)->whereDate('meal_date', $day)->sum('students_served'),
                'staff' => (int) (clone $base)->whereDate('meal_date', $day)->sum('staff_served'),
            ];
        });

        return Inertia::render('Cafeteria/MealLogs', [
            'logs' => $logs,
            'menus' => CafeteriaMenu::query()->visibleTo($user)->orderByDesc('menu_date')->limit(60)->get(['id', 'title', 'menu_date', 'meal_type']),
            'schools' => OptionLists::schools($user),
            'branches' => OptionLists::branches($user),
            'filters' => $request->only(['from', 'meal_type']),
            'mealTypes' => ['breakfast', 'lunch', 'snack', 'dinner'],
            'counts' => [
                'students_today' => (int) (clone $todayBase)->sum('students_served'),
                'staff_today' => (int) (clone $todayBase)->sum('staff_served'),
                'week_total' => (int) (clone $base)->where('meal_date', '>=', Carbon::today()->subDays(7))
                    ->selectRaw('coalesce(sum(students_served + staff_served + guests_served), 0) as total')->value('total'),
                'logs' => (clone $base)->count(),
            ],
            'last7' => $last7,
        ]);
    }

    public function storeMealLog(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'cafeteria_menu_id' => ['nullable', 'uuid', 'exists:cafeteria_menus,id'],
            'meal_date' => ['required', 'date'],
            'meal_type' => ['required', Rule::in(['breakfast', 'lunch', 'snack', 'dinner'])],
            'students_served' => ['required', 'integer', 'min:0', 'max:100000'],
            'staff_served' => ['required', 'integer', 'min:0', 'max:100000'],
            'guests_served' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ensureRecordScope($request, $data['school_id'], $data['branch_id'] ?? null);

        MealLog::create([...$data, 'guests_served' => $data['guests_served'] ?? 0, 'recorded_by' => $request->user()->id]);

        return back()->with('success', 'Catatan makan harian disimpan.');
    }

    public function updateMealLog(Request $request, MealLog $log): RedirectResponse
    {
        $data = $request->validate([
            'cafeteria_menu_id' => ['nullable', 'uuid', 'exists:cafeteria_menus,id'],
            'meal_date' => ['required', 'date'],
            'meal_type' => ['required', Rule::in(['breakfast', 'lunch', 'snack', 'dinner'])],
            'students_served' => ['required', 'integer', 'min:0', 'max:100000'],
            'staff_served' => ['required', 'integer', 'min:0', 'max:100000'],
            'guests_served' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ensureRecordScope($request, $log->school_id);

        $log->update([...$data, 'guests_served' => $data['guests_served'] ?? 0]);

        return back()->with('success', 'Catatan makan diperbarui.');
    }

    public function destroyMealLog(Request $request, MealLog $log): RedirectResponse
    {
        abort_unless($request->user()->hasGroupScope() || $log->school_id === $request->user()->school_id, 403);

        $log->delete();

        return back()->with('success', 'Catatan makan dihapus.');
    }

    protected function validateMenu(Request $request): array
    {
        return $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'title' => ['required', 'string', 'max:120'],
            'menu_date' => ['required', 'date'],
            'meal_type' => ['required', Rule::in(['breakfast', 'lunch', 'snack', 'dinner'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_published' => ['boolean'],
            'items' => ['array', 'max:20'],
            'items.*.name' => ['required', 'string', 'max:120'],
            'items.*.category' => ['required', Rule::in(['main', 'side', 'fruit', 'drink', 'dessert'])],
            'items.*.calories' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'items.*.allergens' => ['nullable', 'string', 'max:255'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /** @param array<string, mixed> $data */
    protected function recordMovement(CafeteriaInventoryItem $item, array $data, ?string $userId): CafeteriaStockMovement
    {
        return CafeteriaStockMovement::create([
            'school_id' => $item->school_id,
            'branch_id' => $item->branch_id,
            'cafeteria_inventory_item_id' => $item->id,
            'type' => $data['type'],
            'movement_date' => $data['movement_date'] ?? Carbon::today(),
            'quantity_in' => $data['quantity_in'] ?? 0,
            'quantity_out' => $data['quantity_out'] ?? 0,
            'balance_after' => $data['balance_after'],
            'variance' => $data['variance'] ?? null,
            'reason' => $data['reason'] ?? null,
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
            'recorded_by' => $userId,
        ]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function periodDates(Request $request): array
    {
        $from = $this->parseDate($request->input('from')) ?? Carbon::today()->startOfMonth();
        $to = $this->parseDate($request->input('to')) ?? Carbon::today();

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    protected function parseDate(mixed $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function validateInventory(Request $request): array
    {
        return $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(['dry_goods', 'fresh', 'beverage', 'utensil', 'other'])],
            'unit' => ['required', 'string', 'max:24'],
            'quantity' => ['required', 'numeric', 'min:0', 'max:100000'],
            'min_quantity' => ['required', 'numeric', 'min:0', 'max:100000'],
            'supplier' => ['nullable', 'string', 'max:120'],
            'expiry_date' => ['nullable', 'date'],
            'last_restocked_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
