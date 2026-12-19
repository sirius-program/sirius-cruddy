> For the full installation guide, examples, and customization options, visit the [Sirius Cruddy documentation](https://github.com/sirius-program/sirius-cruddy-docs).

# Sirius Cruddy

Sirius Cruddy turns an existing Eloquent model and its database table into an editable Livewire CRUD interface built with Sirius UI.

## Table of Contents

- [Requirements](#requirements)
- [Getting Started](#getting-started)
  - [Introduction](#introduction)
  - [Installation](#installation)
  - [Architecture](#architecture)
  - [AI Agent Skill](#ai-agent-skill)
  - [License](#license)
  - [Changelog](#changelog)
- [Preparation](#preparation)
  - [Quick start](#quick-start)
  - [Models and tables](#models-and-tables)
  - [Database inspection](#database-inspection)
- [Generation](#generation)
  - [CRUD wizard](#crud-wizard)
  - [Fields and validation](#fields-and-validation)
  - [Import and export](#import-and-export)
  - [Files and routes](#files-and-routes)
- [Customization](#customization)
  - [Actions and policies](#actions-and-policies)
  - [Layouts and tables](#layouts-and-tables)
  - [Shared traits](#shared-traits)
  - [Publish stubs](#publish-stubs)
- [Verification](#verification)
  - [Pest tests](#pest-tests)
  - [Deployment](#deployment)
  - [Troubleshooting](#troubleshooting)

## Requirements

| Dependency | Minimum supported version | Composer constraint |
| --- | --- | --- |
| PHP | 8.3 | `^8.3` |
| Laravel 12 | 12.61.1 | `^12.61.1` |
| Laravel 13 | 13.12.0 | `^13.12.0` |
| Livewire | 4.0 | `^4.0` |
| Sirius UI | 0.1.4 | `^0.1.4` |
| Sirius Utils | 2.0 | `^2.0` |

Enable the PHP extensions `intl`, `mbstring`, and `openssl`.

## Getting Started

### Introduction

Every resource includes a list and a detail view. Add create, update, and delete operations as needed. Models using `SoftDeletes` also support restore and permanent delete.

### Installation

Your application must list both Sirius UI and Sirius Utils in `require`. Keep Cruddy in `require-dev`.

```bash
composer require sirius/ui sirius/utils
composer require --dev sirius/cruddy
```

Load the Sirius UI styles and scripts in your application, then run `php artisan make:crud --check` to verify dependencies, paths, and database connectivity.

### Architecture

Livewire components handle the interface. Classes in `app/Actions` authorize and validate writes before saving changes in a database transaction.

### AI Agent Skill

Run `php artisan sirius-cruddy:skills:install --agent=codex` or use `--agent=claude-code`. The skill guides the agent through generating a resource with `make:crud` before customizing it.

### License

Sirius Cruddy is available under the [MIT License](LICENSE.md).

### Changelog

See the [package release notes](CHANGELOG.md) for generator changes. The documentation site maintains a [separate changelog](https://github.com/sirius-program/sirius-cruddy-docs/blob/master/CHANGELOG.md).

## Preparation

### Quick start

After creating a `Book` model and running its migration, start the wizard.

```bash
php artisan make:crud --model=Book
```

Omit `--model` to choose a model interactively.

### Models and tables

Cruddy discovers models in `app/Models` and its subdirectories. Confirm the model's connection, table name, and mass assignment settings before generating forms.

### Database inspection

Run `php artisan sirius-cruddy:inspect --model=Book` to review columns, indexes, and suggested fields on SQLite, MySQL, MariaDB, or PostgreSQL.

## Generation

### CRUD wizard

Choose fields, operations, and a layout. Review the planned files and routes before selecting **Generate**. Add `--dry-run` to preview changes without writing files.

### Fields and validation

Map columns to Sirius UI controls, edit labels, and adjust the suggested Livewire validation rules for create and update forms.

### Import and export

Save your wizard answers with `--export=crud/book.json`. Preview them later with `php artisan make:crud --import=crud/book.json --dry-run`.

### Files and routes

Find generated components in `app/Livewire` and Blade views in `resources/views/livewire`. Check `routes/web.php` for the resource's routes and keep custom routes outside the generated block.

## Customization

### Actions and policies

Scaffolded policies deny access by default. Implement `viewAny` and `view` for read access, then grant the write permissions your users need.

### Layouts and tables

Choose **Pages** for separate URLs or **Dialogs** to keep forms and details on the list page. Customize columns, filters, and bulk actions in `ResourceTable`.

`DisplaysFields` formats numbers and infers currency from the active locale in tables and details. Use a regional locale such as `id_ID` for IDR. Formatting never converts the stored amount.

### Shared traits

Edit a trait in `app/Traits` to change behavior across resources, or override a single method in one component to customize only that screen.

### Publish stubs

Run `php artisan vendor:publish --tag=sirius-cruddy-stubs` and edit the templates in `stubs/sirius-cruddy` to customize future output.

## Verification

### Pest tests

Adapt the generated fixtures to your application and use an isolated test database. For the default Book resource, run `php vendor/bin/pest tests/Feature/Crud/BookTest.php`.

### Deployment

Commit the generated files and deploy with `composer install --no-dev`. Keep Sirius UI and Sirius Utils in production, along with HTML Purifier for rich text or Laravel Breadcrumbs for generated breadcrumbs.

### Troubleshooting

If a model or table is missing, check its namespace, connection, and migrations. For a 403 response, verify authentication and the resource policy.
