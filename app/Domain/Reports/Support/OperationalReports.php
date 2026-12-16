<?php

namespace App\Domain\Reports\Support;

use App\Domain\Inventory\Support\MaterialAccounting;
use App\Models\ProductBatch;
use App\Models\ServiceVisit;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\VisitMaterialAllocation;
use App\Models\VisitMaterialEvent;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Read models for the reports workspace. Every figure is derived from the
 * append-only ledgers so the screen can be reconciled against the audit pack.
 */
class OperationalReports
{
    /**
     * Batches that still hold stock and expire within the watch window (or already have).
     *
     * @param  list<string>  $branchIds
     * @return list<array<string, mixed>>
     */
    public function expiryWatch(string $organizationId, array $branchIds, int $windowDays = 60): array
    {
        $onHand = StockBalance::query()
            ->selectRaw('product_batch_id, sum(quantity) as on_hand')
            ->where('organization_id', $organizationId)
            ->whereNotNull('product_batch_id')
            ->whereIn('stock_location_id', StockLocation::query()->select('id')->where('organization_id', $organizationId)
                ->where(fn ($query) => $query->whereIn('branch_id', $branchIds)->orWhereNull('branch_id')))
            ->groupBy('product_batch_id')
            ->havingRaw('sum(quantity) > 0')
            ->pluck('on_hand', 'product_batch_id');

        if ($onHand->isEmpty()) {
            return [];
        }

        $horizon = today()->addDays($windowDays);

        $rows = ProductBatch::query()
            ->whereIn('id', $onHand->keys()->all())
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', $horizon)
            ->with('product:id,sku,name,base_unit')
            ->orderBy('expires_on')
            ->get()
            ->map(function (ProductBatch $batch) use ($onHand): array {
                $expiresOn = $batch->expires_on;
                $daysLeft = $expiresOn === null ? null : (int) today()->diffInDays($expiresOn, false);

                return [
                    'batchId' => $batch->id,
                    'lotNumber' => $batch->lot_number,
                    'product' => ['sku' => $batch->product->sku, 'name' => $batch->product->name, 'unit' => $batch->product->base_unit],
                    'expiresOn' => $expiresOn?->toDateString(),
                    'daysLeft' => $daysLeft,
                    'onHand' => $this->plain(BigDecimal::of((string) $onHand[$batch->id])),
                    'status' => $batch->status,
                    'tone' => $daysLeft !== null && $daysLeft < 0 ? 'critical' : ($daysLeft !== null && $daysLeft <= 14 ? 'warning' : 'watch'),
                ];
            })
            ->values()
            ->all();

        return array_values($rows);
    }

