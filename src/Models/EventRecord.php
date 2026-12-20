<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Models;

use AiNostra\PartialDate\Casts\AsPartialDate;
use AiNostra\PartialDate\PartialDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A row of a lifecycle events table. Rows are never updated or deleted by the engine:
 * a correction is a new row with corrects_id set, a void is a row of type "lifecycle.void".
 *
 * The table differs per domain, so instances are created with EventRecord::in('person_events').
 *
 * @property int $id
 * @property string $type
 * @property PartialDate|null $occurred_on
 * @property CarbonImmutable $recorded_at
 * @property array<string, mixed> $payload
 * @property int|null $corrects_id
 * @property string|null $recorded_by
 */
final class EventRecord extends Model
{
    public const string VOID_TYPE = 'lifecycle.void';

    public $timestamps = false;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public static function in(string $table): static
    {
        return (new self)->setTable($table);
    }

    protected function casts(): array
    {
        return [
            'occurred_on' => AsPartialDate::withBounds(),
            'recorded_at' => 'immutable_datetime',
            'payload' => 'array',
            'corrects_id' => 'integer',
        ];
    }

    public function isCorrection(): bool
    {
        return $this->corrects_id !== null && ! $this->isVoid();
    }

    public function isVoid(): bool
    {
        return $this->type === self::VOID_TYPE;
    }
}
