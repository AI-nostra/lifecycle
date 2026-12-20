<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Model;

final readonly class LifecycleRebuilt implements ShouldDispatchAfterCommit
{
    public function __construct(
        public Model $subject,
    ) {}
}
