<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Events;

use AiNostra\Lifecycle\Contracts\LifecycleEvent;
use AiNostra\Lifecycle\Models\EventRecord;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Model;

final readonly class EventRecorded implements ShouldDispatchAfterCommit
{
    public function __construct(
        public Model $subject,
        public EventRecord $record,
        public LifecycleEvent $event,
    ) {}
}
