#!/usr/bin/env bash
# End-to-end check of guide blueprints and site mappings (0.3.0) in a throwaway WordPress: two sample sites
# (professional services, e-commerce) are set up with Rank Math, WooCommerce and ACF active, then the professional
# services site again with only WordPress and Schema Editor (standalone), and once more with Rank Math's and
# WooCommerce's structured data switched on, to see that each page still has one graph. Every graph is saved to
# build/e2e-blueprints/ and checked with the guide's own checkers.
#
# Run from the repository root:  bash docker/e2e-blueprints.sh        ("down" removes containers and volumes)
# It uses its own containers and volumes (project schema-editor-blueprints), so docker/e2e.sh stays untouched,
# but both use port 8089: stop one before starting the other.
#
# The local site runs on http. The guide requires https, so before the checkers run, the site's own address
# (http://localhost:8089) is written as https://localhost:8089 in the saved files. Nothing else is changed.
set -euo pipefail
export MSYS_NO_PATHCONV=1
COMPOSE="docker compose -p schema-editor-blueprints -f docker/docker-compose.yml"
URL="http://localhost:8089"
OUT="build/e2e-blueprints"

if [ "${1:-}" = "down" ]; then
	$COMPOSE down -v
	exit 0
fi

# The first Python that runs: on Windows "python3" can be a Microsoft Store shortcut that only prints a message.
PY=""
for candidate in python3 python; do
	if "$candidate" -c "" >/dev/null 2>&1; then PY="$candidate"; break; fi
done
[ -n "$PY" ] || { echo "FAIL no Python found"; exit 1; }
# WP-CLI's 128 MB is not enough for Rank Math, WooCommerce and ACF together (it fails without Schema Editor too).
wp() { $COMPOSE run --rm -T cli --exec='ini_set("memory_limit","512M");' "$@"; }
post_id() { wp post list --post_type="$1" --name="$2" --field=ID --post_status=publish | head -1; }

save_graph() { # name path
	curl -s "$URL$2" | "$PY" -c '
import re, sys
html = sys.stdin.read()
found = re.findall(r"<script type=\"application/ld\+json\" class=\"schema-editor\">(.*?)</script>", html, re.S)
sys.stdout.write(found[0] if found else "")
' | sed 's#http:\\/\\/localhost:8089#https:\\/\\/localhost:8089#g; s#http://localhost:8089#https://localhost:8089#g' > "$OUT/$1.json"
	if [ ! -s "$OUT/$1.json" ]; then
		echo "FAIL no graph from the plugin on $2"
		exit 1
	fi
	echo "   saved $1 ($2)"
}

echo "== up"
$COMPOSE up -d --quiet-pull
for i in $(seq 1 40); do
	if curl -s -o /dev/null "$URL/"; then break; fi
	sleep 3
done

echo "== install WordPress"
if ! wp core is-installed >/dev/null 2>&1; then
	wp core install --url="$URL" --title="Test Studio" --admin_user=admin --admin_password=admin --admin_email=admin@example.test --skip-email
fi
wp option update permalink_structure '/%postname%/' >/dev/null
wp option update WPLANG '' >/dev/null

echo "== plugins"
for plugin in seo-by-rank-math woocommerce advanced-custom-fields; do
	wp plugin is-installed "$plugin" >/dev/null 2>&1 || wp plugin install "$plugin" >/dev/null
done
wp plugin activate seo-by-rank-math woocommerce advanced-custom-fields schema-editor >/dev/null
wp option update rank_math_is_configured 1 >/dev/null
wp option update rank_math_registration_skip 1 >/dev/null
# Rank Math holds a different name and address on purpose: the plugin's own Business details must win.
wp option update rank-math-options-titles '{"knowledgegraph_type":"company","knowledgegraph_name":"Rank Math Name Ltd","website_name":"Test Studio","local_address":{"streetAddress":"9 Other Road","addressLocality":"Luton","postalCode":"LU1 1AA","addressCountry":"GB"},"title_separator":"|"}' --format=json >/dev/null
# The plugin prints its own graph; Rank Math's Schema module is off so there is one graph per page (G-13).
wp option update rank_math_modules '["sitemap"]' --format=json >/dev/null
wp option update schema_editor_settings '{"output_mode":"standalone","force_global_entities":false,"disable_rankmath_search":true,"debug_comment":true,"delete_on_uninstall":false,"other_schema_off":true}' --format=json >/dev/null
# Schema Editor -> Business details, as an editor would fill it in.
wp option update schema_editor_business '{"name":"Test Studio","legal_name":"Test Studio Ltd","phone":"+44 1462 000000","email":"hello@teststudio.example","street":"1 Test Lane","locality":"Hitchin","postcode":"SG5 3XD","country":"GB","profiles":"https://www.linkedin.com/company/test-studio-example","opening_hours":"Monday 09:00-17:30\nTuesday 09:00-17:30"}' --format=json >/dev/null
# Facts the sample service mapping reads from plain options (a real site keeps them in a settings page or ACF options).
wp option update se_area_name "United Kingdom" >/dev/null
wp option update se_area_wikidata "https://www.wikidata.org/wiki/Q145" >/dev/null
wp option update woocommerce_currency GBP >/dev/null
wp option update woocommerce_weight_unit kg >/dev/null
wp option update woocommerce_coming_soon no >/dev/null
wp rewrite flush --hard >/dev/null 2>&1 || true

