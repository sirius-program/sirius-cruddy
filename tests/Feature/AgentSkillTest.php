<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Sirius\LaravelBuilder\Generators\ArtifactManifest;
use Sirius\LaravelBuilder\Support\SkillInstaller;
use Symfony\Component\Console\Tester\CommandTester;

it('uses inspection to author and preview a noninteractive import without an export', function (): void {
    $name = prepareWizardModel(['email']);

    Schema::table('wizard_entries', static function (Blueprint $table): void {
        $table->string('email', 100)->default('private-default');
        $table->boolean('active')->nullable();
    });

    DB::table('wizard_entries')->insert(['email' => 'private@example.test']);

    $web = file_get_contents(base_path('routes/web.php'));
    $inspect = new CommandTester(Artisan::all()['sirius-builder:inspect']);

    DB::enableQueryLog();

    expect($inspect->execute(['--model' => $name, '--json' => true]))->toBe(0, $inspect->getDisplay());

    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    foreach ($queries as $query) {
        expect($query['query'])->not->toMatch('/^\s*(?:insert|update|delete|drop|alter|create)\b|from\s+["`]?[\w]*wizard_entries\b/i');
    }

    expect($inspect->getDisplay())->not->toContain('private-default', 'private@example.test');

    $info = json_decode($inspect->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    $columns = array_column($info['columns'], null, 'name');

    expect($info['schema'])->toMatch('/^[a-f0-9]{64}$/')
        ->and($info['defaults']['layout'])->toBe('pages')
        ->and($info['defaults']['browser'])->toBeFalse()
        ->and($info['defaults']['policy']['scaffold'])->toBeTrue()
        ->and($columns['id']['included'])->toBeFalse()
        ->and($columns['active']['fillable'])->toBeFalse()
        ->and($columns['active']['choices']['boolean']['control'] ?? null)->toBe('checkbox')
        ->and($columns['email']['choices']['email']['shared'])->toContain('email');

    $input = [
        ...$info['defaults'],
        'version'    => 1,
        'model'      => $info['model'],
        'table'      => $info['table'],
        'schema'     => $info['schema'],
        'breadcrumb' => $info['breadcrumbTargets'][0] ?? null,
        'layout'     => 'dialogs',
        'resource'   => 'Subscriber',
        'routes'     => [
            'name' => 'subscribers.',
            'url'  => '/subscribers',
            'auth' => true,
        ],
        'fields' => [
            [
                'column'   => 'email',
                'label'    => 'Work email',
                'type'     => 'email',
                'enum'     => null,
                'endpoint' => null, ...$columns['email']['choices']['email'],
            ],
        ],
    ];

    $path = 'crud/.temporary/subscriber-' . bin2hex(random_bytes(6)) . '.json';
    mkdir(dirname(base_path($path)), 0755, true);

    $json = json_encode($input, JSON_THROW_ON_ERROR);
    file_put_contents(base_path($path), $json);

    $wizard = new CommandTester(Artisan::all()['make:crud']);
    $options = ['--import' => $path, '--no-interaction' => true];

    expect($wizard->execute($options + ['--dry-run' => true], ['interactive' => false]))->toBe(0, $wizard->getDisplay())
        ->and($wizard->getDisplay())->toContain('Work email', 'subscribers.index')
        ->and(file_get_contents(base_path('routes/web.php')))->toBe($web)
        ->and(is_dir(app_path('Livewire/Subscriber')))->toBeFalse();

    expect($wizard->execute($options, ['interactive' => false]))->toBe(0, $wizard->getDisplay())
        ->and(file_get_contents(app_path('Livewire/Subscriber/IndexPage.php')))->toContain('DefaultCreateAction')
        ->and(file_get_contents(base_path($path)))->toBe($json);

    unlink(base_path($path));

    expect(DB::table('wizard_entries')->pluck('email')->all())->toBe(['private@example.test']);
});

it('fails with a machine-readable error for an unavailable model', function (): void {
    prepareWizardModel();
    $command = new CommandTester(Artisan::all()['sirius-builder:inspect']);
    expect($command->execute(['--model' => 'Missing', '--json' => true]))->toBe(1)
        ->and(json_decode($command->getDisplay(), true, flags: JSON_THROW_ON_ERROR)['error'])->toContain('Unknown model');
});

it('rejects other hidden paths and traversal through temporary files', function (): void {
    $manifest = new ArtifactManifest(base_path());
    foreach (['crud/.other/user.json', 'crud/.temporary/../user.json', 'crud/.temporary/user.php', 'crud/.temporary/CON.json'] as $path) {
        expect(fn (): ?string => $manifest->read($path))->toThrow(RuntimeException::class);
    }
});

it('previews and installs the complete skill for both agents and preserves customized references', function (): void {
    $args = ['--agent' => ['codex', 'claude-code'], '--no-interaction' => true];
    $command = 'sirius-builder:skills:install';
    $skill = SkillInstaller::NAME;
    $codex = base_path(".agents/skills/$skill");
    $claude = base_path(".claude/skills/$skill");

    $this->artisan($command, $args + ['--dry-run' => true])->assertSuccessful();
    expect(is_dir($codex))->toBeFalse()->and(is_dir($claude))->toBeFalse();

    $this->artisan($command, $args)->assertSuccessful();

    foreach ([$codex, $claude] as $dir) {
        $content = file_get_contents($dir . '/SKILL.md');
        preg_match_all('/\((references\/[^)]+\.md)\)/', $content, $matches);
        expect($matches[1])->not->toBeEmpty();

        foreach ($matches[1] as $reference) {
            expect(file_get_contents($dir . '/' . $reference))->not->toBeEmpty();
        }
    }

    $file = $codex . '/references/generation.md';
    file_put_contents($file, 'Local instructions');

    $this->artisan($command, $args)->assertFailed();
    expect(file_get_contents($file))->toBe('Local instructions');

    $this->artisan($command, ['--agent' => ['codex']])
        ->expectsConfirmation('Replace the listed customized files? Originals will be backed up inside each skill directory.', 'yes')
        ->assertSuccessful();

    expect(file_get_contents($file))->not->toBe('Local instructions')
        ->and(file_get_contents(glob($codex . '/.sirius-builder-backups/*/references/generation.md')[0]))->toBe('Local instructions');
});

it('upgrades owned files, retires obsolete references and rejects stale previews', function (): void {
    $installer = app(SkillInstaller::class);
    $source = base_path('demo-skill');
    mkdir($source . '/references', 0755, true);

    file_put_contents($source . '/SKILL.md', 'First');
    file_put_contents($source . '/references/old.md', 'Obsolete');

    $installer->apply($installer->plan(base_path(), 'codex', $source));

    unlink($source . '/references/old.md');
    file_put_contents($source . '/SKILL.md', 'Second');

    $upgrade = $installer->plan(base_path(), 'codex', $source);
    $installer->apply($upgrade);
    $target = $upgrade->destination . '/SKILL.md';

    expect(file_get_contents($target))->toBe('Second')
        ->and(is_file($upgrade->destination . '/references/old.md'))->toBeFalse();

    $preview = $installer->plan(base_path(), 'codex', $source);
    file_put_contents($target, 'Changed during review');

    expect(fn () => $installer->apply($preview))->toThrow(RuntimeException::class, 'changed after the preview')
        ->and(file_get_contents($target))->toBe('Changed during review');
});

it('does not compete with Boost ownership or install to arbitrary agents', function (): void {
    file_put_contents(base_path('boost.json'), json_encode(['agents' => ['codex'], 'skills' => [SkillInstaller::NAME]], JSON_THROW_ON_ERROR));
    foreach (['codex', '../outside'] as $agent) {
        $this->artisan('sirius-builder:skills:install', ['--agent' => [$agent], '--no-interaction' => true])->assertFailed();
    }
    expect(is_dir(base_path('.agents')))->toBeFalse();
});
