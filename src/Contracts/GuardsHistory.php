<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Contracts;

use AiNostra\Lifecycle\History;

/**
 * An event with domain rules. guard() receives the effective history before this event
 * (after the generic rules passed) and throws LifecycleViolation to reject it.
 *
 * Reject only what is definitely wrong: compare partial dates with isDefinitely*().
 */
interface GuardsHistory
{
    public function guard(History $before): void;
}
