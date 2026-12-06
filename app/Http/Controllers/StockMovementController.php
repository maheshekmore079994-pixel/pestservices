<?php

namespace App\Http\Controllers;

use App\Models\StockLocation;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StockMovementController extends Controller
{
    public function __invoke(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'inventory.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $locations = StockLocation::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
        $locationIds = $locations->pluck('id')->all();
        $types = DB::table('stock_movements')
            ->where('organization_id', $organizationId)
            ->distinct()
            ->orderBy('movement_type')
            ->pluck('movement_type')
            ->all();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['all', ...$types])],
            'location_id' => ['nullable', Rule::in(['all', ...$locationIds])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $type = (string) ($filters['type'] ?? 'all');
        $locationId = (string) ($filters['location_id'] ?? 'all');
        $scopedLocationIds = $locationId === 'all' ? $locationIds : [$locationId];
        $movements = DB::table('stock_movements')
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->leftJoin('product_batches', 'product_batches.id', '=', 'stock_movements.product_batch_id')
            ->leftJoin('stock_locations as source', 'source.id', '=', 'stock_movements.from_location_id')
            ->leftJoin('stock_locations as destination', 'destination.id', '=', 'stock_movements.to_location_id')
            ->join('users', 'users.id', '=', 'stock_movements.actor_id')
            ->where('stock_movements.organization_id', $organizationId)
            ->where(fn ($query) => $query
                ->whereIn('stock_movements.from_location_id', $scopedLocationIds)
                ->orWhereIn('stock_movements.to_location_id', $scopedLocationIds))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('products.sku', 'like', "%{$search}%")
                ->orWhere('products.name', 'like', "%{$search}%")
                ->orWhere('product_batches.lot_number', 'like', "%{$search}%")
                ->orWhere('stock_movements.source_id', 'like', "%{$search}%")))
            ->when($type !== 'all', fn ($query) => $query->where('stock_movements.movement_type', $type))
            ->orderByDesc('stock_movements.occurred_at')
            ->paginate(30, [
                'stock_movements.id', 'stock_movements.movement_type', 'stock_movements.quantity',
                'stock_movements.unit_code', 'stock_movements.occurred_at', 'stock_movements.reason',
                'stock_movements.source_type', 'stock_movements.source_id', 'stock_movements.reversal_of_id',
                'products.sku', 'products.name as product_name', 'product_batches.lot_number',
                'source.name as from_location', 'destination.name as to_location', 'users.name as actor_name',
            ])
            ->withQueryString();

        return Inertia::render('inventory/movements', [
            'movements' => [
                'data' => collect($movements->items())->map(fn ($movement) => [
                    'id' => $movement->id,
                    'type' => $movement->movement_type,
                    'quantity' => (string) $movement->quantity,
                    'unitCode' => $movement->unit_code,
                    'occurredAt' => $movement->occurred_at,
                    'reason' => $movement->reason,
                    'sourceType' => $movement->source_type,
                    'sourceId' => $movement->source_id,
                    'reversalOfId' => $movement->reversal_of_id,
                    'product' => ['sku' => $movement->sku, 'name' => $movement->product_name],
                    'lotNumber' => $movement->lot_number,
                    'fromLocation' => $movement->from_location,
                    'toLocation' => $movement->to_location,
                    'actorName' => $movement->actor_name,
                ])->values(),
                'meta' => [
                    'currentPage' => $movements->currentPage(), 'lastPage' => $movements->lastPage(),
                    'total' => $movements->total(), 'from' => $movements->firstItem(), 'to' => $movements->lastItem(),
                ],
            ],
            'filters' => ['search' => $search, 'type' => $type, 'locationId' => $locationId],
            'options' => ['types' => $types, 'locations' => $locations],
        ]);
    }
}
