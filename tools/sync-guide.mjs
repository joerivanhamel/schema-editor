// Builds the blueprint pack from the schema markup guide, and refreshes the dev copy of the guide's
// checkers. The pack is one JSON file the plugin can import (Site setup, or
// `wp schema-editor blueprints import`); it keeps the guide's templates exactly as written.
//
// Run: node tools/sync-guide.mjs <path to the guide> [--out <pack file>]
// Re-running against the same guide commit writes identical files, so a diff means the guide changed.

import { cpSync, existsSync, mkdirSync, readdirSync, readFileSync, rmSync, statSync, writeFileSync } from "node:fs";
import { dirname, join, resolve } from "node:path";
import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";

const pluginRoot = fileURLToPath(new URL("..", import.meta.url));
export const PACK_FORMAT = 1;

// Checker files copied for the dev checks (tools/guide-checks/tools/…), keeping the guide's own
// folder shape because the checkers find the vocabulary relative to themselves.
const CHECKER_FILES = ["check-templates.mjs", "check-vocabulary.mjs", "placeholders.mjs", "cli-arguments.mjs"];

// "Home page, carrying …" from a README row "| `home.json` | Home page, carrying … | … |".
export function blueprintTitles(readme) {
  const titles = {};
  for (const line of readme.split(/\r?\n/)) {
    const m = line.match(/^\|\s*`([^`]+\.json)`\s*\|\s*([^|]+?)\s*\|/);
    if (m) titles[m[1]] = m[2];
  }
  return titles;
}

// "E-commerce shop" from "# E-commerce shop: schema template".
export function siteTypeTitle(readme, fallback) {
  const m = readme.match(/^#\s+(.+?)(?::\s*schema template)?\s*$/m);
  return m ? m[1] : fallback;
}

// The Pick column of schema-types.md, as { Type: { property: "Core" | "Option" | "Sign-off" | "Never" } }.
// A heading such as "## OnlineStore and OnlineBusiness" covers every type it names.
export function parsePicks(markdown) {
  const picks = {};
  let types = [];
  let pickColumn = -1;
  for (const line of markdown.split(/\r?\n/)) {
    const heading = line.match(/^##\s+(.+)$/);
    if (heading) {
      types = heading[1].split(/,\s*|\s+and\s+/).map((t) => t.trim()).filter((t) => /^[A-Z][A-Za-z]+$/.test(t));
      pickColumn = -1;
      continue;
    }
    if (!line.startsWith("|") || types.length === 0) continue;
    const cells = line.split("|").slice(1, -1).map((c) => c.trim());
    if (cells[0] === "Property") {
      pickColumn = cells.indexOf("Pick");
      continue;
    }
    if (pickColumn < 0 || /^-+$/.test(cells[0])) continue;
    const property = cells[0].match(/^`([A-Za-z@][A-Za-z0-9]*)`/);
    const pick = cells[pickColumn];
    if (!property || !["Core", "Option", "Sign-off", "Never"].includes(pick)) continue;
    for (const t of types) (picks[t] ??= {})[property[1]] = pick;
  }
  return picks;
}

function gitInfo(guideRoot) {
  const git = (...args) => execFileSync("git", ["-c", `safe.directory=${guideRoot.replace(/\\/g, "/")}`, "-C", guideRoot, ...args], { encoding: "utf8" }).trim();
  try {
    return { commit: git("rev-parse", "HEAD"), date: git("log", "-1", "--format=%cI"), dirty: git("status", "--porcelain") !== "" };
  } catch (e) {
    throw new Error(`could not read the guide's git commit (${e.message.split("\n")[0]})`);
  }
}

// The pack, built from the guide's folder. Pure apart from reading files and git.
export function buildPack(guideRoot) {
  const templatesDir = join(guideRoot, "templates");
  if (!existsSync(templatesDir)) throw new Error(`no templates/ folder in ${guideRoot}`);
  const siteTypes = readdirSync(templatesDir)
    .filter((name) => statSync(join(templatesDir, name)).isDirectory())
    .sort()
    .map((id) => {
      const dir = join(templatesDir, id);
      const readmePath = join(dir, "README.md");
      const readme = existsSync(readmePath) ? readFileSync(readmePath, "utf8") : "";
      const titles = blueprintTitles(readme);
      const blueprints = readdirSync(dir)
        .filter((f) => f.endsWith(".json"))
        .sort()
        .map((file) => {
          let graph;
          try {
            graph = JSON.parse(readFileSync(join(dir, file), "utf8"));
          } catch (e) {
            throw new Error(`templates/${id}/${file} is not valid JSON: ${e.message}`);
          }
          return { id: `${id}/${file.replace(/\.json$/, "")}`, file, title: titles[file] ?? file.replace(/\.json$/, ""), graph };
        });
      return { id, title: siteTypeTitle(readme, id), blueprints };
    });
  const typesFile = join(guideRoot, "schema-types.md");
  const picks = existsSync(typesFile) ? parsePicks(readFileSync(typesFile, "utf8")) : {};
  const { commit, date, dirty } = gitInfo(guideRoot);
  return { format: PACK_FORMAT, source: { name: "schema-markup-guide", commit, date, dirty }, siteTypes, picks };
}

function copyCheckers(guideRoot, target) {
  rmSync(target, { recursive: true, force: true });
  mkdirSync(join(target, "tools", "vocab"), { recursive: true });
  for (const f of CHECKER_FILES) cpSync(join(guideRoot, "tools", f), join(target, "tools", f));
  cpSync(join(guideRoot, "tools", "vocab"), join(target, "tools", "vocab"), { recursive: true });
}

function main(argv) {
  const args = [...argv];
  let out = join(pluginRoot, "blueprints", "guide-pack.json");
  const outAt = args.indexOf("--out");
  if (outAt >= 0) {
    out = resolve(args[outAt + 1] ?? "");
    args.splice(outAt, 2);
  }
  if (args.length !== 1 || args[0].startsWith("--")) {
    console.error("Usage: node tools/sync-guide.mjs <path to the guide> [--out <pack file>]");
    process.exit(2);
  }
  const guideRoot = resolve(args[0]);
  const pack = buildPack(guideRoot);
  mkdirSync(dirname(out), { recursive: true });
  writeFileSync(out, JSON.stringify(pack, null, 2) + "\n");
  copyCheckers(guideRoot, join(pluginRoot, "tools", "guide-checks"));
  const count = pack.siteTypes.reduce((n, s) => n + s.blueprints.length, 0);
  console.log(`${out}: ${pack.siteTypes.length} site types, ${count} blueprints, guide ${pack.source.commit.slice(0, 7)}${pack.source.dirty ? " (with uncommitted changes)" : ""}`);
  console.log(`picks for ${Object.keys(pack.picks).length} types; checkers copied to tools/guide-checks/`);
}

if (process.argv[1] && fileURLToPath(import.meta.url) === resolve(process.argv[1])) {
  try {
    main(process.argv.slice(2));
  } catch (e) {
    console.error(e.message);
    process.exit(1);
  }
}
