<?php

declare(strict_types=1);

use AiNostra\Lifecycle\Event;
use AiNostra\Lifecycle\Events\EventCorrected;
use AiNostra\Lifecycle\Events\EventRecorded;
use AiNostra\Lifecycle\Events\EventVoided;
use AiNostra\Lifecycle\Exceptions\LifecycleConfigurationException;
use AiNostra\Lifecycle\Exceptions\LifecycleViolation;
use AiNostra\Lifecycle\Facades\Lifecycle;
use AiNostra\Lifecycle\History;
use AiNostra\Lifecycle\HistoryEntry;
use AiNostra\Lifecycle\Models\EventRecord;
use AiNostra\Lifecycle\Tests\Fixtures\Animal;
use AiNostra\Lifecycle\Tests\Fixtures\Born;
use AiNostra\Lifecycle\Tests\Fixtures\Died;
use AiNostra\Lifecycle\Tests\Fixtures\FoundAlive;
use AiNostra\Lifecycle\Tests\Fixtures\Renamed;
use AiNostra\Lifecycle\Tests\Fixtures\RenameReason;
use AiNostra\Lifecycle\Tests\Fixtures\Vaccinated;
use AiNostra\PartialDate\PartialDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event as EventBus;

function date_(string $value): PartialDate
{
    return PartialDate::parse($value);
}

function bornAnimal(string $name = 'Rex', string $on = '2020-03-12'): Animal
{
    $animal = new Animal;
    $animal->lifecycle()->record(new Born($name, date_($on)));

    return $animal;
}

/**
 * @return list<string>
 */
function types(Animal $animal): array
{
    return array_map(static fn (HistoryEntry $entry): string => $entry->type(), $animal->history()->entries());
}

/**
 * The name carried by each Born and Renamed event, in history order.
 *
 * @return list<string>
 */
function names(History $history): array
{
    $names = [];

    foreach ($history->events() as $event) {
        if ($event instanceof Born || $event instanceof Renamed) {
            $names[] = $event->name;
        }
    }

    return $names;
}

describe('recording', function (): void {
    it('saves a new subject with its starting event and projects it', function (): void {
        $animal = bornAnimal();

        expect($animal->exists)->toBeTrue()
            ->and($animal->fresh()?->name)->toBe('Rex')
            ->and($animal->born_on?->toString())->toBe('2020-03-12')
            ->and(EventRecord::in('animal_events')->count())->toBe(1);
    });

    it('stores type, partial date with bounds, payload and who recorded it', function (): void {
        $animal = bornAnimal();
        $record = $animal->lifecycle()->record(new Renamed('Max', RenameReason::Registry, date_('2021-05')), recordedBy: 'clerk-7');

        $row = EventRecord::in('animal_events')->newQuery()->findOrFail($record->id);

        expect($row->type)->toBe('renamed')
            ->and($row->occurred_on?->toString())->toBe('2021-05')
            ->and($row->getAttributes()['occurred_on_latest'])->toBe('2021-05-31')
            ->and($row->payload)->toBe(['name' => 'Max', 'reason' => 'registry'])
            ->and($row->recorded_by)->toBe('clerk-7')
            ->and($row->recorded_at)->toBeInstanceOf(CarbonImmutable::class);
    });

    it('rehydrates events, including enums, arrays and partial dates', function (): void {
        $animal = bornAnimal();
        $animal->lifecycle()->record(new Renamed('Max', RenameReason::Registry, date_('2021')));
        $animal->lifecycle()->record(new Vaccinated(['rabies', 'distemper'], date_('2022-04'), date_('2021-04-02')));

        $history = Animal::query()->findOrFail($animal->id)->history();
        $renamed = $history->ofType(Renamed::class)[0];
        $vaccinated = $history->ofType(Vaccinated::class)[0];

        expect(types($animal))->toBe(['born', 'renamed', 'vaccinated'])
            ->and($renamed->reason)->toBe(RenameReason::Registry)
            ->and($vaccinated->diseases)->toBe(['rabies', 'distemper'])
            ->and($vaccinated->nextDose?->toString())->toBe('2022-04');
    });

    it('updates the projection incrementally', function (): void {
        $animal = bornAnimal();
        $animal->lifecycle()->record(new Renamed('Max', occurredOn: date_('2021')));
        $animal->lifecycle()->record(new Died(date_('2024-01-02')));

        $fresh = $animal->fresh();

        expect($fresh?->name)->toBe('Max')
            ->and($fresh?->alive)->toBeFalse()
            ->and($fresh?->died_on?->toString())->toBe('2024-01-02');
    });

    it('orders the history by real-life date, not by recording order', function (): void {
        $animal = bornAnimal();
        $animal->lifecycle()->record(new Renamed('Late', occurredOn: date_('2023')));
        $animal->lifecycle()->record(new Renamed('Early', occurredOn: date_('2021')));

        expect(names($animal->history()))->toBe(['Rex', 'Early', 'Late'])
            ->and($animal->fresh()?->name)->toBe('Late'); // a late-arriving event triggers a replay
    });

    it('dispatches EventRecorded after commit', function (): void {
        EventBus::fake([EventRecorded::class]);

        $animal = bornAnimal();

        EventBus::assertDispatched(EventRecorded::class, fn (EventRecorded $e): bool => $e->subject->is($animal) && $e->event instanceof Born);
    });

    it('refuses events that are not registered for the subject', function (): void {
        $animal = bornAnimal();
        $animal->lifecycle()->record(new class extends Event
        {
            public static function type(): string
            {
                return 'unknown';
            }
        });
    })->throws(LifecycleConfigurationException::class, 'is not a registered event');
});

