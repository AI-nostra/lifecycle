<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Events;

use AiNostra\Lifecycle\Contracts\LifecycleEvent;
use AiNostra\Lifecycle\Models\EventRecord;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Model;

final readonly class EventCorrected implements ShouldDispatchAfterCommit
{
    public function __construct(
        public Model $subject,
        public EventRecord $correction,
        public EventRecord $corrected,
        public LifecycleEvent $event,
    ) {}
}
