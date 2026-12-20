<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle;

use AiNostra\Lifecycle\Exceptions\LifecycleConfigurationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;

/**
 * Which models have a lifecycle and how. Bound as a singleton and behind the Lifecycle facade.
 */
final class LifecycleRegistry
{
    /** @var array<class-string<Model>, SubjectDefinition> */
    private array $definitions = [];

    public function __construct(
        private readonly Container $container,
        private readonly GenericRules $rules,
    ) {}

    /**
     * Registers a subject type, or returns its definition to extend it.
     *
     * @param  class-string<Model>  $model
     */
    public function subject(string $model): SubjectDefinition
    {
        return $this->definitions[$model] ??= new SubjectDefinition($model);
    }

    /**
     * @param  Model|class-string<Model>  $model
     */
    public function isRegistered(Model|string $model): bool
    {
        return isset($this->definitions[is_string($model) ? $model : $model::class]);
    }

    /**
     * @param  Model|class-string<Model>  $model
     */
    public function definitionFor(Model|string $model): SubjectDefinition
    {
        $class = is_string($model) ? $model : $model::class;

        return $this->definitions[$class] ?? throw LifecycleConfigurationException::subjectNotRegistered($class);
    }

    public function for(Model $subject): SubjectLifecycle
    {
        return new SubjectLifecycle($subject, $this->definitionFor($subject), $this->rules, $this->container);
    }

    /**
     * @return array<class-string<Model>, SubjectDefinition>
     */
    public function definitions(): array
    {
        return $this->definitions;
    }
}