    /**
     * Technician variance and batch traceability for allocations issued in the period.
     *
     * @param  list<string>  $branchIds
     * @return array{technicians: list<array<string, mixed>>, batches: list<array<string, mixed>>, totals: array<string, string|int>}
     */
    public function materialOutcomes(string $organizationId, array $branchIds, CarbonInterface $start, CarbonInterface $end): array
    {
        $allocations = VisitMaterialAllocation::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->whereBetween('issued_at', [$start, $end])
            ->with([
                'product:id,sku,name,base_unit', 'batch:id,lot_number,expires_on',
                'workOrder:id,work_order_number,primary_technician_id,appointment_id',
                'workOrder.primaryTechnician:id,name', 'workOrder.appointment:id,client_id', 'workOrder.appointment.client:id,name',
                'events' => fn ($query) => $query->orderBy('occurred_at'),
            ])
            ->get();

        $technicians = [];
        $batches = [];
        $totals = ['allocations' => 0, 'issued' => BigDecimal::zero(), 'consumed' => BigDecimal::zero(), 'returned' => BigDecimal::zero(), 'writtenOff' => BigDecimal::zero(), 'openExceptions' => 0];

        foreach ($allocations as $allocation) {
            $accounting = MaterialAccounting::fromEvents($allocation->events);
            $byType = $this->effectiveByType($allocation->events, $accounting['supersededIds']);
            $issued = BigDecimal::of((string) $allocation->issued_quantity);
            $consumed = $byType['consumed'];
            $returned = $byType['return_received'];
            $writtenOff = $byType['waste_approved']->plus($byType['damage_approved'])->plus($byType['loss_approved']);
            $unaccounted = $issued->minus($accounting['effective'])->minus($accounting['openExceptions']);
            $technician = $allocation->workOrder->primaryTechnician;
            $key = (string) $technician->id;

            $technicians[$key] ??= [
                'technicianId' => $technician->id, 'name' => $technician->name, 'allocations' => 0, 'open' => 0,
                'issued' => BigDecimal::zero(), 'consumed' => BigDecimal::zero(), 'returned' => BigDecimal::zero(),
                'writtenOff' => BigDecimal::zero(), 'unaccounted' => BigDecimal::zero(), 'pendingExceptions' => 0, 'units' => [],
            ];
            $row = &$technicians[$key];
            $row['allocations']++;
            $row['open'] += $allocation->status === 'open' ? 1 : 0;
            $row['issued'] = $row['issued']->plus($issued);
            $row['consumed'] = $row['consumed']->plus($consumed);
            $row['returned'] = $row['returned']->plus($returned);
            $row['writtenOff'] = $row['writtenOff']->plus($writtenOff);
            $row['unaccounted'] = $row['unaccounted']->plus($unaccounted->isNegative() ? BigDecimal::zero() : $unaccounted);
            $row['pendingExceptions'] += $accounting['pendingExceptions'];
            $row['units'][$allocation->unit_code] = true;
            unset($row);

            if ($allocation->batch !== null) {
                $batchKey = $allocation->batch->id;
                $batches[$batchKey] ??= [
                    'batchId' => $allocation->batch->id, 'lotNumber' => $allocation->batch->lot_number,
                    'expiresOn' => $allocation->batch->expires_on?->toDateString(),
                    'product' => ['sku' => $allocation->product->sku, 'name' => $allocation->product->name, 'unit' => $allocation->product->base_unit],
                    'issued' => BigDecimal::zero(), 'consumed' => BigDecimal::zero(), 'workOrders' => [], 'clients' => [], 'lastUsedAt' => '',
                ];
                $batch = &$batches[$batchKey];
                $batch['issued'] = $batch['issued']->plus($issued);
                $batch['consumed'] = $batch['consumed']->plus($consumed);
                $batch['workOrders'][$allocation->workOrder->work_order_number] = true;
                $batch['clients'][$allocation->workOrder->appointment->client->name] = true;
                $batch['lastUsedAt'] = max($batch['lastUsedAt'], $allocation->issued_at->toIso8601String());
                unset($batch);
            }

            $totals['allocations']++;
            $totals['issued'] = $totals['issued']->plus($issued);
            $totals['consumed'] = $totals['consumed']->plus($consumed);
            $totals['returned'] = $totals['returned']->plus($returned);
            $totals['writtenOff'] = $totals['writtenOff']->plus($writtenOff);
            $totals['openExceptions'] += $accounting['pendingExceptions'];
        }

        $technicianRows = collect($technicians)
            ->map(fn (array $row): array => [
                'technicianId' => $row['technicianId'], 'name' => $row['name'], 'allocations' => $row['allocations'], 'open' => $row['open'],
                'issued' => $this->plain($row['issued']), 'consumed' => $this->plain($row['consumed']), 'returned' => $this->plain($row['returned']),
                'writtenOff' => $this->plain($row['writtenOff']), 'unaccounted' => $this->plain($row['unaccounted']),
                'pendingExceptions' => $row['pendingExceptions'],
                'variancePercent' => $row['issued']->isZero() ? 0 : $row['writtenOff']->plus($row['unaccounted'])->multipliedBy(100)->dividedBy($row['issued'], 0, RoundingMode::HalfUp)->toInt(),
                'units' => array_keys($row['units']),
            ])
            ->sortByDesc(fn (array $row) => $row['variancePercent'])
            ->values()
            ->all();
        $batchRows = collect($batches)
            ->map(fn (array $row): array => [
                'batchId' => $row['batchId'], 'lotNumber' => $row['lotNumber'], 'expiresOn' => $row['expiresOn'], 'product' => $row['product'],
                'issued' => $this->plain($row['issued']), 'consumed' => $this->plain($row['consumed']),
                'workOrders' => count($row['workOrders']), 'clients' => count($row['clients']), 'lastUsedAt' => $row['lastUsedAt'] === '' ? null : $row['lastUsedAt'],
            ])
            ->sortByDesc(fn (array $row) => (string) $row['lastUsedAt'])
            ->values()
            ->all();

        return [
            'technicians' => array_values($technicianRows),
            'batches' => array_values($batchRows),
            'totals' => [
                'allocations' => $totals['allocations'],
                'issued' => $this->plain($totals['issued']),
                'consumed' => $this->plain($totals['consumed']),
                'returned' => $this->plain($totals['returned']),
                'writtenOff' => $this->plain($totals['writtenOff']),
                'openExceptions' => $totals['openExceptions'],
            ],
        ];
    }

