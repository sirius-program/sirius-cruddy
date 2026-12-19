# Prepare the application

Use the application's PHP executable, container or Sail wrapper from its root. Inspect Composer constraints, lock file and local repositories. Check `php artisan list` and `php artisan help make:crud`. Resolve conflicting command registrations before continuing.

Install only missing compatible packages within the task's authorization. Respect configured path repositories for local development.

```sh
composer require sirius/ui sirius/utils
composer require --dev sirius/cruddy
```

Cruddy belongs in require-dev. Require both `sirius/ui` and `sirius/utils` directly in the application's `require` section. Enable intl, mbstring and openssl. Keep Livewire and any required runtime packages (including HTML Purifier for rich text) available in production. Check layouts, asset imports and existing test tooling. Prefer the project's existing setup.

## Model and schema

Inspect configured model paths, namespaces, casts, fillable attributes, tenant scopes, policies, migrations and the model's connection, table and keys. Check migration status and actual schema. Reuse existing files.

- Only the table exists: generate the missing Eloquent model (for example `php artisan make:model Admin/Product`). Map its actual table, key, timestamps and relationships.
- Only the model exists: reuse a pending migration or create the required migration using the model's resolved table.
- Both missing: for example `php artisan make:model Product --migration`. Define the real columns, indexes, keys and constraints before migrating.
- Missing columns: add a forward migration for the user-requested change. Resolve nullability, backfill and ownership before applying it.

Run only the required migration paths on an authorized local development connection. Verify the target first, including pending dependencies. For example `php artisan migrate --path=database/migrations/<timestamp>_create_products_table.php`. Never reset, refresh or drop existing data. Require explicit authorization for shared or production changes. If configuration is missing, ask the owner to set it. Do not print credentials or modify environment files.
