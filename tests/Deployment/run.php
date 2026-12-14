<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
$files = new Filesystem;
$directory = sys_get_temp_dir() . '/sirius-deployment-' . bin2hex(random_bytes(10));

try {
    foreach (['app/Models', 'bootstrap/cache', 'routes', 'resources/views', 'storage/framework/views', 'storage/logs'] as $path) {
        $files->ensureDirectoryExists($directory . '/' . $path);
    }
    $composer = (new ExecutableFinder)->find('composer') ?? throw new RuntimeException('Composer is required.');
    $manifest = json_decode($files->get(__DIR__ . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    $release = in_array('--release', $argv, true);
    if ($release) {
        (new Process([$composer, 'archive', '--format=zip', '--file=builder', '--dir=' . $directory], $root))->mustRun();
        $archive = $directory . '/builder.zip';
        $zip = new ZipArchive;
        if ($zip->open($archive) !== true) {
            throw new RuntimeException('Could not open the release archive.');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (preg_match('~(?:^|/)(?:\.env[^/]*|vendor|\.git|\.phpunit\.cache|\.phpstan\.cache|tests)(?:/|$)~', $zip->getNameIndex($i))) {
                throw new RuntimeException('Unexpected development file in the release archive.');
            }
        }
        $package = json_decode($zip->getFromName('composer.json'), true, flags: JSON_THROW_ON_ERROR);
        $zip->close();
        $package['version'] = 'dev-release-fixture';
        $package['dist'] = ['type' => 'zip', 'url' => $archive, 'shasum' => sha1_file($archive)];
        $manifest['repositories'] = [['type' => 'package', 'package' => $package]];
    } else {
        // Use the actual dependency versions under test, including on offline runners.
        $versions = [];
        foreach (InstalledVersions::getInstalledPackages() as $package) {
            if (InstalledVersions::getInstallPath($package) !== null) {
                $versions[$package] = InstalledVersions::getPrettyVersion($package);
            }
        }

        $manifest['repositories'] = [
            ['type' => 'path', 'url' => $root],
            ['type' => 'path', 'url' => $root . '/vendor/*/*', 'options' => ['versions' => $versions, 'symlink' => false]],
            ['packagist.org' => false],
        ];
    }

    $files->put($directory . '/composer.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
    $files->copy(__DIR__ . '/Product.php', $directory . '/app/Models/Product.php');
    $files->copy(__DIR__ . '/bootstrap.php', $directory . '/bootstrap/app.php');
    $files->copy(__DIR__ . '/probe.php', $directory . '/probe.php');
    $files->put($directory . '/routes/web.php', "<?php\n");
    $files->put($directory . '/resources/views/layout.blade.php', '<html><body>{{ $slot }}</body></html>');
    $files->put($directory . '/database.sqlite', '');

    $commands = [[$composer, 'install', '--prefer-dist', '--no-interaction']];
    if ($release) {
        $commands[] = [PHP_BINARY, 'probe.php', 'publish'];
    }
    $commands[] = [PHP_BINARY, 'probe.php', 'generate', ...($release ? ['--release'] : [])];
    $commands[] = [$composer, 'install', '--no-dev', '--no-interaction'];
    if ($release) {
        $commands[] = [PHP_BINARY, 'probe.php', 'cache'];
    }
    $commands[] = [PHP_BINARY, 'probe.php', 'production', ...($release ? ['--release'] : [])];
    foreach ($commands as $command) {
        $process = new Process($command, $directory);
        $process->setTimeout(600)->mustRun(static function ($type, $buffer): void {
            echo $buffer;
        });

        if ($command[0] === PHP_BINARY) {
            $marker = match ($command[2]) {
                'publish'  => 'Publication passed.',
                'generate' => 'Development generation passed.',
                'cache'    => 'Production cache passed.',
                default    => 'Production CRUD passed.',
            };
            if (!str_contains($process->getOutput(), $marker)) {
                throw new RuntimeException('Deployment probe did not complete: ' . $command[2]);
            }
        }
    }
} finally {
    $files->deleteDirectory($directory);
}
