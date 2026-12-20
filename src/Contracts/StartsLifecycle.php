<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Contracts;

/**
 * Marks the event that begins a subject's life (Birth, Incorporation, Manufactured).
 * It is always the first event, and a subject has exactly one.
 */
interface StartsLifecycle {}
