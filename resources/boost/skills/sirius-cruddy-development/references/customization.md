# Complete the request after generation

Compare generated files against each user requirement. Integrate navigation, dashboards, related resources, policies, migrations, endpoints, translations, actions, factories, seeders and tests as needed. Preserve unrelated work. Prefer installed Sirius UI components and Livewire navigation. Consult the Sirius UI skill when present.

Make resource-specific changes in the consuming component. Keep the global trait and override individual methods. Alias the original method as protected when extending it, preserve `#[Computed]` on `details()`, and maintain policy checks. Change shared traits, enums or published stubs only for intended project-wide behavior. Existing shared files survive regeneration.

For tables, preserve the `rowActsView()`, `rowActsClass()`, `bulkActsView()` and `bulkActClass()` contracts where applicable. Only remove successfully processed keys from selection. Keep bulk authorization per model. Check labels, filters, alerts, dialogs and success toasts in the selected layout.
