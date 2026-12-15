# Map inspected columns

Use `included`, `writable`, `fillable`, `label`, `suggestedField` and `choices` as guidance. Check model casts, migrations and domain intent. A string defaults to text, so choose email, phone, URL or password when appropriate. Never expose hashes, secrets, tokens or client-controlled tenant ownership. Set ownership on the server. Do not disable mass assignment protection.

For each selected column create a field with `column` from `name`, `label`, `type`, `enum` and `endpoint` (null when unused). Merge the chosen `choices[type]` keys `control`, `confirmation`, `shared`, `create`, `update`. Use pipe-separated rule strings, including empty strings when appropriate. Retain inferred constraints and add requested validation. Builder rebuilds structured unique and foreign-key checks. Inspect composite constraints separately.

- Password uses the password choice, a confirmation label and confirmed validation. Do not add a second database field. Preserve a blank edit password.
- Boolean controls are checkbox, switch or radio. Currency requires compatible precision and scale. Keep date/time formats compatible with the generated validation.
- For a supported native enum use type select, the discovered fully qualified enum class and select or radio control. Keep endpoint null. Other enum casts may require custom mapping after generation.
- Map foreign keys to scoped relationship-backed selects when unambiguous. Plain selects use a same-origin endpoint without credentials, query or fragment and null control. Implement the endpoint and existing-value lookup. Verify option authorization.
- Resolve unsupported or ambiguous fields explicitly. Use custom file handling, storage rules or rich text sanitization where requested. Never silently omit required data.
