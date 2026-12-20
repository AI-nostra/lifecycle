<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Concerns;

use AiNostra\Lifecycle\History;
use AiNostra\Lifecycle\LifecycleRegistry;
use AiNostra\Lifecycle\Models\EventRecord;
use AiNostra\Lifecycle\SubjectLifecycle;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * For models registered with Lifecycle::subject(). Adds lifecycle(), history() and the
 * raw lifecycleRecords() relation.
 *
 * @phpstan-require-extends Model
 */
trait HasLifecycle
{
    public function lifecycle(): SubjectLifecycle
    {
        return app(LifecycleRegistry::class)->for($this);
    }

    public function history(?DateTimeInterface $asKnownOn = null): History
    {
        return $this->lifecycle()->history($asKnownOn);
    }

    /**
     * Every stored row of this subject, corrections and voids included.
     *
     * @return HasMany<EventRecord, $this>
     */
    public function lifecycleRecords(): HasMany
    {
        $definition = app(LifecycleRegistry::class)->definitionFor($this);
        $related = EventRecord::in($definition->getTable());

        $relation = $this->newHasMany(
            $related->newQuery(),
            $this,
            $related->qualifyColumn($definition->getForeignKey()),
            $this->getKeyName(),
        );

        if ($definition->getTypeColumn() !== null) {
            $relation->where($related->qualifyColumn($definition->getTypeColumn()), $this->getMorphClass());
        }

        return $relation;
    }
}
