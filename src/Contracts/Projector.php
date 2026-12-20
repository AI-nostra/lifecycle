<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Contracts;

use AiNostra\Lifecycle\Models\EventRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Turns events into the subject's current-state columns. The engine saves the subject
 * after calling it; a projector only sets attributes.
 *
 * Projections must be rebuildable: reset() followed by apply() for every event of the
 * effective history, in order, must give the same state.
 */
interface Projector
{
    /**
     * Clear the projected columns before a full rebuild.
     */
    public function reset(Model $subject): void;

    public function apply(Model $subject, LifecycleEvent $event, EventRecord $record): void;
}
