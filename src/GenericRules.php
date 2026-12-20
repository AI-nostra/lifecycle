<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle;

use AiNostra\Lifecycle\Contracts\EndsLifecycle;
use AiNostra\Lifecycle\Contracts\GuardsHistory;
use AiNostra\Lifecycle\Contracts\ReversesEnd;
use AiNostra\Lifecycle\Contracts\StartsLifecycle;
use AiNostra\Lifecycle\Exceptions\LifecycleViolation;

/**
 * The rules every lifecycle follows, then each event's own guard().
 *
 * Only definite breaks are rejected: an event dated "2020" next to a death on 2020-03-01
 * might be before it, so it is accepted.
 */
final class GenericRules
{
    public function check(History $history): void
    {
        $entries = $history->entries();

        if ($entries === []) {
            return;
        }

        $starts = array_filter($entries, static fn (HistoryEntry $entry): bool => $entry->event instanceof StartsLifecycle);

        if ($starts === []) {
            throw LifecycleViolation::missingStart();
        }

        if (count($starts) > 1) {
            throw LifecycleViolation::duplicateStart();
        }

        $startDate = $entries[0]->occurredOn();
        $end = null;

        foreach (array_slice($entries, 1) as $entry) {
            $date = $entry->occurredOn();

            if ($startDate !== null && $date !== null && $date->isDefinitelyBefore($startDate)) {
                throw LifecycleViolation::beforeStart($entry->type(), $date->toString(), $startDate->toString());
            }

            $endDate = $end?->occurredOn();

            if ($entry->event instanceof EndsLifecycle) {
                if ($end !== null) {
                    throw LifecycleViolation::alreadyEnded($entry->type());
                }

                $end = $entry;
            } elseif ($entry->event instanceof ReversesEnd) {
                if ($end === null) {
                    throw LifecycleViolation::notEnded($entry->type());
                }

                $end = null;
            } elseif ($end !== null && $date !== null && $endDate !== null && $date->isDefinitelyAfter($endDate)) {
                throw LifecycleViolation::alreadyEnded($entry->type());
            }
        }

        foreach ($entries as $index => $entry) {
            if ($entry->event instanceof GuardsHistory) {
                $entry->event->guard(new History(array_slice($entries, 0, $index)));
            }
        }
    }
}
