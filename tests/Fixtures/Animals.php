<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Tests\Fixtures;

use AiNostra\Lifecycle\Concerns\HasLifecycle;
use AiNostra\Lifecycle\Contracts\EndsLifecycle;
use AiNostra\Lifecycle\Contracts\GuardsHistory;
use AiNostra\Lifecycle\Contracts\LifecycleEvent;
use AiNostra\Lifecycle\Contracts\Projector;
use AiNostra\Lifecycle\Contracts\ReversesEnd;
use AiNostra\Lifecycle\Contracts\StartsLifecycle;
use AiNostra\Lifecycle\Event;
use AiNostra\Lifecycle\Exceptions\LifecycleViolation;
use AiNostra\Lifecycle\History;
use AiNostra\Lifecycle\Models\EventRecord;
use AiNostra\PartialDate\Casts\AsPartialDate;
use AiNostra\PartialDate\PartialDate;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string|null $name
 * @property PartialDate|null $born_on
 * @property PartialDate|null $died_on
 * @property bool $alive
 */
final class Animal extends Model
{
    use HasLifecycle;
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'born_on' => AsPartialDate::class,
            'died_on' => AsPartialDate::class,
            'alive' => 'boolean',
        ];
    }
}

enum RenameReason: string
{
    case Owner = 'owner';
    case Registry = 'registry';
}

final class Born extends Event implements StartsLifecycle
{
    public static function type(): string
    {
        return 'born';
    }

    public function __construct(
        public readonly string $name,
        ?PartialDate $occurredOn = null,
    ) {
        parent::__construct($occurredOn);
    }
}

final class Renamed extends Event implements GuardsHistory
{
    public static function type(): string
    {
        return 'renamed';
    }

    public function __construct(
        public readonly string $name,
        public readonly RenameReason $reason = RenameReason::Owner,
        ?PartialDate $occurredOn = null,
    ) {
        parent::__construct($occurredOn);
    }

    public function guard(History $before): void
    {
        $current = $before->latest(self::class)->name ?? $before->latest(Born::class)?->name;

        if ($current === $this->name) {
            throw LifecycleViolation::custom('same_name', "The animal is already called {$this->name}.");
        }
    }
}

final class Died extends Event implements EndsLifecycle
{
    public static function type(): string
    {
        return 'died';
    }
}

final class FoundAlive extends Event implements ReversesEnd
{
    public static function type(): string
    {
        return 'found_alive';
    }
}

final class Vaccinated extends Event
{
    public static function type(): string
    {
        return 'vaccinated';
    }

    /**
     * @param  list<string>  $diseases
     */
    public function __construct(
        public readonly array $diseases,
        public readonly ?PartialDate $nextDose = null,
        ?PartialDate $occurredOn = null,
    ) {
        parent::__construct($occurredOn);
    }
}

final class AnimalProjector implements Projector
{
    public function reset(Model $subject): void
    {
        $subject->setAttribute('name', null);
        $subject->setAttribute('born_on', null);
        $subject->setAttribute('died_on', null);
        $subject->setAttribute('alive', true);
    }

    public function apply(Model $subject, LifecycleEvent $event, EventRecord $record): void
    {
        match (true) {
            $event instanceof Born => $subject->fill(['name' => $event->name, 'born_on' => $event->occurredOn, 'alive' => true]),
            $event instanceof Renamed => $subject->setAttribute('name', $event->name),
            $event instanceof Died => $subject->fill(['died_on' => $event->occurredOn, 'alive' => false]),
            $event instanceof FoundAlive => $subject->fill(['died_on' => null, 'alive' => true]),
            default => null,
        };
    }
}