describe('generic rules', function (): void {
    it('requires the first event to start the lifecycle', function (): void {
        (new Animal)->lifecycle()->record(new Renamed('Max'));
    })->throws(LifecycleViolation::class, 'must begin');

    it('allows only one start', function (): void {
        bornAnimal()->lifecycle()->record(new Born('Again', date_('2020')));
    })->throws(LifecycleViolation::class, 'only one starting event');

    it('rejects events definitely before the start', function (): void {
        bornAnimal(on: '2020-03-12')->lifecycle()->record(new Renamed('Max', occurredOn: date_('2020-03-11')));
    })->throws(LifecycleViolation::class, 'before the start');

    it('accepts events that are only possibly before the start', function (): void {
        $animal = bornAnimal(on: '2020-03-12');
        $animal->lifecycle()->record(new Renamed('Max', occurredOn: date_('2020')));

        expect(types($animal))->toBe(['born', 'renamed']);
    });

    it('rejects normal events after an end, and a second end', function (): void {
        $animal = bornAnimal();
        $animal->lifecycle()->record(new Died(date_('2024-01-02')));

        expect(fn () => $animal->lifecycle()->record(new Renamed('Ghost', occurredOn: date_('2024-02'))))
            ->toThrow(LifecycleViolation::class, 'has ended')
            ->and(fn () => $animal->lifecycle()->record(new Died(date_('2025'))))
            ->toThrow(LifecycleViolation::class, 'has ended');
    });

    it('accepts an event dated before the end even if recorded later', function (): void {
        $animal = bornAnimal();
        $animal->lifecycle()->record(new Died(date_('2024-01-02')));
        $animal->lifecycle()->record(new Vaccinated(['rabies'], occurredOn: date_('2023-06-01')));

        expect(types($animal))->toBe(['born', 'vaccinated', 'died']);
    });

    it('reopens the lifecycle after a reversal', function (): void {
        $animal = bornAnimal();
        $animal->lifecycle()->record(new Died(date_('2024-01-02')));
        $animal->lifecycle()->record(new FoundAlive(date_('2024-03-01')));
        $animal->lifecycle()->record(new Renamed('Lucky', occurredOn: date_('2024-04-01')));

        expect($animal->fresh()?->alive)->toBeTrue()
            ->and($animal->fresh()?->name)->toBe('Lucky')
            ->and($animal->history()->hasEnded())->toBeFalse();
    });

    it('rejects a reversal when nothing ended', function (): void {
        bornAnimal()->lifecycle()->record(new FoundAlive(date_('2024')));
    })->throws(LifecycleViolation::class, 'has not ended');

    it('runs the events\' own guards', function (): void {
        bornAnimal('Rex')->lifecycle()->record(new Renamed('Rex', occurredOn: date_('2021')));
    })->throws(LifecycleViolation::class, 'already called Rex');

    it('reports the broken rule as a code', function (): void {
        expect(fn () => bornAnimal()->lifecycle()->record(new FoundAlive))
            ->toThrow(function (LifecycleViolation $violation): void {
                expect($violation->rule)->toBe('not_ended');
            });
    });

    it('leaves nothing behind when a rule fails', function (): void {
        try {
            (new Animal)->lifecycle()->record(new Died);
        } catch (LifecycleViolation) {
        }

        expect(Animal::query()->count())->toBe(0)
            ->and(EventRecord::in('animal_events')->count())->toBe(0);
    });
});

