# Decision: which WordPress Coding Standards rules apply

Date: 2026-12-14. Status: decided (the owner asked for the recommended route).

## Question

The plugin had no coding-standards check. WordPress Coding Standards 3.x (`WordPress-Extra`) on 0.3.0 reported
1,136 findings. Which of them should the project follow?

## What the findings were

- About 1,000 are naming and layout rules that assume WordPress's own style: `class-name.php` file names,
  snake_case methods and properties, long `array()` syntax, Yoda conditions, aligned `=>`. The plugin uses
  namespaced PSR-4 classes with Composer's autoloader, so meeting them means renaming every file, class method and
  property: a rewrite with no gain for visitors or safety, and a break for anyone calling the PHP classes.
- 55 say an exception message is not escaped. Each message is escaped where it is shown (`esc_html` in PHP,
  `textContent` in JavaScript), so these are false alarms.
- The security, nonce, input, database and escaping rules found nothing else.

## Options

1. **Full `WordPress-Extra`, rewrite the code to match.** Most standard; a large restyle of working code, and a
   change in method names that other code may call.
2. **`WordPress-Extra` with the naming and layout rules for PSR-4 code switched off (chosen).** Every security,
   database and WordPress-API rule still applies; the house style (PSR-4, short arrays) stays.
3. **No coding-standards check.** Nothing to maintain, but nothing catches a missing escape or nonce.

## Choice

Option 2, in `phpcs.xml.dist`, run with `composer cs`. WPCS is a locked dev dependency (3.x). The few files whose
logic also runs without WordPress (unit tests, the offline blueprint render) keep PHP's own `json_encode` and
`strip_tags`; the published filter `schema_editor/breadcrumbs` keeps its name. Result on 0.3.0: no errors, no
warnings.

Sources: https://github.com/WordPress/WordPress-Coding-Standards (3.x README and ruleset),
https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/ (read 2026-12-14).
