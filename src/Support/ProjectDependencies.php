<?php

declare(strict_types=1);

namespace Sirius\Cruddy\Support;

final readonly class ProjectDependencies
{
    private const array RUNTIME = ['sirius/ui', 'sirius/utils'];

    /**
     * @param  list<string>  $installed
     * @param  list<string>  $production
     * @param  list<string>  $required
     */
    private function __construct(public array $installed, private array $production, private array $required) {}

    public static function read(): self
    {
        $manifest = self::readFile('composer.json');
        $required = array_keys($manifest['require'] ?? []);
        if (!is_file(base_path('composer.lock'))) {
            return new self([...$required, ...array_keys($manifest['require-dev'] ?? [])], $required, $required);
        }

        $lock = self::readFile('composer.lock');
        $production = array_column($lock['packages'] ?? [], 'name');

        return new self([...$production, ...array_column($lock['packages-dev'] ?? [], 'name')], $production, $required);
    }

    /**
     * @param  list<string>  $additional
     * @return list<string>
     */
    public function blockers(array $additional = []): array
    {
        // Cruddy itself can make both libraries autoloadable during development.
        $missing = array_diff(self::RUNTIME, array_intersect($this->required, $this->production));
        $errors = [];
        foreach ([...$missing, ...array_diff($additional, $this->production)] as $package) {
            $errors[] = __('Install the production dependency before generating: composer require :package', ['package' => $package]);
        }

        return $errors;
    }

    /** @return array<string, mixed> */
    private static function readFile(string $name): array
    {
        $path = base_path($name);

        return is_file($path) ? json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }
}
