<?php

declare(strict_types=1);

namespace Sirius\LaravelBuilder\Generators;

use Diglactic\Breadcrumbs\Manager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Sirius\LaravelBuilder\Definitions\FieldType;
use Sirius\LaravelBuilder\Definitions\Layout;
use Sirius\LaravelBuilder\Definitions\Operation;
use Sirius\LaravelBuilder\Definitions\ResourceDefinition;
use Sirius\LaravelBuilder\Support\ResourceNamer;

final readonly class ResourceArtifacts
{
    public function __construct(private StubRenderer $stubs = new StubRenderer, private FieldRenderer $fields = new FieldRenderer) {}

    public function plan(ResourceDefinition $resource, string $routeKey, bool $scaffold, bool $browser): ArtifactManifest
    {
        $manifest = new ArtifactManifest(base_path());
        $this->checkDependencies($manifest, $resource, $browser);

        $root = rtrim(str_replace('\\', '/', base_path()), '/') . '/';
        $languagePath = str_replace('\\', '/', lang_path('en/sirius-crud.php'));
        if (!str_starts_with($languagePath, $root)) {
            throw new RuntimeException(__('Configure the Laravel language directory inside the application before generating.'));
        }

        $languageFile = substr($languagePath, strlen($root));
        if ($manifest->read($languageFile) === null) {
            $manifest->add($languageFile, File::get(dirname(__DIR__, 2) . '/lang/en/crud.php'), null);
        }

        $id = $resource->identity;
        $owner = $id->name;
        $parameter = ResourceNamer::parameterName($id->name);
        $subject = '$' . $parameter;

        $path = str_replace('\\', '/', $owner);
        $model = '\\' . $resource->model->className;
        $pages = ['index' => ''];

        if (!preg_match('/^\w+$/D', $routeKey)) {
            throw new RuntimeException('Unsupported route key.');
        }

        if ($resource->layout === Layout::Pages) {
            if ($resource->operations->includes(Operation::Create)) {
                $pages['create'] = '/create';
            }

            $pages['show'] = '/{' . $parameter . ':' . $routeKey . '}';
            if ($resource->operations->includes(Operation::Update)) {
                $pages['edit'] = $pages['show'] . '/edit';
            }
        }

        if (app()->routesAreCached()) {
            $manifest->blockers[] = 'Clear the route cache and run the wizard again so conflicts are checked against the current route files.';
        }

        $routes = $crumbs = [];
        $literal = var_export($owner, true);
        $routePath = str_replace('\\', '/', config('sirius-builder.paths.routes'));
        $source = $manifest->read($routePath) ?? throw new RuntimeException('Missing route file: ' . $routePath);
        $web = new ManagedBlock($source, $owner);
        $crumbPath = $resource->breadcrumbTarget;
        $crumbSource = null;

        if ($crumbPath !== null) {
            $crumbSource = $manifest->read($crumbPath) ?? throw new RuntimeException('Missing breadcrumb file.');
            $crumbBlock = new ManagedBlock($crumbSource, $owner);
        }

        $create = $resource->operations->includes(Operation::Create);
        $update = $resource->operations->includes(Operation::Update);
        if ($create || $update) {
            $this->file($manifest, 'app/Validation/' . $path . 'Validation.php', (new ValidationRenderer)->render($resource, $this->stubs));
        }

        $read = new ReadRenderer($resource);
        $forms = new FormRenderer($resource, $this->fields);

        $sharedFiles = [
            'Traits/DefaultShowAction'   => 'default-show-action',
            'Traits/DisplaysFields'      => 'displays-fields',
            'Traits/DefaultTableColumns' => 'default-table-columns',
            'Traits/DefaultTableFilters' => 'default-table-filters',
            'Enums/YesNo'                => 'yes-no',
            'Enums/Operation'            => 'operation',
        ];

        if ($create || $update) {
            $sharedFiles['Traits/DefaultForm'] = 'default-form';
        }

        foreach ($resource->operations->selected as $operation) {
            $sharedFiles['Traits/Default' . Str::studly($operation->value) . 'Action'] = 'default-' . $operation->value . '-action';
        }

        if ($read->mutations() !== []) {
            $sharedFiles['Traits/HandlesRowActions'] = 'handles-row-actions';
            $sharedFiles['Traits/DefaultBulkActions'] = 'default-bulk-actions';
            $sharedFiles['Traits/ResolvesActionModels'] = 'resolves-action-models';
        }

        foreach ($sharedFiles as $shared => $stub) {
            $file = 'app/' . $shared . '.php';

            if ($manifest->read($file) === null) {
                $manifest->add($file, $this->stubs->render($stub, $stub === 'yes-no' ? ['namespace' => config('sirius-ui.namespace.blade', 'sirius')] : []), null);
            } else {
                $manifest->warnings[] = __('Using the existing :file. Publish the sirius-builder-stubs tag and compare :stub before merging changes.', [
                    'file' => $file,
                    'stub' => $stub . '.stub',
                ]);
            }
        }

        $this->file($manifest, 'app/Livewire/' . $path . '/ResourceTable.php', $read->table($this->stubs));
        if ($read->mutations() !== []) {
            $actions = [];
            foreach ($read->mutations() as $ability => $action) {
                $actions[] = var_export($ability, true) . ' => ' . $action . '::class';
            }

            $this->file($manifest, 'app/Actions/' . $path . '/BulkAction.php', $this->stubs->render('action', [
                'namespace'   => $id->actionNamespace,
                'class'       => 'BulkAction',
                'parameters'  => 'string $operation, array $ids',
                'return_type' => 'void',
                'body'        => $this->stubs->render('bulk-write', [
                    'actions' => '[' . implode(', ', $actions) . ']',
                ]),
            ]));

            $this->file($manifest, $id->viewPath . '/bulk-actions.blade.php', $this->stubs->render('bulk-actions', ['namespace' => config('sirius-ui.namespace.blade', 'sirius')]));
        }
        $this->file($manifest, $id->viewPath . '/row-actions.blade.php', $read->rowActions());

        foreach ($pages as $page => $suffix) {
            $class = ucfirst($page) . 'Page';
            $fqcn = $id->livewireNamespace . '\\' . $class;
            $name = $id->routes->namePrefix . $page;
            $url = $id->routes->urlPrefix . $suffix;
            $record = in_array($page, ['show', 'edit'], true);
            $mount = $record ? $model . ' ' . $subject : '';
            $ability = ['index' => 'viewAny', 'create' => 'create', 'show' => 'view', 'edit' => 'update'][$page];
            $guard = $resource->policy->enforce ? '\\Illuminate\\Support\\Facades\\Gate::authorize(' . var_export($ability, true) . ', ' . ($record ? $subject : $model . '::class') . ');' : '';

            $dialog = $page === 'index' && $resource->layout === Layout::Dialogs;
            $canCreate = $page === 'create' || ($dialog && $create);
            $canUpdate = $page === 'edit' || ($dialog && $update);
            $show = $dialog || $page === 'show';
            $traits = [];
            $settings = [];
            $properties = [];
            $mountLines = $guard === '' ? [] : [$guard];

            if ($show || $canUpdate) {
                $traits[] = 'use \App\Traits\DisplaysFields;';
            }

            if ($show || $canCreate || $canUpdate) {
                $settings['modelClass(): string'] = $model . '::class';
                $settings['enforcesPolicy(): bool'] = var_export($resource->policy->enforce, true);
            }

            if ($show) {
                $traits[] = $dialog ? 'use \App\Traits\DefaultShowAction;'
                    : "use \\App\\Traits\\DefaultShowAction {\n        showDetail as private;\n        closeDetail as private;\n    }";
                $settings['fields(): array'] = 'ResourceTable::FIELDS';

                if ($resource->model->softDeletes) {
                    $settings['usesSoftDeletes(): bool'] = 'true';
                }

                if (!$dialog) {
                    $mountLines[] = "\$this->detailKey = {$subject}->getKey();";
                }
            }

            $members = '';
            if ($canCreate || $canUpdate) {
                $traits[] = $dialog ? 'use \App\Traits\DefaultForm;' : 'use \App\Traits\DefaultForm { \App\Traits\DefaultForm::closeForm as private; }';
                $resourceName = Str::slug(str_replace('\\', '-', $id->name));
                $settings['resourceName(): string'] = var_export($resourceName, true);

                if ($dialog) {
                    $settings['usesDialogs(): bool'] = 'true';
                    $properties[] = "#[\\Livewire\\Attributes\\Locked]\n    public ?string \$formMode = null;";
                    $properties[] = "#[\\Livewire\\Attributes\\Locked]\n    public int \$formCycle = 0;";
                } elseif ($id->routes->namePrefix !== $resourceName . '.') {
                    $settings['indexRoute(): string'] = var_export($id->routes->namePrefix . 'index', true);
                }

                if ($canCreate) {
                    $traits[] = $dialog ? 'use \App\Traits\DefaultCreateAction;' : 'use \App\Traits\DefaultCreateAction { openCreate as private; }';
                    $settings['createActionClass(): string'] = '\\' . $id->actionNamespace . '\CreateAction::class';
                    $defaults = $forms->createDefaults();
                    if ($defaults !== '[]') {
                        $settings['createDefaults(): array'] = $defaults;
                    }

                    if (!$dialog) {
                        $mountLines[] = '$this->form = $this->createDefaults();';
                    }
                }

                if ($canUpdate) {
                    $traits[] = $dialog ? 'use \App\Traits\DefaultUpdateAction;' : 'use \App\Traits\DefaultUpdateAction { openUpdate as private; }';
                    $settings['updateActionClass(): string'] = '\\' . $id->actionNamespace . '\UpdateAction::class';
                    if (!$dialog) {
                        $mountLines[] = "\$this->resourceKey = {$subject}->getKey();";
                        $mountLines[] = "\$this->fillForm({$subject});";
                    }
                }

                $validation = '\\' . ValidationRenderer::className($resource);

                $rules = $dialog ? ['if ($this->formMode === null) {', '    return [];', '}', ''] : [];

                if ($canUpdate) {
                    $rules[] = 'if ($this->resourceKey !== null) {';
                    $rules[] = '    ' . $subject . ' = ' . $model . '::query()->findOrFail($this->resourceKey);';

                    if ($resource->policy->enforce) {
                        $rules[] = "    \\Illuminate\\Support\\Facades\\Gate::authorize('update', {$subject});";
                    }

                    $rules[] = '    return ' . $validation . "::updateRules({$subject}, \$this->form, 'form.');";
                    $rules[] = '}';
                    $rules[] = '';
                }

                if ($resource->policy->enforce && $canCreate) {
                    $rules[] = "\\Illuminate\\Support\\Facades\\Gate::authorize('create', {$model}::class);";
                }

                $rules[] = $canCreate
                    ? 'return ' . $validation . '::createRules(new ' . $model . ", \$this->form, 'form.');"
                    : 'return [];';

                $members .= "\n\n    protected function rules(): array\n    {\n        " . implode("\n        ", $rules) . "\n    }";
                foreach (['messages' => 'messages', 'validationAttributes' => 'attributes'] as $method => $sourceMethod) {
                    $members .= "\n\n    protected function " . $method . "(): array\n    {\n        return " . $validation . '::' . $sourceMethod . "('form.');\n    }";
                }

                $confirmations = [];
                foreach ($resource->fieldPlans as $plan) {
                    if ($plan->confirmation !== null) {
                        $confirmations[] = var_export($plan->confirmation->column, true) . ' => ' . var_export($plan->field->column, true);
                    }
                }

                if ($confirmations !== []) {
                    $settings['confirmations(): array'] = '[' . implode(', ', $confirmations) . ']';
                }

                if ($canUpdate) {
                    $members .= "\n\n    " . $forms->prefill($subject);
                }
            }

            $parts = [implode("\n    ", $traits), ...$properties];
            foreach ($settings as $signature => $value) {
                $doc = $signature === 'modelClass(): string' ? "/** @return class-string<\\Illuminate\\Database\\Eloquent\\Model> */\n    " : '';
                $parts[] = $doc . "protected function {$signature}\n    {\n        return {$value};\n    }";
            }

            $parts[] = "public function mount({$mount}): void\n    {\n        " . implode("\n        ", $mountLines) . "\n    }";
            $members = implode("\n\n    ", array_filter($parts)) . $members;

            $this->file(
                $manifest,
                'app/Livewire/' . $path . '/' . $class . '.php',
                $this->stubs->render('livewire', ['namespace' => $id->livewireNamespace, 'class' => $class, 'members' => $members, 'view' => var_export($id->viewName . '.' . $page, true)])
            );

            $heading = $read->message('pages.' . $page);
            $content = "        <x-slot:header>\n            <h2 class=\"font-bold\">{{ ucwords($heading) }}</h2>\n        </x-slot:header>";
            $sections = in_array($page, ['index', 'show'], true) ? $read->sections($page === 'index') : [];
            if ($page !== 'show' && ($create || $update)) {
                $sections = array_merge_recursive($sections, $forms->sections($page, $read));
            }

            foreach (['body', 'dialogs', 'alerts', 'toasts'] as $group) {
                if (isset($sections[$group])) {
                    $separator = in_array($group, ['body', 'dialogs'], true) ? "\n\n" : "\n";
                    $content .= "\n\n" . BladeIndentation::apply(implode($separator, $sections[$group]), '        ');
                }
            }

            $card = 'x-' . config('sirius-ui.namespace.blade', 'sirius') . '::card';
            $content = '<' . $card . ' id="' . Str::slug(str_replace('\\', '-', $owner)) . '-' . $page . '">' . "\n" . $content . "\n    </" . $card . '>';
            if ($page === 'index' && $create) {
                $content = $forms->createTrigger($read) . "\n\n    " . $content;
            }

            $view = $this->stubs->render('view', ['content' => $dialog ? DialogRenderer::indexContent($content) : $content]);
            $this->file($manifest, $id->viewPath . '/' . $page . '.blade.php', $view);

            $routes[] = '    \Illuminate\Support\Facades\Route::get(' . var_export($url, true) . ', \\' . $fqcn . '::class)->name(' . var_export($name, true) . ')' . ($page === 'show' && $resource->model->softDeletes ? '->withTrashed()' : '') . ';';
            $manifest->routes[] = 'GET ' . $url . ' ' . $name;
            $pattern = preg_replace('/\{[^}]+\}/', '{}', $url);
            $sample = str_replace('{}', '42', $pattern);

            foreach (Route::getRoutes()->getRoutes() as $existing) {
                if (($existing->getAction()['sirius_builder'] ?? null) === $owner && str_contains($web->previous, '\\' . explode('@', $existing->getActionName())[0] . '::class')) {
                    continue;
                }

                $existingPath = '/' . ltrim($existing->uri(), '/');
                $matchesExisting = preg_match($existing->toSymfonyRoute()->compile()->getRegex(), $sample);
                $samePattern = preg_replace('/\{[^}]+\}/', '{}', $existingPath) === $pattern;
                $shadowsStatic = !str_contains($existingPath, '{') && preg_match('~^' . str_replace('\{\}', '[^/]+', preg_quote($pattern, '~')) . '$~D', $existingPath);

                if ($existing->getName() === $name || (in_array('GET', $existing->methods(), true) && ($matchesExisting || $samePattern || $shadowsStatic))) {
                    $manifest->blockers[] = 'Route conflict: ' . $existing->uri() . ' ' . $existing->getName();
                }
            }

            if (isset($crumbBlock)) {
                $quoted = var_export($name, true);
                $manager = app(Manager::class);

                if ($manager->exists($name) && !str_contains($crumbBlock->previous, '::for(' . $quoted . ',')) {
                    $manifest->blockers[] = 'Breadcrumb conflict: ' . $name;
                }

                $parent = $id->routes->namePrefix . 'index';
                $body = $page === 'index' ? '' : '$trail->parent(' . var_export($parent, true) . ");\n    ";
                $body .= '$trail->push(' . $read->message('pages.' . $page) . ', route(' . $quoted . ($record ? ", ['" . $parameter . "' => " . $subject . ']' : '') . '));';
                $crumbs[] = $this->stubs->render('breadcrumb', ['name' => $quoted, 'parameters' => $record ? ', ' . $model . ' ' . $subject : '', 'body' => $body]);
                $manifest->routes[] = 'Trail ' . $name . ' parent: ' . ($page === 'index' ? 'root' : $parent);
            }
        }

        foreach ($resource->operations->selected as $op) {
            $class = Str::studly($op->value) . 'Action';
            $this->file(
                $manifest,
                'app/Actions/' . $path . '/' . $class . '.php',
                (new ActionRenderer($this->stubs))->render($resource, $op, $class)
            );
        }

        if ($scaffold) {
            $policy = str_replace('\\', '/', $resource->model->relativeName) . 'Policy';
            $ns = 'App\\Policies' . (dirname($policy) === '.' ? '' : '\\' . str_replace('/', '\\', dirname($policy)));
            $policyPath = 'app/Policies/' . $policy . '.php';

            if ($manifest->read($policyPath) !== null) {
                $manifest->blockers[] = 'Existing policy must be configured manually: ' . $policyPath;
            } else {
                $abilities = ['viewAny', 'view'];
                foreach ($resource->operations->selected as $operation) {
                    $abilities[] = $operation === Operation::PermanentDelete ? 'forceDelete' : $operation->value;
                }

                $methods = [];
                foreach ($abilities as $ability) {
                    $parameters = '\Illuminate\Contracts\Auth\Authenticatable $actor' . (in_array($ability, ['viewAny', 'create'], true) ? '' : ', ' . $model . ' ' . $subject);
                    $methods[] = '    public function ' . $ability . '(' . $parameters . "): bool\n    {\n        return false;\n    }";
                }

                $this->file(
                    $manifest,
                    $policyPath,
                    $this->stubs->render('policy', [
                        'namespace' => $ns,
                        'class'     => basename($policy),
                        'methods'   => implode("\n\n", $methods),
                    ])
                );
            }
        }

        $tests = new PestRenderer($resource, $this->stubs, $scaffold);
        $testPaths = [$id->testPath];
        if ($browser) {
            $testPaths[] = 'tests/Browser/' . Str::after($id->testPath, 'tests/Feature/');
        }

        foreach ($testPaths as $testPath) {
            $feature = $testPath === $id->testPath;
            $namespace = 'Tests\\' . str_replace('/', '\\', Str::after(dirname($testPath), 'tests/'));
            $this->file($manifest, $testPath, $tests->render($namespace, !$feature));
        }

        $group = '\Illuminate\Support\Facades\Route::group([' . "'sirius_builder' => " . $literal . ", 'middleware' => " . var_export($id->routes->middleware, true) . "], static function (): void {\n" . implode("\n", $routes) . "\n});";
        $manifest->add($routePath, $web->replace($group), $source, true);

        if (isset($crumbBlock)) {
            $manifest->add($crumbPath, $crumbBlock->replace(implode("\n", $crumbs)), $crumbSource, true);
        }

        return $manifest;
    }

    private function checkDependencies(ArtifactManifest $manifest, ResourceDefinition $resource, bool $browser): void
    {
        $required = ['sirius/ui'];

        foreach ($resource->fieldPlans as $plan) {
            if ($plan->field->type === FieldType::Richtext) {
                $required[] = 'ezyang/htmlpurifier';
                break;
            }
        }

        if ($resource->breadcrumbTarget !== null) {
            $required[] = 'diglactic/laravel-breadcrumbs';
        }

        $composerPath = base_path('composer.json');
        $composer = is_file($composerPath) ? json_decode((string) file_get_contents($composerPath), true, flags: JSON_THROW_ON_ERROR) : [];
        $installed = array_keys(($composer['require-dev'] ?? []) + ($composer['require'] ?? []));
        $production = array_keys($composer['require'] ?? []);
        $lockPath = base_path('composer.lock');

        if (is_file($lockPath)) {
            $lock = json_decode((string) file_get_contents($lockPath), true, flags: JSON_THROW_ON_ERROR);
            $installed = array_column([...($lock['packages'] ?? []), ...($lock['packages-dev'] ?? [])], 'name');
            $production = array_column($lock['packages'], 'name');
        }

        if (!in_array('pestphp/pest', $installed, true) || !is_file(base_path('tests/Pest.php'))) {
            $manifest->warnings[] = __('Set up Pest and bind the Laravel test case in tests/Pest.php before running generated tests.');
        }
        if ($browser) {
            if (!in_array('pestphp/pest-plugin-browser', $installed, true)) {
                $manifest->warnings[] = __('Browser tests require pestphp/pest-plugin-browser. Install a compatible version manually.');
            }
            $manifest->warnings[] = __('Configure tests/Browser with the Laravel test case, Playwright, Chromium and built assets before running browser tests.');
        }
        foreach ($resource->fieldPlans as $plan) {
            if ($plan->field->endpoint !== null || in_array('exists', array_column($plan->validation->constraints, 'kind'), true)) {
                $manifest->warnings[] = __('Customize the test fixture for :column with an authorized related model or endpoint option.', ['column' => $plan->field->column]);
            }
        }
        $manifest->warnings[] = __('Review crudInput and crudFixture in generated tests for domain rules, omitted required columns and tenant access.');

        foreach (array_diff($required, $production) as $package) {
            $manifest->blockers[] = __('Install the production dependency before generating: composer require :package', ['package' => $package]);
        }
    }

    private function file(ArtifactManifest $manifest, string $path, string $content): void
    {
        $manifest->add($path, $content, $manifest->read($path));
    }
}
