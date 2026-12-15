# Generate one resource at a time

```sh
php artisan make:crud --check
php artisan sirius-builder:inspect --model=Product --json
```

Accept a discovered relative name such as `'Admin\Product'` or a fully qualified name. Read JSON only on exit 0. Inspection reports metadata. It does not author an import file.

Create a unique `crud/.temporary/product-<random-id>.json` using exclusive creation in the application. Use a fresh random hex suffix, forward slashes and no linked directories. Never reuse or truncate an existing file. Use the user's requested project-relative location when preserving a configuration. See [configuration](configuration.md).

```sh
php artisan make:crud --import=crud/.temporary/product-<random-id>.json --dry-run --no-interaction
php artisan make:crud --import=crud/.temporary/product-<random-id>.json --no-interaction
```

Replace the entire example filename before executing. Run the commands separately. Check the preview for selected fields, guarded attributes, omitted required columns, layout, routes, middleware, policy, breadcrumbs, files, conflicts and warnings. A successful preview may still list conflicts. Ensure the same reviewed input and schema before applying. Do not combine --model with --import.

After success verify the expected output exists. Delete only the exact unchanged JSON you created unless explicitly asked to keep it. Leave user-owned configurations, sibling files and directories intact. On failure keep the file for recovery and report its path. Begin customization only after generation succeeds. Implement remaining user requirements then.
