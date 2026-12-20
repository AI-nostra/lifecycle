<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Exceptions;

use RuntimeException;

/**
 * The history would break a lifecycle rule. $rule is a stable code for the broken rule.
 */
class LifecycleViolation extends RuntimeException
{
    public function __construct(
        public readonly string $rule,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function missingStart(): self
    {
        return new self('missing_start', 'The history must begin with an event that starts the lifecycle (for example a birth).');
    }

    public static function duplicateStart(): self
    {
        return new self('duplicate_start', 'The lifecycle has already started; only one starting event is allowed.');
    }

    public static function beforeStart(string $type, string $date, string $start): self
    {
        return new self('before_start', sprintf('The %s event (%s) is before the start of the lifecycle (%s).', $type, $date, $start));
    }

    public static function alreadyEnded(string $type): self
    {
        return new self('already_ended', sprintf('The lifecycle has ended; a %s event is not allowed until the end is reversed.', $type));
    }

    public static function notEnded(string $type): self
    {
        return new self('not_ended', sprintf('The %s event reverses an end, but the lifecycle has not ended.', $type));
    }

    public static function differentType(string $expected, string $given): self
    {
        return new self('different_type', sprintf('A %s event can only be corrected by another %s event, not %s.', $expected, $expected, $given));
    }

    public static function custom(string $rule, string $message): self
    {
        return new self($rule, $message);
    }
}
