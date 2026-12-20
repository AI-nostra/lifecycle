<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Events;

use AiNostra\Lifecycle\Models\EventRecord;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Model;

final readonly class EventVoided implements ShouldDispatchAfterCommit
{
    public function __construct(
        public Model $subject,
        public EventRecord $void,
        public EventRecord $voided,
    ) {}
}