describe('corrections', function (): void {
    it('replaces an event without editing the original row', function (): void {
        $animal = bornAnimal('Rexx');
        $birth = $animal->lifecycle()->records()->firstOrFail();

        $correction = $animal->lifecycle()->correct($birth, new Born('Rex', date_('2020-03-12')));

        expect($animal->fresh()?->name)->toBe('Rex')
            ->and($correction->corrects_id)->toBe($birth->id)
            ->and($correction->isCorrection())->toBeTrue()
            ->and(EventRecord::in('animal_events')->newQuery()->findOrFail($birth->id)->payload['name'])->toBe('Rexx')
            ->and($animal->history()->entries()[0]->isCorrected())->toBeTrue()
            ->and($animal->lifecycle()->records())->toHaveCount(2);
    });

    it('can correct a correction', function (): void {
        $animal = bornAnimal();
        $rename = $animal->lifecycle()->record(new Renamed('Maks', occurredOn: date_('2021')));
        $first = $animal->lifecycle()->correct($rename, new Renamed('Mx', occurredOn: date_('2021')));
        $animal->lifecycle()->correct($first, new Renamed('Max', occurredOn: date_('2021')));

        expect($animal->fresh()?->name)->toBe('Max')
            ->and($animal->history())->toHaveCount(2);
    });

    it('checks the corrected history', function (): void {
        $animal = bornAnimal(on: '2020-03-12');
        $rename = $animal->lifecycle()->record(new Renamed('Max', occurredOn: date_('2021')));

        $animal->lifecycle()->correct($rename, new Renamed('Max', occurredOn: date_('2019')));
    })->throws(LifecycleViolation::class, 'before the start');

    it('re-checks later events when the start date is corrected', function (): void {
        $animal = bornAnimal(on: '2020-03-12');
        $animal->lifecycle()->record(new Renamed('Max', occurredOn: date_('2021')));
        $birth = $animal->lifecycle()->records()->firstOrFail();

        $animal->lifecycle()->correct($birth, new Born('Rex', date_('2022')));
    })->throws(LifecycleViolation::class, 'before the start');

    it('only accepts a replacement of the same type', function (): void {
        $animal = bornAnimal();
        $birth = $animal->lifecycle()->records()->firstOrFail();

        $animal->lifecycle()->correct($birth, new Died);
    })->throws(LifecycleViolation::class, 'can only be corrected');

    it('dispatches EventCorrected', function (): void {
        EventBus::fake([EventCorrected::class]);
        $animal = bornAnimal('Rexx');

        $animal->lifecycle()->correct($animal->lifecycle()->records()->firstOrFail(), new Born('Rex', date_('2020')));

        EventBus::assertDispatched(EventCorrected::class);
    });
});

