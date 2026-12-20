<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Tests;

use AiNostra\Lifecycle\Facades\Lifecycle;
use AiNostra\Lifecycle\LifecycleServiceProvider;
use AiNostra\Lifecycle\LifecycleTable;
use AiNostra\Lifecycle\Tests\Fixtures\Animal;
use AiNostra\Lifecycle\Tests\Fixtures\AnimalProjector;
use AiNostra\Lifecycle\Tests\Fixtures\Born;
use AiNostra\Lifecycle\Tests\Fixtures\Died;
use AiNostra\Lifecycle\Tests\Fixtures\FoundAlive;
use AiNostra\Lifecycle\Tests\Fixtures\Renamed;
use AiNostra\Lifecycle\Tests\Fixtures\Vaccinated;
use AiNostra\PartialDate\PartialDateServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [PartialDateServiceProvider::class, LifecycleServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('animals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->nullable();
            $table->string('born_on', 16)->nullable();
            $table->string('died_on', 16)->nullable();
            $table->boolean('alive')->default(true);
            $table->timestamps();
        });

        LifecycleTable::create('animal_events', 'animal_id', references: 'animals');

        Lifecycle::subject(Animal::class)
            ->events([Born::class, Renamed::class, Died::class, FoundAlive::class, Vaccinated::class])
            ->projector(AnimalProjector::class);
    }
}
