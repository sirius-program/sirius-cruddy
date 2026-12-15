<?php

declare(strict_types=1);

namespace Sirius\LaravelBuilder\Commands;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Sirius\LaravelBuilder\Definitions\FieldDefinition;
use Sirius\LaravelBuilder\Definitions\TableDefinition;
use Sirius\LaravelBuilder\Discovery\BreadcrumbTargets;
use Sirius\LaravelBuilder\Discovery\ModelDiscovery;
use Sirius\LaravelBuilder\Inference\FieldInference;
use Sirius\LaravelBuilder\Inference\FieldPlanner;
use Sirius\LaravelBuilder\Schema\SchemaInspectionException;
use Sirius\LaravelBuilder\Support\ResourceNamer;
use Sirius\LaravelBuilder\Support\SelectedModel;
use Symfony\Component\Console\Output\OutputInterface;

final class InspectModelCommand extends Command
{
    protected $signature = 'sirius-builder:inspect
        {--model= : Relative or fully qualified model class}
        {--json : Print machine-readable metadata}';

    protected $description = 'Inspect a CRUD model, schema fingerprint and field choices without generating files';

    public function handle(ModelDiscovery $discovery, BreadcrumbTargets $breadcrumbs): int
    {
        try {
            $name = trim((string) $this->option('model'));

            if ($name === '') {
                throw new InvalidArgumentException('Provide a model name with --model.');
            }

            $models = $discovery->discover(base_path(config('sirius-builder.paths.models')));

            $definition = array_column($models, null, 'relativeName')[$name]
                ?? array_column($models, null, 'className')[ltrim($name, '\\')]
                ?? throw new InvalidArgumentException('Unknown model. Choose a discovered Eloquent model.');

            $model = new SelectedModel($definition);
            $table = $model->inspect($model->table());
            $identity = (new ResourceNamer(config('sirius-builder.tests.namespace', 'Crud')))->identify($definition, $table->table);
            $policy = $model->policy();
            $targets = $breadcrumbs->available();

            $metadata = [
                'model'             => $definition->className,
                'table'             => $table->table,
                'schema'            => SavedConfiguration::fingerprint($definition, $model, $table),
                'key'               => $table->key,
                'routeKey'          => $model->routeKey(),
                'softDeletes'       => $definition->softDeletes,
                'defaults'          => CrudWizard::defaults($definition, $identity, $policy),
                'breadcrumbTargets' => is_array($targets) ? $targets : [],
                'columns'           => $this->columns($table, $model),
                'foreignKeys'       => $table->foreignKeys,
                'warnings'          => $table->warnings,
            ];

            if ($this->option('json')) {
                $this->jsonOutput($metadata);
            } else {
                $this->line($metadata['model'] . ' / ' . $table->table);
                $this->line('Schema: ' . $metadata['schema']);
                $this->table(['Column', 'Type', 'Suggested field'], array_map(
                    static fn (array $column): array => [$column['name'], $column['type'], $column['suggestedField'] ?? '-'],
                    $metadata['columns']
                ));
            }

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $message = $exception instanceof InvalidArgumentException || $exception instanceof SchemaInspectionException
                ? $exception->getMessage() : 'Inspection failed. Check the model, database connection and Builder configuration.';

            if ($this->option('json')) {
                $this->jsonOutput(['error' => $message]);
            } else {
                $this->error($message);
            }

            return self::FAILURE;
        }
    }

    /** @param array<string, mixed> $data */
    private function jsonOutput(array $data): void
    {
        $this->output->writeln(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);
    }

    /** @return list<array<string, mixed>> */
    private function columns(TableDefinition $table, SelectedModel $model): array
    {
        $columns = [];
        $inference = new FieldInference;
        $planner = new FieldPlanner($inference);

        foreach ($table->columns as $column) {
            $suggestion = $inference->suggest($column);
            $choices = [];

            foreach ($suggestion->types as $type) {
                $control = FieldDefinition::controlChoices($type, null)[0] ?? null;

                try {
                    $plan = $planner->plan($table, $column, $type, cast: $model->cast($column->name), control: $control);
                } catch (InvalidArgumentException) {
                    continue;
                }

                $choices[$type->value] = [
                    'control'      => $control,
                    'confirmation' => $plan->confirmation?->label,
                    'shared'       => implode('|', $plan->validation->shared),
                    'create'       => implode('|', $plan->validation->create),
                    'update'       => implode('|', $plan->validation->update),
                ];
            }

            $columns[] = [
                'name'     => $column->name, 'type' => $column->type,
                'nullable' => $column->nullable, 'fillable' => $model->isFillable($column->name),
                'writable' => $suggestion->writable, 'included' => $suggestion->included && $choices !== [],
                'label'    => $suggestion->label, 'suggestedField' => array_key_first($choices),
                'choices'  => $choices,
            ];
        }

        return $columns;
    }
}