describe('voiding', function (): void {
    it('removes an event from the history and keeps the rows', function (): void {
        $animal = bornAnimal();
        $death = $animal->lifecycle()->record(new Died(date_('2024')));

        $void = $animal->lifecycle()->void($death, 'entered for the wrong animal', 'clerk-2');

        expect($animal->fresh()?->alive)->toBeTrue()
            ->and(types($animal))->toBe(['born'])
            ->and($void->isVoid())->toBeTrue()
            ->and($void->payload)->toBe(['reason' => 'entered for the wrong animal'])
            ->and($animal->lifecycle()->records())->toHaveCount(3);
    });

    it('refuses to void the start while other events exist', function (): void {
        $animal = bornAnimal();
        $animal->lifecycle()->record(new Renamed('Max', occurredOn: date_('2021')));

        $animal->lifecycle()->void($animal->lifecycle()->records()->firstOrFail());
    })->throws(LifecycleViolation::class, 'must begin');

    it('refuses to change a voided event', function (): void {
        $animal = bornAnimal();
        $death = $animal->lifecycle()->record(new Died(date_('2024')));
        $animal->lifecycle()->void($death);

        $animal->lifecycle()->correct($death, new Died(date_('2025')));
    })->throws(LifecycleConfigurationException::class, 'has been voided');

    it('refuses records of another subject', function (): void {
        $rex = bornAnimal('Rex');
        $max = bornAnimal('Max');

        $rex->lifecycle()->void($max->lifecycle()->records()->firstOrFail());
    })->throws(LifecycleConfigurationException::class, 'does not belong');

    it('dispatches EventVoided', function (): void {
        EventBus::fake([EventVoided::class]);
        $animal = bornAnimal();

        $animal->lifecycle()->void($animal->lifecycle()->record(new Died(date_('2024'))));

        EventBus::assertDispatched(EventVoided::class);
    });
});

describe('history over time', function (): void {
    it('shows the history as it was known at a past moment', function (): void {
        CarbonImmutable::setTestNow('2025-01-01 10:00:00');
        $animal = bornAnimal('Rexx');

        CarbonImmutable::setTestNow('2025-02-01 10:00:00');
        $animal->lifecycle()->correct($animal->lifecycle()->records()->firstOrFail(), new Born('Rex', date_('2020-03-12')));

        CarbonImmutable::setTestNow('2025-03-01 10:00:00');
        $animal->lifecycle()->record(new Died(date_('2025-02-20')));

        expect(names($animal->history(new DateTimeImmutable('2025-01-15'))))->toBe(['Rexx'])
            ->and($animal->history(new DateTimeImmutable('2025-02-15')))->toHaveCount(1)
            ->and(names($animal->history(new DateTimeImmutable('2025-02-15'))))->toBe(['Rex'])
            ->and($animal->history())->toHaveCount(2);

        CarbonImmutable::setTestNow();
    });

    it('returns an empty history for an unsaved subject', function (): void {
        expect((new Animal)->history()->isEmpty())->toBeTrue()
            ->and((new Animal)->lifecycle()->records())->toHaveCount(0);
    });
});

describe('rebuilding', function (): void {
    it('rebuilds a projection that drifted', function (): void {
        $animal = bornAnimal();
        $animal->lifecycle()->record(new Renamed('Max', occurredOn: date_('2021')));

        Animal::query()->whereKey($animal->id)->update(['name' => 'corrupted']);

        expect(Artisan::call('lifecycle:rebuild', ['model' => Animal::class]))->toBe(0);

        expect($animal->fresh()?->name)->toBe('Max');
    });

    it('fails for an unregistered model', function (): void {
        expect(Artisan::call('lifecycle:rebuild', ['model' => 'App\\Models\\Nothing']))->toBe(1);
    });

    it('exposes the raw rows as a relation', function (): void {
        $animal = bornAnimal();
        $animal->lifecycle()->record(new Renamed('Max', occurredOn: date_('2021')));

        expect($animal->lifecycleRecords()->count())->toBe(2)
            ->and(Animal::query()->has('lifecycleRecords', '>=', 2)->count())->toBe(1);
    });

    it('registers subjects through the facade', function (): void {
        expect(Lifecycle::isRegistered(Animal::class))->toBeTrue()
            ->and(Lifecycle::definitionFor(Animal::class)->getTable())->toBe('animal_events')
            ->and(Lifecycle::definitionFor(Animal::class)->getForeignKey())->toBe('animal_id');
    });
});
