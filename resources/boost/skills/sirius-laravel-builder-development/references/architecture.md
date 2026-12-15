# Generated application boundaries

Keep authorized, validated mutations in `App\Actions` with `handle()` as the public business entry point. Preserve model scopes, transactions, model-event cancellation, hashed attributes and server-side checks. Keep reads scoped and Blade free of queries. UI visibility is not authorization.

Livewire owns form and dialog state. Preserve locked keys, computed attributes, error keys and success-only refresh and feedback. Use application translations and Laravel validation messages. Generated PHP, views, tests and routes must not require Builder at production runtime.

Review model policies against existing roles, tenant ownership and soft-deletion state. Never replace a deny-by-default policy with unconditional success to pass tests. Ask for missing access decisions.
