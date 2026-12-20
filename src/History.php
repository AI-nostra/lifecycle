<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle;

use AiNostra\Lifecycle\Contracts\EndsLifecycle;
use AiNostra\Lifecycle\Contracts\LifecycleEvent;
use AiNostra\Lifecycle\Contracts\ReversesEnd;
use AiNostra\Lifecycle\Contracts\StartsLifecycle;
use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * The effective history of a subject: corrections applied, voided events removed, in
 * real-life order (the starting event first, then by date).
 *
 * @implements IteratorAggregate<int, HistoryEntry>
 */
final readonly class History implements Countable, IteratorAggregate
{
    /**
     * @param  list<HistoryEntry>  $entries
     */
    public function __construct(
        private array $entries = [],
    ) {}

    /**
     * @return list<HistoryEntry>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    /**
     * @return list<LifecycleEvent>
     */
    public function events(): array
    {
        return array_map(static fn (HistoryEntry $entry): LifecycleEvent => $entry->event, $this->entries);
    }

    public function start(): ?HistoryEntry
    {
        $first = $this->entries[0] ?? null;

        return $first !== null && $first->event instanceof StartsLifecycle ? $first : null;
    }

    public function last(): ?HistoryEntry
    {
        return $this->entries === [] ? null : $this->entries[array_key_last($this->entries)];
    }

    /**
     * The end that is in force at the end of this history, if any.
     */
    public function activeEnd(): ?HistoryEntry
    {
        $end = null;

        foreach ($this->entries as $entry) {
            if ($entry->event instanceof EndsLifecycle) {
                $end = $entry;
            } elseif ($entry->event instanceof ReversesEnd) {
                $end = null;
            }
        }

        return $end;
    }

    public function hasEnded(): bool
    {
        return $this->activeEnd() !== null;
    }

    /**
     * @template T of LifecycleEvent
     *
     * @param  class-string<T>  $class
     * @return list<T>
     */
    public function ofType(string $class): array
    {
        $events = [];

        foreach ($this->entries as $entry) {
            if ($entry->event instanceof $class) {
                $events[] = $entry->event;
            }
        }

        return $events;
    }

    /**
     * @template T of LifecycleEvent
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    public function latest(string $class): ?LifecycleEvent
    {
        $events = $this->ofType($class);

        return $events === [] ? null : $events[array_key_last($events)];
    }

    public function count(): int
    {
        return count($this->entries);
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    /**
     * @return Traversable<int, HistoryEntry>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->entries);
    }
}
