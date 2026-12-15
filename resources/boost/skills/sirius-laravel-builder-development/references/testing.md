# Verify the implementation

Complete generated Pest fixtures using valid relationships, tenant context, factories or explicit model setup. Test actual persistence, required fields, rejected writes, policy boundaries and requested custom behavior. Exercise each generated operation including restore and permanent deletion where enabled. Verify navigation and relevant UI behavior with the project's browser suite when available.

Use the test paths printed by Builder. For example `php vendor/bin/pest tests/Feature/Crud/ProductTest.php`. Respect custom test namespaces. Use isolated test databases. Run the project's lint, static checks, asset build and standard test commands as applicable. Never reset a real application database for testing.

Review the final diff, production dependencies and routes. Report checks actually run, failures, unverified behavior and any owner setup still required.
