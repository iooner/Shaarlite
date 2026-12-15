# Translations

Each language is a single JSON file in this folder, named by its code: `fr.json`, `en.json`, `de.json`…
Shaarlite ships with French, English, Spanish, Italian, German and Dutch.
`fr.json` (French) is the reference: it holds every key. Other files translate the values.

## Add or complete a language

1. Copy `fr.json` to `<code>.json` (e.g. `de.json`, `pt_br.json`). The code is two lowercase letters, optionally `_` and a region (`pt_br`).
2. Set `"_name"` to the language's own name, as a speaker would write it (`"Deutsch"`, `"Português"`).
3. Translate every value. Leave the keys unchanged. Keep the placeholders (`{version}`, `{n}`, `{date}`…) exactly as they are — they are replaced at runtime.
4. A few values contain small HTML tags such as `<code>…</code>` or `<a>…</a>` placeholders; keep the tags, translate the words.
5. Run `php bin/lang.php` to check your file: it flags invalid JSON, a missing `_name`, empty values and unknown keys, and tells you how complete the file is. Missing keys are not an error — `php bin/lang.php --missing <code>` lists the ones still to translate.
6. Open a pull request with just your `<code>.json` file.

The language then appears on its own in the settings — no code to touch.

## Notes

- A missing key falls back to English, so a partial translation is still usable.
- Don't translate the keys, only the values.
- `fr.json` defines the full set of keys. When a new string is added to Shaarlite it goes into `fr.json` and `en.json` first; other languages fall back to English until they catch up.
