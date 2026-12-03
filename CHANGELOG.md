# Changelog

## 1.0.0

Supports PHP 8.1+ and Laravel 8.37 through 12.

Initial release. A Laravel port of the Triomize WordPress plugin (6.2.0).

- 47 SEO / AEO / GEO checks as framework-free analyzers (`Triomize\LaravelSeo\Analyzers`).
- Schema.org JSON-LD, llms.txt, robots.txt and IndexNow generators.
- `HasTriomize` trait, polymorphic `triomize_analyses` table.
- `triomize:audit`, `triomize:analyze`, `triomize:indexnow`, `triomize:llms` Artisan commands.
- `<x-triomize::score-panel>` Blade component (vanilla CSS/JS).
