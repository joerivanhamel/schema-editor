// Tests for the guide sync: README parsing, the Pick column and the pack shape.
// Run: node --test tools/

import { test } from "node:test";
import assert from "node:assert/strict";
import { blueprintTitles, parsePicks, siteTypeTitle } from "./sync-guide.mjs";

test("blueprint titles come from the README's file table", () => {
  const readme = "| File | Page type |\n|---|---|\n| `home.json` | Home page, with policies | Organisation |\n| `category.json` | Category page | None |";
  assert.deepEqual(blueprintTitles(readme), { "home.json": "Home page, with policies", "category.json": "Category page" });
});

test("site type title drops the ': schema template' suffix", () => {
  assert.equal(siteTypeTitle("# E-commerce shop: schema template\n\nText", "ecommerce"), "E-commerce shop");
  assert.equal(siteTypeTitle("no heading", "ecommerce"), "ecommerce");
});

test("picks are read per type, and a heading naming two types covers both", () => {
  const md = [
    "## Organization",
    "| Property | Expects | Nested or referenced | Pick | Note |",
    "|---|---|---|---|---|",
    "| `name` | Text | Value | Core | x |",
    "| `review` | Review | Nested | Never | self-serving |",
    "## OnlineStore and OnlineBusiness",
    "| Property | Expects | Nested or referenced | Pick | Note |",
    "|---|---|---|---|---|",
    "| `hasMerchantReturnPolicy` | MerchantReturnPolicy | Nested | Option | x |",
    "## Place, AdministrativeArea and City",
    "| Property | Expects | Nested or referenced | Pick | Note |",
    "|---|---|---|---|---|",
    "| `geo` | GeoCoordinates | Nested | Sign-off | x |",
  ].join("\n");
  const picks = parsePicks(md);
  assert.deepEqual(picks.Organization, { name: "Core", review: "Never" });
  assert.equal(picks.OnlineStore.hasMerchantReturnPolicy, "Option");
  assert.equal(picks.OnlineBusiness.hasMerchantReturnPolicy, "Option");
  assert.equal(picks.AdministrativeArea.geo, "Sign-off");
  assert.equal(picks.City.geo, "Sign-off");
});

test("rows outside a property table are ignored", () => {
  assert.deepEqual(parsePicks("## Organization\n| Pick | Meaning |\n|---|---|\n| Core | Add |"), {});
});
