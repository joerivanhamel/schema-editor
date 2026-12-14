# Notes for AI coding assistants

What the plugin does and how to run it is in `README.md`; the template language is in
`.claude/skills/schema-editor-templates/` (load that skill before writing templates or site mappings).

## Commands

- `composer cs`: WordPress Coding Standards (`phpcs.xml.dist`; why some naming rules are off:
  `docs/decisions/2026-12-14-coding-standards.md`). Must stay clean.
- `composer test` (or `vendor/bin/phpunit`): the unit tests. Pure logic (rendering, blueprints, mapping,
  form reading) is tested without WordPress.
- `npm test`: the guide-sync tests. `npm run check-output`: every blueprint rendered with the defaults, then the
  guide's checkers (needs PHP and Node).
- `npm run sync-guide -- <guide folder>`: rebuild `blueprints/guide-pack.json` and the copied checkers.
- `bash docker/e2e.sh` and `bash docker/e2e-blueprints.sh`: end-to-end checks in a throwaway WordPress (Docker;
  port 8089, one at a time).
- `python docker/build-zip.py` (private build, with the pack) or `--public` (without it).

## Traps

- The guide is private: `blueprints/` must never reach the public repository's main branch or a public zip.
  Public releases are a separate commit on top of the last public one, without `blueprints/`,
  `tools/guide-checks/`, `docs/specs/` and `docs/HANDOFF.md`; only that commit's tag goes to `origin`.
- Never edit `tools/guide-checks/`: it is copied from the guide by the sync; change the guide instead.
- The Site setup screen must only read and write the mapping document (`Mapping`), so the JSON and the screen
  never disagree. New rules go in `src/Mapping` or `src/Blueprint` with a test, not in the screen.
- Compiled page types are cached in a transient keyed by the mapping, the pack and the version: saving through
  `MappingStore::save` clears it; writing the option directly does not.
- A value whose source is empty must be left out (G-01). Never add a fallback that prints a made-up value.
- Edit files as UTF-8 without a byte-order mark (`declare(strict_types=1)` must be the first statement).
