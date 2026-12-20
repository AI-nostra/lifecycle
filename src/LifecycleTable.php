<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates an events table with the standard schema. In a domain package's migration:
 *
 *     LifecycleTable::create('person_events', 'person_id', references: 'persons');
 *
 * A table shared by several small domains (subject_type + subject_id, no foreign key):
 *
 *     LifecycleTable::create('lifecycle_events', shared: true);
 */
final class LifecycleTable
{
    /**
     * @param  'uuid'|'ulid'|'id'  $keyType  type of the subject's primary key
     */
    public static function create(
        string $table,
        string $foreignKey = 'subject_id',
        ?string $references = null,
        string $keyType = 'uuid',
        bool $shared = false,
    ): void {
        Schema::create($table, static function (Blueprint $blueprint) use ($table, $foreignKey, $references, $keyType, $shared): void {
            $blueprint->id();

            if ($shared) {
                $blueprint->string('subject_type');
            }

            if ($keyType === 'uuid') {
                $blueprint->uuid($foreignKey);
            } elseif ($keyType === 'ulid') {
                $blueprint->ulid($foreignKey);
            } else {
                $blueprint->unsignedBigInteger($foreignKey);
            }

            if ($references !== null && ! $shared) {
                $blueprint->foreign($foreignKey)->references('id')->on($references)->cascadeOnDelete();
            }

            $blueprint->string('type', 64);
            $blueprint->partialDate('occurred_on', nullable: true);
            $blueprint->timestamp('recorded_at', 6);
            $blueprint->json('payload');
            $blueprint->foreignId('corrects_id')->nullable()->constrained($table);
            $blueprint->string('recorded_by')->nullable();

            $blueprint->index($shared ? ['subject_type', $foreignKey] : [$foreignKey]);
            $blueprint->index('type');
        });
    }

    public static function drop(string $table): void
    {
        Schema::dropIfExists($table);
    }
}
