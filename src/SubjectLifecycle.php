<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle;

use AiNostra\Lifecycle\Contracts\LifecycleEvent;
use AiNostra\Lifecycle\Contracts\Projector;
use AiNostra\Lifecycle\Contracts\StartsLifecycle;
use AiNostra\Lifecycle\Events\EventCorrected;
use AiNostra\Lifecycle\Events\EventRecorded;
use AiNostra\Lifecycle\Events\EventVoided;
use AiNostra\Lifecycle\Events\LifecycleRebuilt;
use AiNostra\Lifecycle\Exceptions\LifecycleConfigurationException;
use AiNostra\Lifecycle\Exceptions\LifecycleViolation;
use AiNostra\Lifecycle\Models\EventRecord;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The lifecycle of one subject. Get it with Lifecycle::for($model) or $model->lifecycle().
 *
 * Every write runs in a transaction that locks the subject row, checks the whole resulting
 * history against the generic rules and the events' guards, appends one row and updates the
 * projection. Laravel events are dispatched after commit.
 */
final class SubjectLifecycle
{
    public function __construct(
        private readonly Model $subject,
        private readonly SubjectDefinition $definition,
        private readonly GenericRules $rules,
        private readonly Container $container,
    ) {}

    /**
     * Records a new event. A subject that is not saved yet is saved in the same transaction,
     * after its starting event has been projected onto it.
     *
     * @throws LifecycleViolation
     */
    public function record(LifecycleEvent $event, ?string $recordedBy = null): EventRecord
    {
        $this->ensureRegistered($event);

        return $this->connection()->transaction(function () use ($event, $recordedBy): EventRecord {
            $isNew = ! $this->subject->exists;
            $current = $isNew ? [] : $this->lockAndLoad();

            $record = $this->newRecord($event, $recordedBy);
            $entry = new HistoryEntry($event, $record, null);
            $entries = self::order([...$current, $entry]);
            $this->rules->check(new History($entries));

            if ($isNew) {
                $this->project($entries, reset: true);
            }

            $this->persist($record);

            if (! $isNew) {
                if (end($entries) === $entry) {
                    $this->projector()?->apply($this->subject, $event, $record);
                    $this->subject->save();
                } else {
                    $this->project($entries, reset: true); // a late event: replay everything
                }
            }

            $this->dispatch(new EventRecorded($this->subject, $record, $event));

            return $record;
        });
    }

    /**
     * Replaces an event that was recorded wrongly (a typo, a wrong date). The original row
     * stays; the replacement must be of the same type and the corrected history must pass
     * all rules.
     *
     * @throws LifecycleViolation
     */
    public function correct(EventRecord|int $original, LifecycleEvent $replacement, ?string $recordedBy = null): EventRecord
    {
        $this->ensureRegistered($replacement);

        return $this->connection()->transaction(function () use ($original, $replacement, $recordedBy): EventRecord {
            $current = $this->lockAndLoad();
            $target = $this->find($current, $original);

            if ($replacement::class !== $target->event::class) {
                throw LifecycleViolation::differentType($target->type(), $replacement::type());
            }

            $record = $this->newRecord($replacement, $recordedBy);
            $record->corrects_id = $target->originalId;

            $entries = self::order(array_map(
                static fn (HistoryEntry $entry): HistoryEntry => $entry === $target
                    ? new HistoryEntry($replacement, $record, $target->originalId)
                    : $entry,
                $current,
            ));
            $this->rules->check(new History($entries));

            $this->persist($record);
            $this->project($entries, reset: true);

            $this->dispatch(new EventCorrected($this->subject, $record, $target->record, $replacement));

            return $record;
        });
    }

    /**
     * Removes an event that should never have been recorded. The rows stay for the audit
     * trail; the history without the event must still pass all rules.
     *
     * @throws LifecycleViolation
     */
    public function void(EventRecord|int $original, ?string $reason = null, ?string $recordedBy = null): EventRecord
    {
        return $this->connection()->transaction(function () use ($original, $reason, $recordedBy): EventRecord {
            $current = $this->lockAndLoad();
            $target = $this->find($current, $original);

            $entries = array_values(array_filter($current, static fn (HistoryEntry $entry): bool => $entry !== $target));
            $this->rules->check(new History($entries));

            $record = EventRecord::in($this->definition->getTable())->fill([
                'type' => EventRecord::VOID_TYPE,
                'occurred_on' => null,
                'payload' => ['reason' => $reason],
                'recorded_at' => CarbonImmutable::now(),
                'recorded_by' => $recordedBy,
                'corrects_id' => $target->originalId,
            ]);

            $this->persist($record);
            $this->project($entries, reset: true);

            $this->dispatch(new EventVoided($this->subject, $record, $target->record));

            return $record;
        });
    }

    /**
     * The effective history, optionally as the system knew it at a past moment
     * (rows recorded after $asKnownOn are ignored).
     */
    public function history(?DateTimeInterface $asKnownOn = null): History
    {
        if (! $this->subject->exists) {
            return new History;
        }

        return new History($this->load($asKnownOn));
    }

    /**
     * Every stored row, corrections and voids included, in the order they were recorded.
     *
     * @return Collection<int, EventRecord>
     */
    public function records(): Collection
    {
        if (! $this->subject->exists) {
            return new Collection;
        }

        return $this->query()->orderBy('id')->get();
    }