echo "== ACF field group for service pages (stored in the database)"
wp eval 'if ( function_exists( "acf_import_field_group" ) && ! acf_get_field_group( "group_se_service" ) ) { acf_import_field_group( [ "key" => "group_se_service", "title" => "Service", "fields" => [
	[ "key" => "field_se_type", "name" => "service_type", "label" => "Kind of service", "type" => "text" ],
	[ "key" => "field_se_price", "name" => "price_from", "label" => "Price from", "type" => "number" ],
	[ "key" => "field_se_unit", "name" => "price_unit", "label" => "Price per", "type" => "text" ],
	[ "key" => "field_se_slogan", "name" => "slogan", "label" => "Slogan", "type" => "text" ] ],
	"location" => [ [ [ "param" => "post_type", "operator" => "==", "value" => "post" ] ] ] ] ); echo "imported"; } else { echo "present or ACF missing"; }'
echo

echo "== content: professional services"
home=$(post_id page home)
[ -n "$home" ] || home=$(wp post create --post_type=page --post_status=publish --post_title="Home" --post_name=home --porcelain)
wp option update show_on_front page >/dev/null
wp option update page_on_front "$home" >/dev/null
wp term get category services --by=slug >/dev/null 2>&1 || wp term create category "Services" --slug=services >/dev/null
service=$(post_id post bookkeeping)
[ -n "$service" ] || service=$(wp post create --post_status=publish --post_title="Bookkeeping" --post_name=bookkeeping --post_content="Monthly bookkeeping for small firms." --post_category=services --porcelain)
wp eval "update_field( 'service_type', 'Bookkeeping', $service ); update_field( 'price_from', 450, $service ); update_field( 'price_unit', 'per month', $service ); update_field( 'slogan', 'Books done right', $service );"
note=$(post_id post year-end-notes)
[ -n "$note" ] || note=$(wp post create --post_status=publish --post_title="Year-end notes" --post_name=year-end-notes --post_content="What to send us before the year end." --porcelain)
if [ -z "$(wp post meta get "$note" _thumbnail_id 2>/dev/null)" ]; then
	wp media import /plugin/docker/e2e/still.png --post_id="$note" --featured_image --porcelain >/dev/null || true
fi

echo "== mapping: professional services"
wp schema-editor mapping import /plugin/docker/e2e/blueprints/mapping-professional-services.json
wp schema-editor mapping validate # fails only on errors; the one Never property on purpose is a warning
rm -rf "$OUT" && mkdir -p "$OUT"
save_graph professional-services--home /
save_graph professional-services--service /bookkeeping/
save_graph professional-services--blog /year-end-notes/

echo "== export, delete, import: same output (check 7)"
wp schema-editor mapping export > "$OUT/exported-mapping.json.txt"
wp option delete schema_editor_mapping >/dev/null
wp schema-editor mapping import /plugin/"$OUT"/exported-mapping.json.txt
save_graph professional-services--service-reimported /bookkeeping/
cmp -s "$OUT/professional-services--service.json" "$OUT/professional-services--service-reimported.json" && echo "PASS export then import gives the same graph" || { echo "FAIL export then import changed the graph"; exit 1; }
rm "$OUT/professional-services--service-reimported.json"

echo "== guide update (check 9): a changed pack reaches a customised page type, an own copy stays"
"$PY" - <<'PY'
import json
pack = json.load(open("blueprints/guide-pack.json", encoding="utf-8"))
for site in pack["siteTypes"]:
    for bp in site["blueprints"]:
        if bp["id"] == "professional-services/blog-post":
            for node in bp["graph"]["@graph"]:
                if node.get("@type") == "BlogPosting":
                    node["@type"] = "Article"  # the "guide change"
json.dump(pack, open("build/e2e-blueprints/changed-pack.json.txt", "w", encoding="utf-8"))
PY
wp schema-editor mapping own services
wp schema-editor blueprints import /plugin/"$OUT"/changed-pack.json.txt
save_graph professional-services--blog-after-update /year-end-notes/
save_graph professional-services--service-own-copy /bookkeeping/
wp schema-editor blueprints clear
rm "$OUT/changed-pack.json.txt"
# Put the page type back for the rest of the run: remove the own copy and import the sample mapping again.
own=$(wp post list --post_type=schema_template --title="Service pages (own copy)" --field=ID | head -1)
[ -n "$own" ] && wp post delete "$own" --force >/dev/null
wp schema-editor mapping import /plugin/docker/e2e/blueprints/mapping-professional-services.json >/dev/null

