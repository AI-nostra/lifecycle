<?php

declare(strict_types=1);

use AiNostra\Lifecycle\Tests\TestCase;

require_once __DIR__.'/Fixtures/Animals.php';

pest()->extend(TestCase::class)->in(__DIR__);