    /**
     * Rebuilds the projection from the effective history.
     */
    public function rebuild(): void
    {
        $this->connection()->transaction(function (): void {
            $this->project($this->lockAndLoad(), reset: true);
            $this->dispatch(new LifecycleRebuilt($this->subject));
        });
    }

    /**
     * @return Builder<EventRecord>
     */
    public function query(): Builder
    {
        $query = EventRecord::in($this->definition->getTable())->newQuery()
            ->where($this->definition->getForeignKey(), $this->subject->getKey());

        if ($this->definition->getTypeColumn() !== null) {
            $query->where($this->definition->getTypeColumn(), $this->subject->getMorphClass());
        }

        return $query;
    }

    public function subject(): Model
    {
        return $this->subject;
    }

    /**
     * Starting event first, then by real-life date (earliest day, then latest day); undated
     * events after dated ones; ties in the order they were first recorded.
     *
     * @param  list<HistoryEntry>  $entries
     * @return list<HistoryEntry>
     */
    private static function order(array $entries): array
    {
        $key = static function (HistoryEntry $entry): array {
            $date = $entry->occurredOn();

            return [
                $entry->event instanceof StartsLifecycle ? 0 : 1,
                $date === null ? 1 : 0,
                $date?->earliest()->format('Ymd') ?? '',
                $date?->latest()->format('Ymd') ?? '',
                $entry->originalId ?? PHP_INT_MAX,
            ];
        };

        usort($entries, static fn (HistoryEntry $a, HistoryEntry $b): int => $key($a) <=> $key($b));

        return $entries;
    }

    /**
     * @return list<HistoryEntry>
     */
    private function lockAndLoad(): array
    {
        $this->subject->newQuery()->whereKey($this->subject->getKey())->lockForUpdate()->first();

        return $this->load();
    }

    /**
     * @return list<HistoryEntry>
     */
    private function load(?DateTimeInterface $asKnownOn = null): array
    {
        $query = $this->query()->orderBy('id');

        if ($asKnownOn !== null) {
            $query->where('recorded_at', '<=', CarbonImmutable::instance($asKnownOn)->format('Y-m-d H:i:s.u'));
        }

        /** @var array<int, EventRecord> $originals */
        $originals = [];
        /** @var array<int, int> $rootOf */
        $rootOf = [];
        /** @var array<int, EventRecord> $latest */
        $latest = [];

        foreach ($query->get() as $row) {
            if ($row->corrects_id === null) {
                $originals[$row->id] = $row;
                $rootOf[$row->id] = $row->id;

                continue;
            }

            $root = $rootOf[$row->corrects_id] ?? $row->corrects_id;
            $rootOf[$row->id] = $root;
            $latest[$root] = $row;
        }

        $entries = [];

        foreach ($originals as $id => $original) {
            $row = $latest[$id] ?? $original;

            if (! $row->isVoid()) {
                $entries[] = new HistoryEntry($this->hydrate($row), $row, $id);
            }
        }

        return self::order($entries);
    }

    /**
     * @param  list<HistoryEntry>  $entries
     */
    private function find(array $entries, EventRecord|int $record): HistoryEntry
    {
        $id = $record instanceof EventRecord ? $record->id : $record;

        foreach ($entries as $entry) {
            if ($entry->originalId === $id || $entry->record->id === $id) {
                return $entry;
            }
        }

        $row = $this->query()->whereKey($id)->first();

        throw $row === null
            ? LifecycleConfigurationException::recordNotFound($id)
            : LifecycleConfigurationException::voidedRecord($id);
    }

    private function hydrate(EventRecord $record): LifecycleEvent
    {
        $class = $this->definition->eventClass($record->type);

        return $class::fromStored($record->payload, $record->occurred_on);
    }

    private function newRecord(LifecycleEvent $event, ?string $recordedBy): EventRecord
    {
        return EventRecord::in($this->definition->getTable())->fill([
            'type' => $event::type(),
            'occurred_on' => $event->occurredOn(),
            'payload' => $event->payload(),
            'recorded_at' => CarbonImmutable::now(),
            'recorded_by' => $recordedBy,
        ]);
    }

    private function persist(EventRecord $record): void
    {
        $record->setAttribute($this->definition->getForeignKey(), $this->subject->getKey());

        if ($this->definition->getTypeColumn() !== null) {
            $record->setAttribute($this->definition->getTypeColumn(), $this->subject->getMorphClass());
        }

        $record->save();
    }

    /**
     * @param  list<HistoryEntry>  $entries
     */
    private function project(array $entries, bool $reset): void
    {
        $projector = $this->projector();

        if ($projector !== null) {
            if ($reset) {
                $projector->reset($this->subject);
            }

            foreach ($entries as $entry) {
                $projector->apply($this->subject, $entry->event, $entry->record);
            }
        }

        $this->subject->save();
    }

    private function projector(): ?Projector
    {
        $class = $this->definition->getProjector();

        return $class === null ? null : $this->container->make($class);
    }

    private function ensureRegistered(LifecycleEvent $event): void
    {
        if (! $this->definition->accepts($event)) {
            throw LifecycleConfigurationException::eventNotRegistered($this->definition->model, $event::class);
        }
    }

    private function dispatch(object $event): void
    {
        $this->container->make(Dispatcher::class)->dispatch($event);
    }

    private function connection(): ConnectionInterface
    {
        return $this->subject->getConnection();
    }
}