echo "== content: e-commerce"
admin_id=$(wp user get admin --field=ID)
tent=$(post_id product scafell-2-person-tent)
if [ -z "$tent" ]; then
	tent=$(wp wc product create --user="$admin_id" --name="Scafell 2-person tent" --slug=scafell-2-person-tent --type=simple --regular_price=189 --sku=FH-TENT-SC2 --weight=1.6 --short_description="Two-person backpacking tent." --porcelain)
	wp wc product_review create "$tent" --user="$admin_id" --review="Pitched in five minutes in the rain." --name="Sam K." --email=sam@example.test --rating=5 >/dev/null
	wp wc product_review create "$tent" --user="$admin_id" --review="Light and dry." --name="Rhiannon T." --email=rhiannon@example.test --rating=4 >/dev/null
fi
# WP-CLI's product command has no GTIN parameter: set it where WooCommerce keeps it.
wp post meta update "$tent" _global_unique_id 5098765432100 >/dev/null
wp media import /plugin/docker/e2e/still.png --post_id="$tent" --featured_image --porcelain >/dev/null 2>&1 || true
boot=$(post_id product kentmere-walking-boot)
if [ -z "$boot" ]; then
	boot=$(wp wc product create --user="$admin_id" --name="Kentmere walking boot" --slug=kentmere-walking-boot --type=variable --sku=FH-BOOT-KEN --short_description="Waterproof leather walking boot." --attributes='[{"name":"Size","options":["7","8"],"visible":true,"variation":true}]' --porcelain)
	wp wc product_variation create "$boot" --user="$admin_id" --regular_price=145 --sku=FH-BOOT-KEN-07 --attributes='[{"name":"Size","option":"7"}]' >/dev/null
	wp wc product_variation create "$boot" --user="$admin_id" --regular_price=145 --sku=FH-BOOT-KEN-08 --in_stock=false --attributes='[{"name":"Size","option":"8"}]' >/dev/null
fi

echo "== mapping: e-commerce"
wp schema-editor mapping import /plugin/docker/e2e/blueprints/mapping-ecommerce.json
wp schema-editor mapping validate
save_graph ecommerce--home /
save_graph ecommerce--product /product/scafell-2-person-tent/
save_graph ecommerce--variable-product /product/kentmere-walking-boot/

echo "== standalone: only WordPress and Schema Editor (check: no other plugin needed)"
wp plugin deactivate seo-by-rank-math woocommerce advanced-custom-fields >/dev/null
wp schema-editor mapping import /plugin/docker/e2e/blueprints/mapping-professional-services.json >/dev/null
wp schema-editor mapping validate
save_graph standalone--home /
save_graph standalone--service /bookkeeping/

echo "== one graph per page with Rank Math's and WooCommerce's structured data on"
wp plugin activate seo-by-rank-math woocommerce advanced-custom-fields >/dev/null
wp option update rank_math_modules '["sitemap","rich-snippet"]' --format=json >/dev/null
count_graphs() { curl -s "$URL$1" | { grep -o '<script[^>]*application/ld+json' || true; } | wc -l | tr -d ' '; }
one_graph() {
	n=$(count_graphs "$1")
	[ "$n" = "1" ] && echo "PASS one JSON-LD graph on $1" || { echo "FAIL $n JSON-LD graphs on $1"; exit 1; }
}
one_graph /
one_graph /bookkeeping/
# Products need the shop's setup: with the professional-services setup a product page has no page type, and then
# (WooCommerce's own JSON-LD being off) it rightly has no graph at all.
wp schema-editor mapping import /plugin/docker/e2e/blueprints/mapping-ecommerce.json >/dev/null
one_graph /product/scafell-2-person-tent/
one_graph /product/kentmere-walking-boot/
wp option update rank_math_modules '["sitemap"]' --format=json >/dev/null

echo "== the guide's checkers"
node tools/guide-checks/tools/check-templates.mjs "$OUT"
node tools/guide-checks/tools/check-vocabulary.mjs "$OUT"

echo "== assertions"
"$PY" docker/e2e-blueprints-assert.py

echo "== PHP notices"
wp eval 'echo file_exists( WP_CONTENT_DIR . "/debug.log" ) ? file_get_contents( WP_CONTENT_DIR . "/debug.log" ) : "";' | grep -i "schema-editor" && { echo "FAIL PHP notices from the plugin"; exit 1; } || echo "PASS no PHP notices from the plugin"

echo "== done. Site setup screen: $URL/wp-admin/edit.php?post_type=schema_template&page=schema-editor-setup (admin / admin)"
