<?php

namespace App\Services\Housekeeping;

use App\Enums\StayChangeKind;
use App\Models\AvailabilityBlock;
use Carbon\CarbonImmutable;

/**
 * Changement d'un séjour au planning du ménage : bloc concerné, nuits [arrivée, départ[,
 * anciennes nuits s'il est déplacé, nombre de voyageurs s'il est connu (réservation directe),
 * nouvelle heure de départ (« 14:00 ») si c'est elle qui change.
 */
final readonly class StayChange
{
    public function __construct(
        public StayChangeKind $kind,
        public int $blockId,
        public int $apartmentId,
        public CarbonImmutable $startsOn,
        public CarbonImmutable $endsOn,
        public ?CarbonImmutable $previousStartsOn = null,
        public ?CarbonImmutable $previousEndsOn = null,
        public ?int $guests = null,
        public ?string $departureTime = null,
    ) {}

    public static function added(AvailabilityBlock $block, ?int $guests = null): self
    {
        return new self(StayChangeKind::Added, $block->id, $block->apartment_id, $block->starts_on, $block->ends_on, guests: $guests);
    }

    /** Séjour annulé, sur ses nuits ou sur celles qu'il occupait avant d'être déplacé. */
    public static function cancelled(AvailabilityBlock $block, ?CarbonImmutable $startsOn = null, ?CarbonImmutable $endsOn = null): self
    {
        return new self(StayChangeKind::Cancelled, $block->id, $block->apartment_id, $startsOn ?? $block->starts_on, $endsOn ?? $block->ends_on);
    }

    /** Heure de départ convenue (départ tardif) ou rendue à celle du logement. */
    public static function departureTime(AvailabilityBlock $block, string $time): self
    {
        return new self(StayChangeKind::DepartureTime, $block->id, $block->apartment_id, $block->starts_on, $block->ends_on, departureTime: $time);
    }

    public static function moved(AvailabilityBlock $block, CarbonImmutable $previousStartsOn, CarbonImmutable $previousEndsOn): self
    {
        return new self(StayChangeKind::Moved, $block->id, $block->apartment_id, $block->starts_on, $block->ends_on, $previousStartsOn, $previousEndsOn);
    }

    /**
     * Jours où le ménage est concerné : arrivées et départs, anciens compris.
     *
     * @return list<CarbonImmutable>
     */
    public function days(): array
    {
        // Heure de départ : seul le jour du départ change pour le ménage.
        if ($this->kind === StayChangeKind::DepartureTime) {
            return [$this->endsOn];
        }

        return array_values(array_filter([$this->startsOn, $this->endsOn, $this->previousStartsOn, $this->previousEndsOn]));
    }
}
