# Author a version 1 import

Use the installed `resources/crud-v1.schema.json` in `vendor/sirius/laravel-builder` as the structure contract. Encode valid JSON using a serializer. Include every required key, even nullable keys. The inspection response itself is not an import.

- Set `version` to 1. Copy `model`, `table` and the entire `schema` hash unchanged. Use the class name with normal JSON backslash escaping.
- Copy `defaults.resource`, `layout`, `operations`, `routes`, `policy` and `browser` to top-level keys, adapting them to the request. Do not include a `defaults` wrapper. The wizard starts with Pages, available writes, authentication and policy enforcement enabled, browser generation off. Keep configured route prefixes. Recalculate route names and paths if renaming a resource.
- `layout` is `pages` or `dialogs`. Index and detail are automatic. Use `[]` for read-only. Write names are `create`, `update`, `delete` and, with SoftDeletes, `restore` and `force-delete`.
- `routes` requires `url` (static, starts with /), `name` (ends with a dot) and boolean `auth`. Use the discovered policy class. Scaffold only when missing and enforced. A scaffold denies access until real rules are implemented.
- Set `breadcrumb` to null for no targets or the exact relative file for one target. For multiple targets use project evidence or ask. Do not invent a file.
- Populate `fields` in display order following [field mapping](fields-and-validation.md). Omit inspection-only keys such as `columns`, `warnings`, `choices` and `softDeletes`.

Example shape only. Substitute actual metadata including the fingerprint before use.

```json
{
  "version": 1,
  "model": "App\\Models\\Product",
  "resource": "Product",
  "table": "products",
  "schema": "<copy the 64 lowercase hex characters from inspection>",
  "fields": [
    {"column":"name","label":"Name","type":"text","control":null,"enum":null,"endpoint":null,"confirmation":null,"shared":"string|max:120","create":"required","update":"required"}
  ],
  "operations": ["create","update","delete"],
  "layout": "pages",
  "routes": {"url":"/products","name":"products.","auth":true},
  "policy": {"enforce":true,"class":null,"scaffold":true},
  "browser": false,
  "breadcrumb": null
}
```
