# ai-nostra/lifecycle

A generic life-event engine for Laravel. It keeps an append-only history of what happened to
a subject (a person, an animal, a company, a vehicle), enforces lifecycle rules, applies
corrections without editing history, and maintains a rebuildable current-state projection.
It defines no concrete events: domain packages do.

> **Read-only repository.** This is a split of the [AI-nostra/ecosystem](https://github.com/AI-nostra/ecosystem)
> monorepo. Please open issues and pull requests there.

## Installation

```bash
composer require ai-nostra/lifecycle
```

Requires PHP 8.4+ and Laravel 13.

## Concepts

| Concept | Meaning |
| --- | --- |
| Event | Something that happened, with a real-life date (a [partial date](https://github.com/AI-nostra/partial-date)) and a payload |
| `StartsLifecycle` | The first event (Birth, Incorporation). Exactly one |
| `EndsLifecycle` | Death, Liquidation. Afterwards only `ReversesEnd` events are accepted |
| `ReversesEnd` | Found alive, restored to the registry. The end stays in the history |
| Correction | Replaces a wrongly recorded event with one of the same type; the original row is kept |
| Void | Removes an event that should never have been recorded; the rows are kept |
| Projection | Current-state columns on the subject, rebuilt from the effective history |

Every row has two times: `occurred_on` (when it happened) and `recorded_at` (when the system
learned it), so the history can be read as it was known at any past moment.

## Defining a domain

```php
use AiNostra\Lifecycle\Contracts\{StartsLifecycle, EndsLifecycle, GuardsHistory};
use AiNostra\Lifecycle\Event;

final class Birth extends Event implements StartsLifecycle
{
    public static function type(): string { return 'birth'; }   // stored code, never change it

    public function __construct(public readonly string $name, ?PartialDate $occurredOn = null)
    {
        parent::__construct($occurredOn);
    }
}

final class Death extends Event implements EndsLifecycle
{
    public static function type(): string { return 'death'; }
}
```

Public readonly constructor properties are serialized automatically (scalars, arrays, backed
enums, partial dates, dates). Domain rules go in `guard(History $before)` (implement
`GuardsHistory`) and throw `LifecycleViolation`.

A projector sets the subject's columns:

```php
final class PersonProjector implements Projector
{
    public function reset(Model $person): void { $person->fill(['name' => null, 'died_on' => null]); }

    public function apply(Model $person, LifecycleEvent $event, EventRecord $record): void
    {
        match (true) {
            $event instanceof Birth => $person->name = $event->name,
            $event instanceof Death => $person->died_on = $event->occurredOn,
            default => null,
        };
    }
}
```

Register it in a service provider, and create the events table in a migration:

```php
Lifecycle::subject(Person::class)
    ->events([Birth::class, Death::class])
    ->projector(PersonProjector::class)
    ->table('person_events');           // default: person_events, foreign key person_id

LifecycleTable::create('person_events', 'person_id', references: 'persons');
```

Small domains can share one table: `->sharedTable('lifecycle_events')` and
`LifecycleTable::create('lifecycle_events', shared: true)`.

## Using it

```php
use AiNostra\Lifecycle\Concerns\HasLifecycle;   // on the model

$person = new Person;
$person->lifecycle()->record(new Birth('Nino', PartialDate::parse('1990-05')));  // saves the person too
$record = $person->lifecycle()->record(new Death(PartialDate::parse('2024')), recordedBy: 'clerk-7');

$person->lifecycle()->correct($record, new Death(PartialDate::parse('2023-11-02')));
$person->lifecycle()->void($record, reason: 'wrong person');

$person->history();                               // effective History, real-life order
$person->history(asKnownOn: $lastMonth);          // as the system knew it then
$person->lifecycle()->records();                  // every row, corrections and voids included
$person->lifecycleRecords();                      // the same as a HasMany relation
$person->lifecycle()->rebuild();                  // or: php artisan lifecycle:rebuild
```

Each write locks the subject row, checks the whole resulting history, appends one row and
updates the projection in one transaction. `EventRecorded`, `EventCorrected`, `EventVoided`
and `LifecycleRebuilt` are dispatched after commit.

## Rules

Checked on every write, for the whole history:

1. Exactly one starting event, and it comes first.
2. No event is definitely before the start.
3. After an end, only a reversal is accepted; a reversal needs an end.
4. Each event's own `guard()`.

Only definite breaks are rejected: with partial dates, an event dated `2020` next to a death
on `2020-03-01` might be before it, so it is accepted. `LifecycleViolation::$rule` carries a
stable code (`missing_start`, `duplicate_start`, `before_start`, `already_ended`,
`not_ended`, `different_type` or your own).

## License

MIT. See [LICENSE](LICENSE).
