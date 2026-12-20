<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Contracts;

/**
 * Marks an event that ends a subject's life (Death, Liquidation, Scrapped). After it, only
 * corrections and ReversesEnd events are accepted until the end is reversed.
 */
interface EndsLifecycle {}
