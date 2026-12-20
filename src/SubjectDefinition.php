<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle;

use AiNostra\Lifecycle\Contracts\LifecycleEvent;
use AiNostra\Lifecycle\Contracts\Projector;
use AiNostra\Lifecycle\Exceptions\LifecycleConfigurationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * How one subject type (a model class) keeps its lifecycle. Built fluently:
 *
 *     Lifecycle::subject(Person::class)
 *         ->events([Birth::class, NameChanged::class, Death::class])
 *         ->projector(PersonProjector::class)
 *         ->table('person_events');
 */
final class SubjectDefinition
{
    /** @var array<string, class-string<LifecycleEvent>> type code => class */
    private array $events = [];

    /** @var class-string<Projector>|null */
    private ?string $projector = null;

    private ?string $table = null;

    private ?string $foreignKey = null;

    private ?string $typeColumn = null;

    /**
     * @param  class-string<Model>  $model
     */
    public function __construct(
        public readonly string $model,
    ) {}

    /**
     * Adds events; call again to add more (for example from another package).
     *
     * @param  list<class-string<LifecycleEvent>>  $events
     */
    public function events(array $events): self
    {
        foreach ($events as $class) {
            $type = $class::type();

            if (isset($this->events[$type]) && $this->events[$type] !== $class) {
                throw LifecycleConfigurationException::duplicateType($type, $this->events[$type], $class);
            }

            $this->events[$type] = $class;
        }

        return $this;
    }

    /**
     * @param  class-string<Projector>  $projector
     */
    public function projector(string $projector): self
    {
        $this->projector = $projector;

        return $this;
    }

    public function table(string $table): self
    {
        $this->table = $table;

        return $this;
    }

    public function foreignKey(string $column): self
    {
        $this->foreignKey = $column;

        return $this;
    }

    /**
     * Store events in a table shared by several small domains, told apart by subject_type
     * (the model's morph class). Create it with LifecycleTable::create($table, shared: true).
     */
    public function sharedTable(string $table): self
    {
        $this->table = $table;
        $this->foreignKey = 'subject_id';
        $this->typeColumn = 'subject_type';

        return $this;
    }

    public function getTable(): string
    {
        return $this->table ?? Str::snake(class_basename($this->model)).'_events';
    }

    public function getForeignKey(): string
    {
        return $this->foreignKey ?? Str::snake(class_basename($this->model)).'_id';
    }

    public function getTypeColumn(): ?string
    {
        return $this->typeColumn;
    }

    /**
     * @return class-string<Projector>|null
     */
    public function getProjector(): ?string
    {
        return $this->projector;
    }

    /**
     * @return array<string, class-string<LifecycleEvent>>
     */
    public function getEvents(): array
    {
        return $this->events;
    }

    /**
     * @return class-string<LifecycleEvent>
     */
    public function eventClass(string $type): string
    {
        return $this->events[$type] ?? throw LifecycleConfigurationException::unknownEventType($this->model, $type);
    }

    public function accepts(LifecycleEvent $event): bool
    {
        return ($this->events[$event::type()] ?? null) === $event::class;
    }
}
