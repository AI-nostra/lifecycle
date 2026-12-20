<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Exceptions;

use LogicException;

final class LifecycleConfigurationException extends LogicException
{
    public static function subjectNotRegistered(string $model): self
    {
        return new self(sprintf('No lifecycle is registered for %s. Register it with Lifecycle::subject(%s::class).', $model, $model));
    }

    public static function unknownEventType(string $model, string $type): self
    {
        return new self(sprintf('The event type "%s" is not registered for %s.', $type, $model));
    }

    public static function eventNotRegistered(string $model, string $class): self
    {
        return new self(sprintf('%s is not a registered event of %s.', $class, $model));
    }

    public static function duplicateType(string $type, string $first, string $second): self
    {
        return new self(sprintf('Event type "%s" is used by both %s and %s.', $type, $first, $second));
    }

    public static function recordNotFound(mixed $id): self
    {
        return new self(sprintf('Event record %s does not belong to this subject.', is_scalar($id) ? (string) $id : get_debug_type($id)));
    }

    public static function voidedRecord(mixed $id): self
    {
        return new self(sprintf('Event record %s has been voided and cannot be changed.', is_scalar($id) ? (string) $id : get_debug_type($id)));
    }
}
