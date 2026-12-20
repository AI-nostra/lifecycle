<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Contracts;

/**
 * Marks an event that undoes an end in real life (found alive, restored to the registry).
 * Unlike a correction, the end did happen and stays in the history.
 */
interface ReversesEnd {}
