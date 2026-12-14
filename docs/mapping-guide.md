# Mapping a site's database to the guide's schema

For the developer who sets Schema Editor up on a site. You do this once per site. After that every page gets its
graph from the site's own data, and editors only keep that data up to date.

Two ways to work, both on the same stored document (option `schema_editor_mapping`):

- **The screen:** Schema Editor → Site setup. It is good for exploring.
- **A JSON file and WP-CLI:** `wp schema-editor mapping export|import|validate`. It is good for keeping the setup in
  git and copying it to a similar site.

You can switch between them at any time.

## 1. Before you start: know where the facts live

Make a list of where the site keeps what the schema needs. These are the plugin's own source names:

| What | Where it usually is | Source to use |
|---|---|---|
| Name, logo, address, phone, email, profiles, opening hours | Schema Editor → Business details | `business.name`, `business.phone`, `business.profiles`, `business.opening_hours \| opening_hours` |
| A field on a post (ACF or plain custom field) | ACF field group, or post meta | `acf.price_from`, `meta._price_from` |
| A field inside an ACF group or repeater | ACF | `acf.hero.image`, `acf.team_members` (a list, see section 5) |
| A site-wide ACF options field | ACF options page | `option.legal_name` |
| Any WordPress option | `wp_options` | `settings.my_option`, `settings.my_option.sub_key` |
| Categories, tags, custom taxonomies | terms | `terms.category` (names), `terms.category.first`, `terms.category.slugs` |
| The author | user and user meta | `post.author.name`, `post.author.url`, `post.author.acf.job_title` |
| Product data | WooCommerce | `wc.price`, `wc.sku`, `wc.availability`, `wc.reviews` |
| Rank Math's settings, if it is installed | Rank Math | `rankmath.titles.local_address.postalCode` |
| The page itself | WordPress, plus the SEO plugin's head values | `page.url`, `page.title`, `page.description`, `page.breadcrumbs` |

To list every source this site offers, including its real ACF fields and meta keys, run:

```
wp schema-editor mapping sources --post-type=service
```

The screen offers the same list as you type.

**The rule that matters most:** map the field that fills the visible page. Structured data must say what the
visitor sees. If a fact is not on the page, leave it out, or add it to the page first. Never type a fact about the
business into the mapping as a fixed value. It goes in Business details or in a field, and the mapping reads it.

## 2. Choose the kind of site, then fill in Business details

1. Site setup → choose the kind of site, for example professional services or e-commerce. This picks the guide's
   home page blueprint and its set of page blueprints.
2. Schema Editor → Business details: fill in what the site shows. Every blueprint reads these by default, so the
   Organisation is usually done here, with no mapping at all.

The blueprints carry the guide's example business's types (AccountingService, Store and so on). Set the site's own
type once, site-wide:

```json
"site": { "changes": { "set": { "organization.@type": "LegalService" } } }
```

Do not use a type the guide forbids: ProfessionalService, FAQPage, HowTo or SpecialAnnouncement. The preview flags
them.

## 3. Add a page type per kind of page

A page type is one blueprint plus the pages it applies to:

```json
{
  "id": "services",
  "label": "Service pages",
  "blueprint": "professional-services/service-page",
  "targets": [ { "type": "post_type", "value": "service" } ]
}
```

- Targets are the same as for templates: `post_type`, `term` (`category:services`), `page_template`, `slug`,
  `post`, `front_page`, `posts_page`, `taxonomy`, `author` and so on. An exclude list works too.
- Each page gets the **first** page type in the list that matches it. Put the specific ones first (one landing page
  by slug) and the broad ones last (all posts).
- Pages that no page type matches get nothing from Site setup. Hand-written templates still apply to them.
- Hand-written templates also run on pages a page type matches, after it. A template that builds the same nodes
  (the `standalone-base` example builds the Organisation, WebSite and WebPage) prints them a second time with the
  same `@id`. The preview flags this as "defined twice (ID-04)": switch the old template off once Site setup covers
  those pages.

## 4. Map each part: where its value comes from

Every value in a blueprint is a part with a path named after its node, for example
`service.offers.priceSpecification.minPrice`. To see every part of a blueprint with the guide's Pick (Core, Option,
Sign-off, Never), its example and its default source, run:

```
wp schema-editor mapping slots professional-services/service-page
```

The screen shows the same table.

A part's value is looked up in this order, and the first one set wins:

1. this page type's `slots`;
2. the site-wide `slots` (for the Organisation and WebSite on every page type);
3. the plugin's defaults by path (`config/blueprint-defaults.json`, for example `service.name` is `post.title`);
4. the defaults by type (`*.inLanguage` is `site.language`).

