<?php

namespace App\Http\Controllers;

use App\Models\BarcodeToken;
use App\Models\Product;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BarcodeRegistryController extends Controller
{
    public function __invoke(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'inventory.barcodes.lookup'), 403);
        abort_unless($access->isOrganizationAdministrator($user), 403);
        $organizationId = $access->currentOrganizationId($user);
        $products = Product::query()
            ->where('organization_id', $organizationId)
            ->orderBy('name')
            ->get(['id', 'sku', 'name']);
        $productIds = $products->pluck('id')->all();
        $statuses = ['all', 'available', 'issued', 'consumed', 'returned', 'waste', 'lost', 'void'];
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', Rule::in($statuses)],
            'product_id' => ['nullable', Rule::in(['all', ...$productIds])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $productId = (string) ($filters['product_id'] ?? 'all');
        $tokens = BarcodeToken::query()
            ->where('organization_id', $organizationId)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('code', 'like', "%{$search}%")
                ->orWhere('source_id', 'like', "%{$search}%")
                ->orWhereHas('product', fn ($query) => $query
                    ->where('sku', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%"))))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($productId !== 'all', fn ($query) => $query->where('product_id', $productId))
            ->with(['product:id,sku,name', 'batch:id,lot_number,expires_on', 'assignee:id,name'])
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();
        $statusCounts = DB::table('barcode_tokens')
            ->where('organization_id', $organizationId)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $tokenRows = [];

        foreach ($tokens->getCollection() as $token) {
            $tokenRows[] = [
                'id' => $token->id,
                'code' => $token->code,
                'status' => $token->status,
                'quantity' => (string) $token->quantity,
                'unitCode' => $token->unit_code,
                'product' => ['sku' => $token->product->sku, 'name' => $token->product->name],
                'batch' => $token->batch === null ? null : [
                    'lotNumber' => $token->batch->lot_number,
                    'expiresOn' => $token->batch->expires_on?->toDateString(),
                ],
                'assignee' => $token->assignee?->name,
                'sourceType' => $token->source_type,
                'sourceId' => $token->source_id,
                'lastScannedAt' => $token->last_scanned_at?->toIso8601String(),
                'consumedAt' => $token->consumed_at?->toIso8601String(),
                'metadata' => $token->metadata,
            ];
        }

        return Inertia::render('inventory/barcodes', [
            'tokens' => [
                'data' => $tokenRows,
                'meta' => [
                    'currentPage' => $tokens->currentPage(), 'lastPage' => $tokens->lastPage(),
                    'total' => $tokens->total(), 'from' => $tokens->firstItem(), 'to' => $tokens->lastItem(),
                ],
            ],
            'summary' => [
                'total' => (int) $statusCounts->sum(),
                'available' => (int) ($statusCounts['available'] ?? 0),
                'issued' => (int) ($statusCounts['issued'] ?? 0),
                'consumed' => (int) ($statusCounts['consumed'] ?? 0),
            ],
            'filters' => ['search' => $search, 'status' => $status, 'productId' => $productId],
            'options' => ['statuses' => $statuses, 'products' => $products],
        ]);
    }
}
