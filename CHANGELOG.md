# Changelog

## 0.1.1

- Require both `sirius/ui` and `sirius/utils` in the application's production dependencies before generation.
- Use Sirius Utils in the generated `DisplaysFields` trait for numbers, locale-based currency and date objects. Existing traits and published stubs are preserved.

## 0.1.0 - Initial Release

- Generate action-based Livewire CRUD resources with Sirius UI from an Eloquent model. Choose separate pages or dialogs, review fields and validation, and preview file and route changes before writing.
- Generate policy-aware actions, searchable tables, filters, bulk operations and Pest tests. Models with soft deletes also support restoration and permanent deletion.
- Publish configuration and stubs, customize application translations, and export reviewed wizard decisions for repeatable generation.
- Install Cruddy as a development dependency. Generated applications retain their own actions, validation, views, translations and tests.