A part with none of these is left out. So is a part whose source is empty on a given page (the guide's rule G-01).
This means one mapping works for pages that have a field filled and pages that do not.

The forms a part's source can take:

| You want | Write | Example |
|---|---|---|
| A field or setting | an expression | `"service.serviceType": "acf.service_type"` |
| A fallback chain | `\|\|` | `"acf.short_title \|\| post.title"` |
| A value cleaned or converted | filters | `"acf.price \| float"`, `"acf.logo \| image"`, `"acf.hours \| opening_hours"` |
| Text around a value | template text | `"{{ post.title }} in {{ terms.town.first }}"` |
| A code or constant | `{"fixed": …}` | `{"fixed": "GBP"}`, `{"fixed": false}` |
| Nothing: switch the part off | `false` | `"service.audience": false` |
| A list built from a list | `{"each": …, "slots": …}` | section 5 |
| A whole value in template syntax | `{"template": …}` | an object with its own `{{ }}` placeholders |

In the screen, each row has the same choices: Default, Source, Fixed, JSON, Off, plus a Remove tick box.

## 5. Lists: repeaters, terms, reviews, variations

When the site holds a list (an ACF repeater, a taxonomy, WooCommerce reviews), map the list once and say where each
item's values come from. `item.` is the current entry:

```json
"organization.openingHoursSpecification": {
  "each": "acf.opening_hours",
  "slots": { "dayOfWeek": "item.day", "opens": "item.opens", "closes": "item.closes" }
}
```

```json
"service.areaServed": {
  "each": "acf.areas_served",
  "slots": { "name": "item.name", "sameAs": "item.wikidata_url" }
}
```

A taxonomy gives a list of names (`terms.service_area`) or slugs (`terms.service_area.slugs`), not objects. For
a list of objects with their own fields, use an ACF repeater or relationship field.

An empty list leaves the whole property out.

## 6. Customise the blueprint: remove, change, add

Every blueprint can be changed completely. The changes are stored apart from the blueprint, so a newer version of
the guide still reaches the site.

```json
"changes": {
  "remove": [ "service.audience", "webpage.dateModified" ],
  "set": {
    "webpage.@type": "ItemPage",
    "service.slogan": "{{ acf.slogan }}"
  },
  "add": [
    { "@type": "ContactPoint", "@id": "{{site.url}}#contact", "telephone": "{{ business.phone }}" }
  ]
}
```

- **`remove`** takes away a node (`"service"`) or a part (`"service.offers"`). This is not the same as switching a
  part off: a removed part is gone even if a default would fill it.
- **`set`** puts a value at any path, also one the blueprint does not have, and also `@type`. A `set` on a node the
  blueprint lacks is an error, so a typo shows up. A `set` on a node that has no data on this site is skipped.
- **`add`** adds whole nodes in template syntax. Give each one an `@id` on the guide's pattern
  (`{{site.url}}#name` for something site-wide, `{{page.url}}#name` for something about this page).
- Site-wide changes (`"site": { "changes": … }`) apply to every page type. A site-wide `set` on a node that a page
  type does not have, such as `service.x` on the home page, is skipped.

When a page type needs something the blueprint cannot express, use **Make it my own**
(`wp schema-editor mapping own services`). It turns the page type into an ordinary template that you edit freely.
That template no longer follows guide updates.

## 7. Check it

1. Run `wp schema-editor mapping validate`. It fails only on errors. The guide's advice comes back as warnings: a
   Never or Sign-off property, an `@id` off the pattern, a part that is not in the blueprint, an added node without
   an `@id`, a blueprint missing from the pack.
2. In the screen, preview a real post of each page type. You see:
   - the graph;
   - the parts that came out empty on that page;
   - the guide's main checks.
3. Compare the preview with the visible page. Every value should be on the page.
4. Run `wp schema-editor render <post ID or URL>` to see what the plugin prints. Then use Google's Rich Results Test
   on the live or staging page.

## 8. Keep it in git and move it between sites

```
wp schema-editor mapping export > schema-mapping.json
wp schema-editor mapping import schema-mapping.json
```

Import validates first and replaces the whole setup. On a similar site, import it, then check
`mapping sources`, because field names can differ.

## Traps

- **A fixed value for a business fact.** It goes stale and can disagree with the page. Use Business details or a
  field.
- **The example types.** The blueprint's `@type` comes from the guide's example business. Set your own.
- **Order of page types.** A broad page type above a specific one catches its pages first.
- **Another plugin's graph.** While Schema Editor prints its own graph, it switches off the structured data of
  Rank Math, Yoast SEO, All in One SEO and WooCommerce. SEOPress has no switch: turn its structured data off in
  SEOPress.
- **Without ACF.** `acf.NAME` reads the post meta of that name, which is where ACF keeps it. Wildcard names
  (`acf.*_image`) and repeaters (ACF stores those as many meta rows) need ACF.
- **A cut-short form.** A host with a low PHP `max_input_vars` can cut off a long form. The plugin then refuses to
  save, with a message. Raise it to 3000, or use WP-CLI.
