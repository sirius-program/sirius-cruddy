<?php

declare(strict_types=1);

use App\Actions\Product\BulkAction;
use App\Actions\Product\CreateAction;
use App\Actions\Product\DeleteAction;
use App\Actions\Product\RestoreAction;
use App\Actions\Product\UpdateAction;
use App\Models\Product;
use App\Traits\DisplaysFields;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Sirius\Cruddy\Commands\MakeCrudCommand;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'app.key'                              => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
    'database.default'                     => 'sqlite',
    'database.connections.sqlite.database' => __DIR__ . '/database.sqlite',
    'session.driver'                       => 'array',
    'cache.default'                        => 'array',
    'livewire.component_layout'            => 'layout',
]);

if ($argv[1] === 'publish') {
    $kernel = $app->make(Kernel::class);
    foreach (['sirius-cruddy-config', 'sirius-cruddy-stubs'] as $tag) {
        if ($kernel->call('vendor:publish', ['--tag' => $tag]) !== 0) {
            throw new RuntimeException($kernel->output());
        }
    }
    $config = require config_path('sirius-cruddy.php');
    $config['tests']['namespace'] = 'ReleaseCrud';
    file_put_contents(config_path('sirius-cruddy.php'), '<?php return ' . var_export($config, true) . ';');
    file_put_contents(base_path('stubs/sirius-cruddy/displays-fields.stub'), "\n// Release stub override\n", FILE_APPEND);
    if ($kernel->call('sirius:skills:install', ['--agent' => ['codex'], '--no-interaction' => true]) !== 0
        || !is_file(base_path('.agents/skills/sirius-ui-development/SKILL.md'))) {
        throw new RuntimeException('Sirius UI skill installation failed.');
    }
    $skill = base_path('.agents/skills/sirius-ui-development/SKILL.md');
    file_put_contents($skill, "\nCustom installation note\n", FILE_APPEND);
    if ($kernel->call('sirius:skills:install', ['--agent' => ['codex'], '--no-interaction' => true]) === 0
        || !str_contains(file_get_contents($skill), 'Custom installation note')) {
        throw new RuntimeException('Customized skill was not preserved.');
    }

    $install = ['--agent' => ['codex', 'claude-code'], '--no-interaction' => true];
    if ($kernel->call('sirius-cruddy:skills:install', $install) !== 0) {
        throw new RuntimeException($kernel->output());
    }

    foreach (['.agents', '.claude'] as $agent) {
        $path = base_path($agent . '/skills/sirius-cruddy-development');
        if (!is_file($path . '/SKILL.md') || !is_file($path . '/references/configuration.md')) {
            throw new RuntimeException('Missing Cruddy skill in the release archive.');
        }
    }

    echo "Publication passed.\n";
    exit;
}

if ($argv[1] === 'generate') {
    $app->instance('env', 'testing');
    Schema::create('products', static function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->text('description');
        $table->timestamps();
        $table->softDeletes();
    });

    $wizard = new CommandTester(app(Kernel::class)->all()['make:crud']);
    $wizard->setInputs(['Product', 'Product', 'CatalogItem', '', 'no', 'yes', '', 'text', '', '', '', 'no', 'no', 'no', 'no', 'pages', '', '', '', 'no', 'no', 'no', 'Generate']);
    if ($wizard->execute([]) !== 0 || !is_file(__DIR__ . '/app/Traits/DisplaysFields.php')) {
        throw new RuntimeException($wizard->getDisplay());
    }

    if (in_array('--release', $argv, true)) {
        $kernel = app(Kernel::class);
        if ($kernel->call('sirius-cruddy:inspect', ['--model' => Product::class, '--json' => true]) !== 0) {
            throw new RuntimeException($kernel->output());
        }

        $info = json_decode($kernel->output(), true, flags: JSON_THROW_ON_ERROR);
        $columns = array_column($info['columns'], null, 'name');

        $fields = [];
        foreach (['name' => 'text', 'description' => 'richtext'] as $name => $type) {
            $fields[] = ['column' => $name, 'label' => $columns[$name]['label'], 'type' => $type,
                'enum'            => null, 'endpoint' => null, ...$columns[$name]['choices'][$type]];
        }

        $config = [
            ...$info['defaults'],
            'version'    => 1,
            'model'      => $info['model'],
            'table'      => $info['table'],
            'schema'     => $info['schema'],
            'fields'     => $fields,
            'breadcrumb' => null,
            'policy'     => [
                'enforce'  => false,
                'class'    => null,
                'scaffold' => false],
        ];

        $config['routes']['auth'] = false;
        $path = 'crud/.temporary/product-' . bin2hex(random_bytes(8)) . '.json';
        mkdir(dirname(base_path($path)), 0755, true);
        file_put_contents(base_path($path), json_encode($config, JSON_THROW_ON_ERROR));

        foreach ([true, false] as $preview) {
            if ($kernel->call('make:crud', ['--import' => $path, '--dry-run' => $preview, '--no-interaction' => true]) !== 0
                || is_file(app_path('Actions/Product/CreateAction.php')) === $preview) {
                throw new RuntimeException($kernel->output());
            }
        }

        unlink(base_path($path));
    } else {
        $wizard = new CommandTester(app(Kernel::class)->all()['make:crud']);
        $wizard->setInputs(['Product', '', 'no', 'yes', '', 'text', '', '', '', 'yes', '', 'richtext', '', '', '', 'no', 'no', 'no', 'pages', '', '', '', 'no', 'no', 'no', 'Generate']);
        if ($wizard->execute(['--model' => 'Product']) !== 0 || !is_file(__DIR__ . '/app/Actions/Product/CreateAction.php')) {
            throw new RuntimeException($wizard->getDisplay());
        }
    }

    if (in_array('--release', $argv, true)
        && (!str_contains(file_get_contents(app_path('Traits/DisplaysFields.php')), '// Release stub override')
            || !is_file(base_path('tests/Feature/ReleaseCrud/ProductTest.php')))) {
        throw new RuntimeException('Generated files did not use the published overrides.');
    }

    if (in_array('--release', $argv, true)) {
        foreach ([app_path(), base_path('routes'), lang_path(), base_path('tests')] as $path) {
            foreach ((new Filesystem)->allFiles($path) as $file) {
                if ($file->getExtension() === 'php') {
                    (new Process([PHP_BINARY, '-l', $file->getPathname()]))->mustRun();
                }
            }
        }
    }

    echo "Development generation passed.\n";
    exit;
}

