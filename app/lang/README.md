# Translations

Each language is a single JSON file in this folder, named by its code: `fr.json`, `en.json`, `de.json`…
`fr.json` (French) is the reference: it holds every key. Other files translate the values.

## Add or complete a language

1. Copy `fr.json` to `<code>.json` (e.g. `de.json`, `pt_br.json`). The code is two lowercase letters, optionally `_` and a region (`pt_br`).
2. Set `"_name"` to the language's own name, as a speaker would write it (`"Deutsch"`, `"Português"`).
3. Translate every value. Leave the keys unchanged. Keep the placeholders (`{version}`, `{n}`, `{date}`…) exactly as they are — they are replaced at runtime.
4. A few values contain small HTML tags such as `<code>…</code>` or `<a>…</a>` placeholders; keep the tags, translate the words.
5. Run `php bin/lang.php` to check your file: it reports invalid JSON, a missing `_name`, and any key that is missing or unknown compared to `fr.json`.
6. Open a pull request with just your `<code>.json` file.

The language then appears on its own in the settings — no code to touch.

## Notes

- A missing key falls back to French, so a partial translation is still usable.
- Don't translate the keys, only the values.
- `fr.json` is the source of truth. When a new string is added to Shaarlite, it is added to `fr.json` first; other languages fall back until they catch up.
