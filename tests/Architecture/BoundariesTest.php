<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use Livewire\Component;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;
use Tests\Support\ArchitectureRules;

it('requires strict types in package and representative PHP files', function (): void {
    $parser = (new ParserFactory)->createForHostVersion();
    $roots = ['src', 'tests/Fixtures/Package', 'tests/Fixtures/Discovery', 'tests/Fixtures/Application/app'];
    foreach ($roots as $root) {
        foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2) . '/' . $root) as $file) {
            $first = $parser->parse($file->getContents())[0] ?? null;
            $strict = false;
            foreach ($first instanceof Declare_ ? $first->declares : [] as $directive) {
                if ($directive->key->toString() === 'strict_types' && $directive->value instanceof Int_ && $directive->value->value === 1) {
                    $strict = true;
                    break;
                }
            }
            expect($strict)->toBeTrue($file->getPathname());
        }
    }
});

it('requires a public handle on representative actions', function (): void {
    $actions = Finder::create()->files()->name('*.php')->in(__DIR__ . '/../Fixtures/Application/app/Actions');
    expect($actions->count())->toBeGreaterThan(0);
    foreach ($actions as $file) {
        $class = 'App\\Actions\\' . str_replace('/', '\\', substr($file->getRelativePathname(), 0, -4));
        expect((new ReflectionMethod($class, 'handle'))->isPublic())->toBeTrue($class);
    }
});

it('requires representative Livewire components to extend Component', function (): void {
    $components = Finder::create()->files()->name('*.php')->in(__DIR__ . '/../Fixtures/Application/app/Livewire');
    expect($components->count())->toBeGreaterThan(0);
    foreach ($components as $file) {
        $class = 'App\\Livewire\\' . str_replace('/', '\\', substr($file->getRelativePathname(), 0, -4));
        expect(is_subclass_of($class, Component::class))->toBeTrue($class);
    }
});

it('checks real production and representative source files against layer boundaries', function (): void {
    $files = new Filesystem;
    $roots = [dirname(__DIR__, 2) . '/src', __DIR__ . '/../Fixtures/Package', __DIR__ . '/../Fixtures/Application/app'];
    $checked = 0;

    foreach ($roots as $root) {
        foreach ($files->allFiles($root) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            $layer = explode('/', $relative)[0];
            $violations = ArchitectureRules::violations($file->getContents(), $layer, !str_ends_with($root, '/app'));
            expect($violations)->toBe([]);
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThanOrEqual(6);
});

it('checks compiled Blade so directives cannot hide database access', function (): void {
    $files = new Filesystem;
    $compiler = new BladeCompiler($files, sys_get_temp_dir());
    $views = $files->allFiles(__DIR__ . '/../Fixtures/Application/resources/views');

    expect($views)->not->toBeEmpty();

    foreach ($views as $view) {
        expect(ArchitectureRules::violations($compiler->compileString($view->getContents()), 'Views'))->toBe([]);
    }
});

it('keeps generated traits independent of undeclared host constants', function (): void {
    $pattern = '/\b(?:self|static)::[A-Z][A-Z0-9_]*\b/';
    expect('return self::MODEL;')->toMatch($pattern);

    foreach (Finder::create()->files()->name('*.stub')->in(dirname(__DIR__, 2) . '/stubs') as $file) {
        $source = $file->getContents();
        if (preg_match('/^trait /m', $source)) {
            expect($source)->not->toMatch($pattern)
                ->and($source)->not->toContain('constant(', 'defined(');
        }
    }
});
