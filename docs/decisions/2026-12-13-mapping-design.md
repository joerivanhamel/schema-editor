# Decision: how a site's database is mapped to the guide's blueprints

Date: 2026-12-13. Status: proposed (waiting for the owner's choice). Spec:
`docs/specs/2026-12-13-guide-blueprints-and-mapping.md` (private checkouts only: it quotes the guide).

## Question

How should a site record, once, which database source fills each value of the guide's schema
templates, and which pages each template applies to?

## Options

**A. Mapping screen only.** An admin screen with field pickers, each choice saved as its own
WordPress option or post meta. Easy for a non-developer; hard to copy between sites, review or
test, and the stored shape is whatever the screen happens to save.

**B. Mapping as one JSON document.** Written by hand (or by Claude), imported, exported and
validated through WP-CLI. Copyable, reviewable in git and testable without WordPress, but a
non-developer must know field names and the expression syntax.

**C. One JSON document, edited through a mapping screen (recommended).** The document is the only
truth; the screen lists the site's real sources (post types, page templates, taxonomies, ACF
fields, meta keys, options, user fields, WooCommerce fields) and writes the document. Built in two
steps, so B works on its own first.

Also considered: **hand-converting the 59 guide templates into placeholder templates** (what the
plugin supports today). Rejected: about 2,900 values to rewrite, per site, and the copies drift
from the guide.

## Recommendation

C, using the plugin's existing expression language for sources (`post.*`, `acf.*`, `meta.*`,
`option.*`, `terms.*`, `author.*`, plus new `wc.*`), so there is one syntax and it is already
tested.

## Sources read

- The plugin's README, CHANGELOG, `src/` and `templates/examples/` at 0.2.0 (`a376574`).
- The schema markup guide at `97c545b`: `templates/README.md`, the template folders,
  `schema-types.md` (Pick column), `rulebook.md` (G-01, G-11, G-13), `tools/check-templates.mjs`,
  `tools/check-vocabulary.mjs`.
- Not yet read: WooCommerce's product API documentation for the version to be used (to be read in
  slice 5 before writing `wc.*`).
