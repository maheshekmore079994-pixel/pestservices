<?php

namespace App\Domain\Inventory\Support;

use App\Models\VisitMaterialEvent;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;

/**
 * The single definition of which visit-material events count toward the
 * quantity equation. A final outcome stops counting the moment a later
 * approved correction points at it through `reversal_of_id`; an exception
 * report stops being open the moment a decision points at it through
 * `decision_of_id`. Every reader (domain actions, completion guard,
 * controllers, reports, SQL aggregates) must go through this class.
 */
final class MaterialAccounting
{
    public const FINAL_TYPES = ['consumed', 'return_received', 'waste_approved', 'damage_approved', 'loss_approved'];

    public const EXCEPTION_TYPES = ['return_reported', 'loss_reported', 'waste_reported', 'damage_reported'];

    public const PENDING_DECISION_TYPES = [...self::EXCEPTION_TYPES, 'correction_requested'];

    /**
     * Constrain an event query to effective (non-superseded) final outcomes.
     *
     * @param  Builder<VisitMaterialEvent>  $query
     * @return Builder<VisitMaterialEvent>
     */
    public static function effectiveFinal(Builder $query): Builder
    {
        return $query->whereIn('event_type', self::FINAL_TYPES)
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('visit_material_events as corrections')
                ->whereColumn('corrections.reversal_of_id', 'visit_material_events.id'));
    }

    /**
     * Constrain an event query to exception reports still awaiting a decision.
     *
     * @param  Builder<VisitMaterialEvent>  $query
     * @return Builder<VisitMaterialEvent>
     */
    public static function unresolvedException(Builder $query): Builder
    {
        return $query->whereIn('event_type', self::EXCEPTION_TYPES)
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('visit_material_events as decisions')
                ->whereColumn('decisions.decision_of_id', 'visit_material_events.id'));
    }

    /**
     * SQL fragment that sums effective final quantities for the allocation
     * referenced by `$allocationColumn`, for use inside raw aggregates.
     */
    public static function effectiveTotal(string $allocationColumn): Expression
    {
        $types = implode(', ', array_map(fn (string $type) => "'{$type}'", self::FINAL_TYPES));

        return 'coalesce((select sum(accounted.quantity) from visit_material_events as accounted'
            ." where accounted.visit_material_allocation_id = {$allocationColumn}"
            ." and accounted.event_type in ({$types})"
            .' and not exists (select 1 from visit_material_events as corrections where corrections.reversal_of_id = accounted.id)), 0)');
    }

    /**
     * Account an already-loaded event collection without further queries.
     *
     * @param  Collection<int, VisitMaterialEvent>  $events
     * @return array{
     *   effective: BigDecimal,
     *   openExceptions: BigDecimal,
     *   pendingExceptions: int,
     *   supersededIds: list<string>,
     *   resolvedIds: list<string>
     * }
     */
    public static function fromEvents(Collection $events): array
    {
        /** @var list<string> $supersededIds */
        $supersededIds = $events->pluck('reversal_of_id')->filter()->values()->all();
        /** @var list<string> $resolvedIds */
        $resolvedIds = $events->pluck('decision_of_id')->filter()->values()->all();
        $effective = BigDecimal::zero();
        $openExceptions = BigDecimal::zero();
        $pending = 0;

        foreach ($events as $event) {
            if (self::isEffectiveFinal($event, $supersededIds)) {
                $effective = $effective->plus((string) $event->quantity);
            } elseif (self::isUnresolvedException($event, $resolvedIds)) {
                $openExceptions = $openExceptions->plus((string) $event->quantity);
                $pending++;
            }
        }

        return [
            'effective' => $effective,
            'openExceptions' => $openExceptions,
            'pendingExceptions' => $pending,
            'supersededIds' => $supersededIds,
            'resolvedIds' => $resolvedIds,
        ];
    }

    /** @param list<string> $supersededIds */
    public static function isEffectiveFinal(VisitMaterialEvent $event, array $supersededIds): bool
    {
        return in_array($event->event_type, self::FINAL_TYPES, true)
            && ! in_array($event->id, $supersededIds, true);
    }

    /** @param list<string> $resolvedIds */
    public static function isUnresolvedException(VisitMaterialEvent $event, array $resolvedIds): bool
    {
        return in_array($event->event_type, self::EXCEPTION_TYPES, true)
            && ! in_array($event->id, $resolvedIds, true);
    }
}
