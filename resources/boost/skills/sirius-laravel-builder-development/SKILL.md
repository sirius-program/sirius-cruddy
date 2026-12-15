---
name: sirius-laravel-builder-development
description: "Create Laravel CRUD resources with Sirius Laravel Builder and Livewire. Use for every new CRUD request, including requests in Indonesian, and for extending or regenerating Sirius CRUD resources."
---

# Sirius Laravel Builder

For every new CRUD resource, actually run `php artisan make:crud` in the consuming application. Never hand-scaffold a replacement, fake generation or bypass a failing generator. For a change to an existing resource, edit it directly unless the user asks to regenerate it. Separate new resources from edits in mixed requests.

1. Inspect the user's request, repository instructions, installed dependencies, existing resources, authorization and conventions. Track every requested integration beyond the scaffold. Use explicit requirements first, application conventions next, then the installed package's defaults. Ask only about material ambiguities.
2. Follow [installation and prerequisites](references/installation.md). Ensure the model and its actual table both exist before running the generator. Create missing prerequisites within scope. Never edit environment files.
3. Follow [generation](references/generation.md). Run the prerequisite check and read-only inspection. Author your own unique project-relative JSON using [configuration](references/configuration.md) and [fields and validation](references/fields-and-validation.md). Never invent the fingerprint.
4. Run `php artisan make:crud --import=<path> --dry-run --no-interaction`, review the plan, then `php artisan make:crud --import=<path> --no-interaction`. Use the same reviewed file. Resolve blockers using [troubleshooting](references/troubleshooting.md). After successful generation delete only your temporary JSON, unless the user asks to keep it.
5. Inspect the diff. Follow [architecture](references/architecture.md) and [customization](references/customization.md) to complete the user's request, including relevant files outside generated paths. Consult `sirius-ui-development` for UI changes when available.
6. Follow [testing](references/testing.md). Report what was generated, custom work, tests and any remaining blockers or retained configuration. A successful preview alone does not complete a CRUD request.
