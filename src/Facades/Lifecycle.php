<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Facades;

use AiNostra\Lifecycle\LifecycleRegistry;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \AiNostra\Lifecycle\SubjectDefinition subject(class-string<\Illuminate\Database\Eloquent\Model> $model)
 * @method static \AiNostra\Lifecycle\SubjectLifecycle for(\Illuminate\Database\Eloquent\Model $subject)
 * @method static \AiNostra\Lifecycle\SubjectDefinition definitionFor(\Illuminate\Database\Eloquent\Model|class-string<\Illuminate\Database\Eloquent\Model> $model)
 * @method static bool isRegistered(\Illuminate\Database\Eloquent\Model|class-string<\Illuminate\Database\Eloquent\Model> $model)
 * @method static array<class-string<\Illuminate\Database\Eloquent\Model>, \AiNostra\Lifecycle\SubjectDefinition> definitions()
 *
 * @see LifecycleRegistry
 */
final class Lifecycle extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LifecycleRegistry::class;
    }
}
