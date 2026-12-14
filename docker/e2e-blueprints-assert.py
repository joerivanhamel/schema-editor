"""Assertions over the graphs docker/e2e-blueprints.sh saved. Run: python docker/e2e-blueprints-assert.py

Each check names the spec's acceptance check it covers (docs/specs/2026-12-13-guide-blueprints-and-mapping.md, in
private checkouts only: the spec quotes the guide).
"""
import json
import os
import sys

OUT = os.path.join(os.path.dirname(__file__), "..", "build", "e2e-blueprints")
SITE = "https://localhost:8089/"
ok = True


def graph(name):
    with open(os.path.join(OUT, name + ".json"), encoding="utf-8") as handle:
        return json.load(handle)["@graph"]


def check(cond, msg):
    global ok
    print(("PASS " if cond else "FAIL ") + msg)
    ok = ok and bool(cond)


def types(node):
    t = node.get("@type", [])
    return t if isinstance(t, list) else [t]


def by_id(nodes, node_id):
    return next((n for n in nodes if n.get("@id") == node_id), None)


def by_type(nodes, t):
    return [n for n in nodes if t in types(n)]


def ids_follow_pattern(name, page):
    nodes = graph(name)
    check(by_id(nodes, SITE + "#organization") is not None, f"{name}: {SITE}#organization (check 4)")
    check(by_id(nodes, SITE + "#website") is not None, f"{name}: {SITE}#website (check 4)")
    check(by_id(nodes, page + "#webpage") is not None, f"{name}: {page}#webpage (check 4)")
    return nodes


# Professional services: the home page has the full organisation, other pages a compact one.
home = ids_follow_pattern("professional-services--home", SITE)
org = by_id(home, SITE + "#organization")
check("FinancialService" in types(org), "home: the organisation's type was changed site-wide (check 8)")
check(org.get("legalName") == "Test Studio Ltd" and org.get("sameAs") and "address" in org, "home: full organisation, facts from Business details (check 4, 5)")
check(org.get("name") == "Test Studio" and org.get("address", {}).get("streetAddress") == "1 Test Lane", "home: Business details win over Rank Math's settings (standalone)")
check("foundingDate" not in org, "home: a slot switched off site-wide is left out (check 8)")
check("hasCertification" not in org and "founder" not in org, "home: parts removed site-wide are gone (check 8)")

service_page = SITE + "bookkeeping/"
service = ids_follow_pattern("professional-services--service", service_page)
org = by_id(service, SITE + "#organization")
check("legalName" not in org and "sameAs" not in org, "service: compact organisation (check 4)")
check("FinancialService" in types(org), "service: site-wide type change applies here too (check 8)")
main = by_id(service, service_page + "#service")
check(main is not None and main.get("serviceType") == "Bookkeeping", "service: ACF field fills serviceType (check 5)")
spec = (main or {}).get("offers", {}).get("priceSpecification", {})
check(spec.get("minPrice") == 450 and spec.get("valueAddedTaxIncluded") is False, "service: price from ACF as a number, literal false kept (check 5)")
check("description" not in spec, "service: a slot switched off is left out (check 8)")
check("audience" not in (main or {}), "service: removed part is gone (check 8)")
check((main or {}).get("slogan") == "Books done right", "service: added property (check 8)")
webpage = by_id(service, service_page + "#webpage")
check("ItemPage" in types(webpage), "service: changed type (check 8)")
check("dateModified" not in webpage, "service: removed property (check 8)")
check("speakable" in webpage, "service: a Never property is still printed when set (check 8)")
check(by_id(service, SITE + "#contact") is not None, "service: added node (check 8)")

blog_page = SITE + "year-end-notes/"
blog = ids_follow_pattern("professional-services--blog", blog_page)
article = next(iter(by_type(blog, "BlogPosting")), None)
check(article is not None and article.get("headline") == "Year-end notes", "blog: BlogPosting with the post title (check 5)")
image = by_id(blog, blog_page + "#image")
check(image is not None and isinstance(image.get("width"), int), "blog: featured image with its real width (check 5)")
check(by_id(blog, service_page + "#service") is None, "blog: no node for another page's service without a source (G-01)")

after = graph("professional-services--blog-after-update")
check(by_type(after, "Article") and not by_type(after, "BlogPosting"), "guide update reaches a page type that follows the guide (check 9)")
own = graph("professional-services--service-own-copy")
check("ItemPage" in types(by_id(own, service_page + "#webpage") or {}), "an own copy keeps its customisation after the pack changed (check 9)")

# E-commerce: WooCommerce values.
product_page = SITE + "product/scafell-2-person-tent/"
shop = ids_follow_pattern("ecommerce--product", product_page)
product = by_id(shop, product_page + "#product")
offer = (product or {}).get("offers", {})
check(offer.get("price") == 189 and offer.get("priceCurrency") == "GBP", "product: displayed price as a number, shop currency (check 5)")
check(offer.get("availability") == "https://schema.org/InStock", "product: stock status as a schema.org URL (check 5)")
check((product or {}).get("sku") == "FH-TENT-SC2" and (product or {}).get("gtin13") == "5098765432100", "product: SKU and GTIN (check 5)")
rating = (product or {}).get("aggregateRating", {})
check(rating.get("reviewCount") == 2 and 4 <= rating.get("ratingValue", 0) <= 5, "product: rating from the shop's reviews (check 5)")
check(len((product or {}).get("review", [])) == 2, "product: two reviews (check 5)")
check("mpn" not in (product or {}), "product: switched-off slot is left out (check 8)")

boot_page = SITE + "product/kentmere-walking-boot/"
boots = ids_follow_pattern("ecommerce--variable-product", boot_page)
group = by_id(boots, boot_page + "#productgroup")
variants = (group or {}).get("hasVariant", [])
check(len(variants) == 2 and all(v.get("offers", {}).get("price") == 145 for v in variants), "variable product: two variants with prices (check 5)")
check(any(v.get("offers", {}).get("availability") == "https://schema.org/OutOfStock" for v in variants), "variable product: a variant's own stock status (check 5)")
check(all(v.get("size") in ("7", "8") for v in variants), "variable product: the variation's size (check 5)")

# Standalone: Rank Math, WooCommerce and ACF are switched off.
alone = ids_follow_pattern("standalone--home", SITE)
org = by_id(alone, SITE + "#organization")
check(org.get("name") == "Test Studio" and org.get("telephone") == "+44 1462 000000", "standalone home: organisation from Business details")
check(org.get("address", {}).get("postalCode") == "SG5 3XD" and org.get("sameAs"), "standalone home: address and profiles from Business details")
alone = ids_follow_pattern("standalone--service", service_page)
main = by_id(alone, service_page + "#service")
check(main is not None and main.get("serviceType") == "Bookkeeping" and main.get("slogan") == "Books done right", "standalone service: ACF fields still read without ACF")

print("ALL PASS" if ok else "SOME FAILED")
sys.exit(0 if ok else 1)
