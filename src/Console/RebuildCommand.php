<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle\Console;

use AiNostra\Lifecycle\LifecycleRegistry;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

final class RebuildCommand extends Command
{
    protected $signature = 'lifecycle:rebuild
        {model? : Model class to rebuild (default: every registered subject type)}
        {--id=* : Only these subject keys}';

    protected $description = 'Rebuild lifecycle projections from the event history';

    public function handle(LifecycleRegistry $registry): int
    {
        $model = $this->argument('model');
        $classes = is_string($model) ? [$model] : array_keys($registry->definitions());

        foreach ($classes as $class) {
            if (! is_a($class, Model::class, true) || ! $registry->isRegistered($class)) {
                $this->components->error("No lifecycle is registered for [{$class}].");

                return self::FAILURE;
            }

            $query = $class::query();
            /** @var list<string> $ids */
            $ids = (array) $this->option('id');

            if ($ids !== []) {
                $query->whereKey($ids);
            }

            $count = 0;
            $query->eachById(function (Model $subject) use ($registry, &$count): void {
                $registry->for($subject)->rebuild();
                $count++;
            });

            $this->components->info("Rebuilt {$count} [{$class}] projections.");
        }

        return self::SUCCESS;
    }
}
