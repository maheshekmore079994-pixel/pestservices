<?php

namespace App\Http\Controllers;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Domain\Inventory\Actions\ReceiveStock;
use App\Http\Requests\Inventory\ReceiveStockRequest;
use App\Http\Requests\Inventory\StoreProductRequest;
use App\Http\Requests\Inventory\StoreStockLocationRequest;
use App\Http\Requests\Inventory\UpdateProductRequest;
use App\Models\BarcodeToken;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\User;
use App\Support\OrganizationAccess;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class InventoryController extends Controller
{
    public function index(Request $request, OrganizationAccess $access): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->organizations()->doesntExist()) {
            return to_route('organization.setup');
        }

        abort_unless($access->allows($user, 'inventory.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $locations = StockLocation::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'branch_id', 'type', 'code', 'name']);
        $locationIds = array_values($locations
            ->map(fn (StockLocation $location): string => $location->id)
            ->all());

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive', 'recalled'])],
            'expiry' => ['nullable', Rule::in(['all', 'expired', 'expiring_30', 'expiring_90', 'missing'])],
            'location_id' => ['nullable', Rule::in($locationIds)],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $expiry = (string) ($filters['expiry'] ?? 'all');
        $locationId = $filters['location_id'] ?? null;
        $scopedLocationIds = is_string($locationId) ? [$locationId] : $locationIds;

        $products = Product::query()
            ->where('organization_id', $organizationId)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('sku', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhereHas('batches', fn ($query) => $query->where('lot_number', 'like', "%{$search}%"))
                ->orWhereHas('barcodeTokens', fn ($query) => $query->where('code', 'like', "%{$search}%"))))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($expiry === 'expired', fn ($query) => $query->whereHas('batches', fn ($query) => $query->whereDate('expires_on', '<', today())))
            ->when($expiry === 'expiring_30', fn ($query) => $query->whereHas('batches', fn ($query) => $query->whereBetween('expires_on', [today(), today()->addDays(30)])))
            ->when($expiry === 'expiring_90', fn ($query) => $query->whereHas('batches', fn ($query) => $query->whereBetween('expires_on', [today(), today()->addDays(90)])))
            ->when($expiry === 'missing', fn ($query) => $query->where('requires_expiry', true)->whereHas('batches', fn ($query) => $query->whereNull('expires_on')))
            ->withCount('barcodeTokens')
            ->with(['batches' => fn ($query) => $query->orderByRaw('expires_on is null, expires_on')->orderBy('lot_number')])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        $productIds = $products->getCollection()->pluck('id')->all();
        $balanceRows = DB::table('stock_balances')
            ->where('organization_id', $organizationId)
            ->whereIn('product_id', $productIds)
            ->whereIn('stock_location_id', $scopedLocationIds)
            ->get(['product_id', 'product_batch_id', 'stock_location_id', 'quantity']);
        $balancesByProduct = $balanceRows->groupBy('product_id');

        $canViewCost = $access->allows($user, 'inventory.cost.view');
        $mappedProducts = $products->getCollection()->map(function (Product $product) use ($balancesByProduct, $canViewCost) {
            $productBalances = $balancesByProduct->get($product->id, collect());

            return [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'type' => $product->type,
                'baseUnit' => $product->base_unit,
                'requiresBatch' => $product->requires_batch,
                'requiresExpiry' => $product->requires_expiry,
                'status' => $product->status,
                'tokenCount' => $product->barcode_tokens_count,
                'legacyChecklist' => data_get($product->metadata, 'legacy_checklist'),
                'totalQuantity' => $this->sumQuantities($productBalances->pluck('quantity')->all()),
                'batches' => $product->batches->filter(function ($batch) use ($productBalances): bool {
                    return $productBalances->contains('product_batch_id', $batch->id);
                })->map(function ($batch) use ($productBalances, $canViewCost) {
                    $batchBalances = $productBalances->where('product_batch_id', $batch->id);

                    return [
                        'id' => $batch->id,
                        'lotNumber' => $batch->lot_number,
                        'manufacturedOn' => $batch->manufactured_on?->toDateString(),
                        'expiresOn' => $batch->expires_on?->toDateString(),
                        'status' => $batch->status,
                        'quantity' => $this->sumQuantities($batchBalances->pluck('quantity')->all()),
                        'unitCostMinor' => $canViewCost ? $batch->unit_cost_minor : null,
                        'currency' => $canViewCost ? $batch->currency : null,
                    ];
                })->values(),
                'locationBalances' => $productBalances->map(fn ($balance) => [
                    'locationId' => $balance->stock_location_id,
                    'batchId' => $balance->product_batch_id,
                    'quantity' => (string) $balance->quantity,
                ])->values(),
            ];
        })->values();

        $recentMovements = DB::table('stock_movements')
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->leftJoin('product_batches', 'product_batches.id', '=', 'stock_movements.product_batch_id')
            ->leftJoin('stock_locations as source', 'source.id', '=', 'stock_movements.from_location_id')
            ->leftJoin('stock_locations as destination', 'destination.id', '=', 'stock_movements.to_location_id')
            ->join('users', 'users.id', '=', 'stock_movements.actor_id')
            ->where('stock_movements.organization_id', $organizationId)
            ->where(fn ($query) => $query->whereIn('stock_movements.from_location_id', $scopedLocationIds)->orWhereIn('stock_movements.to_location_id', $scopedLocationIds))
            ->orderByDesc('stock_movements.occurred_at')
            ->limit(25)
            ->get([
                'stock_movements.id', 'stock_movements.movement_type', 'stock_movements.quantity', 'stock_movements.unit_code',
                'stock_movements.occurred_at', 'stock_movements.reason', 'products.sku', 'products.name as product_name',
                'product_batches.lot_number', 'source.name as from_location', 'destination.name as to_location', 'users.name as actor_name',
            ])->map(fn ($movement) => [
                'id' => $movement->id,
                'type' => $movement->movement_type,
                'quantity' => (string) $movement->quantity,
                'unitCode' => $movement->unit_code,
                'occurredAt' => $movement->occurred_at,
                'reason' => $movement->reason,
                'product' => ['sku' => $movement->sku, 'name' => $movement->product_name],
                'lotNumber' => $movement->lot_number,
                'fromLocation' => $movement->from_location,
                'toLocation' => $movement->to_location,
                'actorName' => $movement->actor_name,
            ])->values();

        $branches = DB::table('branches')->where('organization_id', $organizationId)->whereIn('id', $branchIds)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);

        return Inertia::render('inventory/index', [
            'products' => [
                'data' => $mappedProducts,
                'meta' => ['currentPage' => $products->currentPage(), 'lastPage' => $products->lastPage(), 'total' => $products->total(), 'from' => $products->firstItem(), 'to' => $products->lastItem()],
            ],
            'recentMovements' => $recentMovements,
            'metrics' => [
                'activeProducts' => Product::query()->where('organization_id', $organizationId)->where('status', 'active')->count(),
                'expiredBatches' => $this->scopedBatchCount($organizationId, $scopedLocationIds, fn ($query) => $query->whereDate('product_batches.expires_on', '<', today())),
                'expiringIn30Days' => $this->scopedBatchCount($organizationId, $scopedLocationIds, fn ($query) => $query->whereBetween('product_batches.expires_on', [today(), today()->addDays(30)])),
                'quarantinedBatches' => $this->scopedBatchCount($organizationId, $scopedLocationIds, fn ($query) => $query->where('product_batches.status', 'quarantined')),
                'barcodeTokens' => BarcodeToken::query()->where('organization_id', $organizationId)->count(),
            ],
            'filters' => ['search' => $search, 'status' => $status, 'expiry' => $expiry, 'locationId' => $locationId],
            'options' => [
                'locations' => $locations->map(fn (StockLocation $location) => ['id' => $location->id, 'branchId' => $location->branch_id, 'type' => $location->type, 'code' => $location->code, 'name' => $location->name])->values(),
                'branches' => $branches->map(fn ($branch) => ['id' => $branch->id, 'name' => $branch->name, 'code' => $branch->code])->values(),
                'units' => ['ml', 'l', 'g', 'kg', 'unit', 'piece', 'tablet', 'sachet', 'box'],
            ],
            'permissions' => [
                'createProduct' => $access->allows($user, 'inventory.products.create'),
                'updateProduct' => $access->allows($user, 'inventory.products.update'),
                'createLocation' => $access->allows($user, 'inventory.locations.create'),
                'receive' => $access->allows($user, 'inventory.receive'),
                'lookupBarcode' => $access->allows($user, 'inventory.barcodes.lookup'),
                'viewCost' => $canViewCost,
            ],
        ]);
    }

    public function storeProduct(StoreProductRequest $request, RecordAuditEvent $audit): RedirectResponse
    {
        $product = DB::transaction(function () use ($request, $audit): Product {
            $product = Product::create([...$request->validated(), 'organization_id' => $request->organizationId()]);
            $audit->handle($request, $request->organizationId(), 'product.created', $product, ['sku' => $product->sku, 'status' => $product->status]);

            return $product;
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "Product {$product->sku} created."]);

        return to_route('inventory.index');
    }

    public function updateProduct(UpdateProductRequest $request, string $product, RecordAuditEvent $audit): RedirectResponse
    {
        $record = Product::query()->where('organization_id', $request->organizationId())->whereKey($product)->firstOrFail();
        $validated = $request->validated();

        if ($record->status === 'recalled' && $validated['status'] !== 'recalled') {
            throw new ConflictHttpException('Recalled products require a controlled release workflow before reactivation.');
        }

        $hasMovements = DB::table('stock_movements')->where('organization_id', $record->organization_id)->where('product_id', $record->id)->exists();
        $hasTokens = DB::table('barcode_tokens')->where('organization_id', $record->organization_id)->where('product_id', $record->id)->exists();
        $hasBatches = DB::table('product_batches')->where('organization_id', $record->organization_id)->where('product_id', $record->id)->exists();

        if (($hasMovements || $hasTokens) && $record->base_unit !== $validated['base_unit']) {
            throw new ConflictHttpException('The base unit cannot change after stock or barcode evidence exists.');
        }

        if (($hasMovements || $hasTokens || $hasBatches) && $record->requires_batch !== (bool) $validated['requires_batch']) {
            throw new ConflictHttpException('Batch identity cannot change after batch, stock, or barcode evidence exists.');
        }

        if ((bool) $validated['requires_expiry'] && DB::table('product_batches')->where('product_id', $record->id)->whereNull('expires_on')->exists()) {
            throw ValidationException::withMessages(['requires_expiry' => 'Add expiry dates to every existing batch before requiring expiry.']);
        }

        DB::transaction(function () use ($request, $audit, $record, $validated): void {
            $record->fill($validated);
            $changed = array_keys($record->getDirty());
            $record->save();
            $audit->handle($request, $record->organization_id, 'product.updated', $record, ['changed_fields' => $changed]);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "Product {$record->sku} updated."]);

        return to_route('inventory.index');
    }

    public function storeLocation(StoreStockLocationRequest $request, RecordAuditEvent $audit): RedirectResponse
    {
        $location = DB::transaction(function () use ($request, $audit): StockLocation {
            $location = StockLocation::create([...$request->validated(), 'organization_id' => $request->organizationId(), 'is_active' => true]);
            $audit->handle($request, $request->organizationId(), 'stock.location.created', $location, ['code' => $location->code, 'type' => $location->type, 'branch_id' => $location->branch_id]);

            return $location;
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "Stock location {$location->code} created."]);

        return to_route('inventory.index');
    }

    public function receive(ReceiveStockRequest $request, ReceiveStock $receive): RedirectResponse
    {
        try {
            $movement = $receive->handle($request);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['receipt' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Receipt {$movement->id} posted to the stock ledger."]);

        return to_route('inventory.index');
    }

    public function lookupBarcode(Request $request, OrganizationAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'inventory.barcodes.lookup'), 403);
        abort_unless($access->isOrganizationAdministrator($user), 403);
        $validated = $request->validate(['code' => ['required', 'string', 'max:160']]);
        $organizationId = $access->currentOrganizationId($user);
        $token = BarcodeToken::query()
            ->where('organization_id', $organizationId)
            ->where('code', $validated['code'])
            ->with(['product:id,sku,name,base_unit', 'batch:id,lot_number,expires_on,status'])
            ->firstOrFail();

        return response()->json([
            'token' => [
                'id' => $token->id,
                'code' => $token->code,
                'status' => $token->status,
                'quantity' => (string) $token->quantity,
                'unitCode' => $token->unit_code,
                'product' => ['id' => $token->product->id, 'sku' => $token->product->sku, 'name' => $token->product->name],
                'batch' => $token->batch === null ? null : ['id' => $token->batch->id, 'lotNumber' => $token->batch->lot_number, 'expiresOn' => $token->batch->expires_on?->toDateString(), 'status' => $token->batch->status],
                'assignedTo' => $token->assigned_to,
                'lastScannedAt' => $token->last_scanned_at === null
                    ? null
                    : CarbonImmutable::parse((string) $token->last_scanned_at)->toIso8601String(),
            ],
        ]);
    }

    /** @param array<mixed> $quantities */
    private function sumQuantities(array $quantities): string
    {
        $total = BigDecimal::of('0');

        foreach ($quantities as $quantity) {
            $total = $total->plus((string) $quantity);
        }

        return (string) $total->toScale(4);
    }

    /** @param list<string> $locationIds */
    private function scopedBatchCount(string $organizationId, array $locationIds, callable $scope): int
    {
        $query = DB::table('product_batches')
            ->join('stock_balances', 'stock_balances.product_batch_id', '=', 'product_batches.id')
            ->where('product_batches.organization_id', $organizationId)
            ->whereIn('stock_balances.stock_location_id', $locationIds)
            ->where('stock_balances.quantity', '>', 0);
        $scope($query);

        return $query->distinct()->count('product_batches.id');
    }
}
