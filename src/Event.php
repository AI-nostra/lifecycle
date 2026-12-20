<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle;

use AiNostra\Lifecycle\Contracts\LifecycleEvent;
use AiNostra\PartialDate\PartialDate;
use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use JsonSerializable;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Base class for domain events. Declare the payload as public readonly constructor
 * properties and pass the date on:
 *
 *     final class NameChanged extends Event
 *     {
 *         public static function type(): string { return 'name_changed'; }
 *
 *         public function __construct(
 *             public readonly string $name,
 *             public readonly NameChangeReason $reason,
 *             ?PartialDate $occurredOn = null,
 *         ) {
 *             parent::__construct($occurredOn);
 *         }
 *     }
 *
 * payload() and fromStored() then work without code for scalars, arrays, backed enums,
 * partial dates, dates and JsonSerializable values that have a static fromArray()/from().
 * Override both for anything else.
 */
abstract class Event implements LifecycleEvent
{
    public function __construct(
        public readonly ?PartialDate $occurredOn = null,
    ) {}

    public function occurredOn(): ?PartialDate
    {
        return $this->occurredOn;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $payload = [];

        foreach (get_object_vars($this) as $name => $value) {
            if ($name !== 'occurredOn') {
                $payload[$name] = self::serialize($value);
            }
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromStored(array $payload, ?PartialDate $occurredOn): static
    {
        $arguments = [];
        $class = new ReflectionClass(static::class);
        $constructor = $class->getConstructor();

        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();

            if ($name === 'occurredOn') {
                $arguments[$name] = $occurredOn;

                continue;
            }

            if (! array_key_exists($name, $payload)) {
                continue; // let the default value apply
            }

            $type = $parameter->getType();
            $arguments[$name] = $type instanceof ReflectionNamedType && ! $type->isBuiltin()
                ? self::hydrate($type->getName(), $payload[$name])
                : $payload[$name];
        }

        return $class->newInstanceArgs($arguments);
    }

    private static function serialize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof PartialDate => $value->toString(),
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            $value instanceof JsonSerializable => $value->jsonSerialize(),
            is_array($value) => array_map(self::serialize(...), $value),
            default => $value,
        };
    }

    private static function hydrate(string $class, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return match (true) {
            is_subclass_of($class, BackedEnum::class) && (is_int($value) || is_string($value)) => $class::from($value),
            $class === PartialDate::class && is_string($value) => PartialDate::parse($value),
            is_a($class, DateTimeInterface::class, true) && is_string($value) => is_a($class, DateTimeImmutable::class, true) || $class === DateTimeInterface::class
                ? new DateTimeImmutable($value)
                : new $class($value),
            is_array($value) && method_exists($class, 'fromArray') => $class::fromArray($value),
            method_exists($class, 'from') => $class::from($value),
            default => $value,
        };
    }
}
