<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Contracts;

use AiNostra\PartialDate\PartialDate;

/**
 * Something that happened to a subject. Domain packages define the concrete events;
 * most extend AiNostra\Lifecycle\Event instead of implementing this directly.
 */
interface LifecycleEvent
{
    /**
     * Stable code stored in the events table, e.g. "birth". Never change it once data exists.
     */
    public static function type(): string;

    /**
     * When it happened in real life. Null when unknown.
     */
    public function occurredOn(): ?PartialDate;

    /**
     * Everything except the date, as JSON-safe values.
     *
     * @return array<string, mixed>
     */
    public function payload(): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromStored(array $payload, ?PartialDate $occurredOn): static;
}
