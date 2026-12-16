<?php

declare(strict_types=1);

use App\Enums\Availability;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Sirius\Cruddy\SiriusCruddyServiceProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

$packageRoot = dirname(__DIR__, 2);
$loader = require $packageRoot . '/vendor/autoload.php';
require __DIR__ . '/application.php';
$browser = in_array('--browser', $argv, true);
$runner = $browser ? $packageRoot . '-docs' : $packageRoot;
$relative = '.phpunit.cache/acceptance' . bin2hex(random_bytes(8));
$root = $runner . '/' . $relative;
$files = new Filesystem;

try {
    foreach (['app/Models/Catalog', 'app/Enums', 'app/Factories', 'bootstrap/cache', 'routes', 'resources/views', 'storage/framework/views', 'storage/logs', 'tests'] as $path) {
        $files->ensureDirectoryExists($root . '/' . $path);
    }

    $files->copy(__DIR__ . '/Product.php', $root . '/app/Models/Catalog/Product.php');
    $files->copy(__DIR__ . '/Listing.php', $root . '/app/Models/Catalog/Listing.php');
    $files->copy(__DIR__ . '/Availability.php', $root . '/app/Enums/Availability.php');
    $files->copy(__DIR__ . '/ListingFactory.php', $root . '/app/Factories/ListingFactory.php');
    $files->copy(__DIR__ . '/Pest.php', $root . '/tests/Pest.php');
    $files->copy(__DIR__ . '/application.php', $root . '/tests/application.php');
    $files->copy(__DIR__ . '/../Fixtures/Application/composer.json', $root . '/composer.json');

    $files->put($root . '/routes/web.php', "<?php\n");
    $files->put($root . '/resources/views/layout.blade.php', '<!DOCTYPE html><html><head>@livewireStyles<style>{!! file_get_contents(base_path("fixture-ui.css")) !!}</style></head><body>{{ $slot }}<script type="module" src="/fixture-ui.js"></script>@livewireScripts</body></html>');

    $files->copy($packageRoot . '/vendor/sirius/ui/dist/sirius.css', $root . '/fixture-ui.css');
    $files->copy($packageRoot . '/vendor/sirius/ui/dist/sirius.js', $root . '/fixture-ui.js');

    $loader->addPsr4('App\\', $root . '/app', true);

    $app = bootCrudFixture($root);
    $app->register(SiriusCruddyServiceProvider::class);
    foreach (['pages', 'dialogs', 'subset'] as $layout) {
        $wizard = new CommandTester($app->make(Kernel::class)->all()['make:crud']);
        $subset = $layout === 'subset';

        $wizard->setInputs([
            'Catalog\\' . ucfirst($layout), '', 'no', 'yes', '', 'text', '', '', '',
            ...($subset ? ['yes', '', 'password', '', '', '', '', 'yes', '', 'select', '/owners', '', '', ''] : ['no', 'no']),
            'no', $subset ? 'pages' : $layout, $subset ? 'create,update' : '', '', '',
            ...($subset ? ['yes', 'yes', 'yes', 'yes'] : ['no', 'no', 'yes']), 'Generate',
        ]);

        if ($wizard->execute(['--model' => 'Catalog\Product']) !== 0 || !is_file($root . '/tests/Feature/Crud/Catalog/' . ucfirst($layout) . 'Test.php')) {
            throw new RuntimeException($wizard->getDisplay());
        }
    }

    $wizard = new CommandTester($app->make(Kernel::class)->all()['make:crud']);
    $wizard->setInputs([
        'Stock', '', 'no', 'yes', '', 'text', '', '', '',
        'yes', '', Availability::class, 'select', '', '', '',
        'dialogs', 'create,update,delete', '', '', 'no', 'no', 'yes', 'Generate',
    ]);

    if ($wizard->execute(['--model' => 'Catalog\Listing']) !== 0 || !is_file($root . '/tests/Feature/Crud/StockTest.php')) {
        throw new RuntimeException($wizard->getDisplay());
    }

    $suite = $browser ? 'Browser' : 'Feature';

    $process = new Process([PHP_BINARY, 'vendor/bin/pest', '--test-directory=' . $relative . '/tests', $relative . '/tests/' . $suite, '--compact', '--stop-on-failure', '--fail-on-empty-test-suite'], $runner);
    $process->setTimeout(300)->mustRun(static function ($type, $buffer): void {
        echo $buffer;
    });
} finally {
    $files->deleteDirectory($root);
}
