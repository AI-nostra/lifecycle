<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle;

use AiNostra\Lifecycle\Contracts\LifecycleEvent;
use AiNostra\Lifecycle\Models\EventRecord;
use AiNostra\PartialDate\PartialDate;

/**
 * One event of the effective history: the event object and the row it came from.
 * For a corrected event, $record is the latest correction and $originalId the first row.
 */
final readonly class HistoryEntry
{
    public function __construct(
        public LifecycleEvent $event,
        public EventRecord $record,
        public ?int $originalId,
    ) {}

    public function occurredOn(): ?PartialDate
    {
        return $this->event->occurredOn();
    }

    public function type(): string
    {
        return $this->event::type();
    }

    public function isCorrected(): bool
    {
        return $this->record->isCorrection();
    }
}
