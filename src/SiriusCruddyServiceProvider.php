<?php

declare(strict_types=1);

namespace Sirius\Cruddy;

use Illuminate\Support\ServiceProvider;
use Sirius\Cruddy\Commands\InspectModelCommand;
use Sirius\Cruddy\Commands\InstallSkillCommand;
use Sirius\Cruddy\Commands\MakeCrudCommand;
use Sirius\Cruddy\Generators\StubRenderer;

final class SiriusCruddyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/sirius-cruddy.php', 'sirius-cruddy');
    }

    public function boot(): void
    {

        if ($this->app->runningInConsole()) {
            $paths = (new StubRenderer)->publishPaths();

            $this->publishes($paths, 'sirius-cruddy-stubs');
            $this->publishes(array_filter($paths, static fn (string $path): bool => basename($path) === 'displays-fields.stub'), 'sirius-cruddy-display-stub');
            $this->commands([MakeCrudCommand::class, InspectModelCommand::class, InstallSkillCommand::class]);
            $this->publishes([__DIR__ . '/../config/sirius-cruddy.php' => config_path('sirius-cruddy.php')], 'sirius-cruddy-config');
        }
    }
}