    /**
     * Queues an auditor expects an office to clear before month end.
     *
     * @param  list<string>  $branchIds
     * @return list<array{key: string, label: string, count: int, href: string, tone: string}>
     */
    public function exceptionQueues(string $organizationId, array $branchIds): array
    {
        $allocations = VisitMaterialAllocation::query()->where('organization_id', $organizationId)->whereIn('branch_id', $branchIds);
        $visits = ServiceVisit::query()->where('organization_id', $organizationId)->whereIn('branch_id', $branchIds);

        return [
            [
                'key' => 'pendingExceptions', 'label' => 'Material exceptions awaiting decision',
                'count' => (clone $allocations)->where('status', 'open')->whereHas('events', fn ($query) => $query->unresolvedException())->count(),
                'href' => '/visit-materials?status=exceptions', 'tone' => 'critical',
            ],
            [
                'key' => 'staleAllocations', 'label' => 'Open allocations older than seven days',
                'count' => (clone $allocations)->where('status', 'open')->where('issued_at', '<', now()->subDays(7))->count(),
                'href' => '/visit-materials?status=open', 'tone' => 'warning',
            ],
            [
                'key' => 'correctionRequired', 'label' => 'Visits returned for correction',
                'count' => (clone $visits)->where('status', 'correction_required')->count(),
                'href' => '/visits?status=correction_required', 'tone' => 'warning',
            ],
            [
                'key' => 'awaitingReview', 'label' => 'Submitted visits awaiting review',
                'count' => (clone $visits)->where('status', 'submitted')->count(),
                'href' => '/visit-reviews?status=submitted', 'tone' => 'review',
            ],
            [
                'key' => 'awaitingClose', 'label' => 'Reviewed visits awaiting completion',
                'count' => (clone $visits)->where('status', 'reviewed')->count(),
                'href' => '/visit-reviews?status=reviewed', 'tone' => 'review',
            ],
        ];
    }

    /**
     * @param  Collection<int, VisitMaterialEvent>  $events
     * @param  list<string>  $supersededIds
     * @return array<string, BigDecimal>
     */
    private function effectiveByType(Collection $events, array $supersededIds): array
    {
        $totals = array_fill_keys(MaterialAccounting::FINAL_TYPES, BigDecimal::zero());

        foreach ($events as $event) {
            if (! in_array($event->event_type, MaterialAccounting::FINAL_TYPES, true) || in_array($event->id, $supersededIds, true)) {
                continue;
            }
            $totals[$event->event_type] = $totals[$event->event_type]->plus(BigDecimal::of((string) ($event->quantity ?? '0')));
        }

        return $totals;
    }

    private function plain(BigDecimal $value): string
    {
        $scaled = (string) $value->toScale(4);

        return str_contains($scaled, '.') ? rtrim(rtrim($scaled, '0'), '.') : $scaled;
    }
}