if ($argv[1] === 'cache') {
    foreach (['config:cache', 'route:cache', 'view:cache'] as $task) {
        $kernel = $app->make(Kernel::class);
        if ($kernel->call($task) !== 0) {
            throw new RuntimeException($kernel->output());
        }
    }
    echo "Production cache passed.\n";
    exit;
}

if (in_array('--release', $argv, true) && (!$app->configurationIsCached() || !$app->routesAreCached())) {
    throw new RuntimeException('Production did not boot from cached routes and configuration.');
}

if (class_exists(MakeCrudCommand::class) || isset(app(Kernel::class)->all()['make:crud'])) {
    throw new RuntimeException('Cruddy is present in the production application.');
}

$display = new class
{
    use DisplaysFields {
        displayValue as public formatValue;
    }
};

app()->setLocale('en_US');
if ($display->formatValue('1234.560', ['type' => 'currency', 'scale' => 3]) !== '$1,234.560') {
    throw new RuntimeException('Generated currency formatting failed without development packages.');
}

app()->setLocale('en');

try {
    (new CreateAction)->handle([]);
    throw new RuntimeException('Expected invalid input to be rejected.');
} catch (ValidationException $error) {
    if (!isset($error->errors()['name'])) {
        throw $error;
    }
}

$product = (new CreateAction)->handle(['name' => 'Example product', 'description' => '<strong>Description</strong><script>bad()</script>']);
if (str_contains($product->description, '<script')) {
    throw new RuntimeException('Rich text was not sanitized.');
}
foreach (['products.index', 'products.show'] as $route) {
    $request = Request::create(route($route, $route === 'products.show' ? [$product] : []));
    $response = app(Illuminate\Contracts\Http\Kernel::class)->handle($request);
    if ($response->getStatusCode() !== 200 || !str_contains($response->getContent(), 'Example product')) {
        throw new RuntimeException($route . ' failed with status ' . $response->getStatusCode());
    }
}

if (__('sirius-crud.completed.delete', ['resource' => 'product']) !== 'Product deleted.') {
    throw new RuntimeException('Application translations did not load.');
}

$key = $product->getKey();

(new UpdateAction)->handle($key, ['name' => 'Updated', 'description' => 'Updated description']);
if ($product->fresh()->name !== 'Updated') {
    throw new RuntimeException('Update failed.');
}

(new DeleteAction)->handle($key);
if (!Product::onlyTrashed()->whereKey($key)->exists()) {
    throw new RuntimeException('Delete failed.');
}

(new RestoreAction)->handle($key);
if (!Product::query()->whereKey($key)->exists()) {
    throw new RuntimeException('Restore failed.');
}

(new DeleteAction)->handle($key);
(new BulkAction)->handle('forceDelete', [$key]);
if (Product::withTrashed()->whereKey($key)->exists()) {
    throw new RuntimeException('Permanent deletion failed.');
}

echo "Production CRUD passed.\n";
