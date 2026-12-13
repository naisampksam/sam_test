#!/usr/bin/env python3
"""Shopify import CSV for every design in launch/storm-drop/designs.json.

Same columns and description format as the Etsy collection (build_etsy_collection_csv.py).
Everything imports as a draft: publish each product at launch time. Add a design to
designs.json (and its images to product-images/etsy/<key>/) and run this again.

    python3 tools/build_storm_drop_csv.py [--branch claude/gallant-mccarthy-c7q5hk]
"""
import argparse
import csv
import html
import json
import os

from build_etsy_collection_csv import FIELDS, SIZES

HERE = os.path.dirname(os.path.abspath(__file__))
DESIGNS = os.path.join(HERE, "..", "launch", "storm-drop", "designs.json")
IMAGES = os.path.join(HERE, "..", "product-images", "etsy")
REPO_RAW = "https://raw.githubusercontent.com/naisampksam/sam_test/{branch}/shopify/product-images/etsy/"
COLOUR_CODE = {"White": "W", "Black": "B"}
ALT = {
    "01-hero": "{name} {kanji} oversized tee, {colour}",
    "02-front-back": "{name} oversized tee, front and back",
    "02-lifestyle": "{name} oversized tee worn",
    "03-lifestyle": "{name} oversized tee worn, detail",
    "03-meaning": "What {kanji} ({romaji}) means",
    "04-meaning": "What {kanji} ({romaji}) means",
    "04-detail": "{name} print details",
    "05-placement": "{name} print placement and sizes",
    "05-lifestyle": "{name} oversized tee worn",
    "06-detail": "{name} print details",
    "06-lifestyle": "{name} oversized tee worn",
    "07-back": "{name} oversized tee, back",
}


def body(d):
    lines = "<br>".join(html.escape(x) for x in d["haiku"])
    items = "".join(f"<li>{html.escape(x)}</li>" for x in d["features"])
    return (
        f'<div class="design-story"><p class="design-story__kanji">{d["kanji"]}</p>'
        f'<p class="design-story__name">{html.escape(d["name"])} · {html.escape(d["romaji"])}</p>'
        f'<p class="design-story__haiku">{lines}</p></div>'
        f'<p><strong>What it means:</strong> {html.escape(d["meaning"])}</p>'
        f'<p>{html.escape(d["story"])}</p>'
        "<ul>"
        "<li>Oversized drop-shoulder fit, 100% heavyweight cotton</li>"
        f"{items}"
        "<li>Real Japanese, meaning checked</li>"
        "<li>Bio-washed &amp; pre-shrunk · Haiku card in every box</li>"
        "</ul>"
    )


def image_names(d):
    if d.get("image_names"):
        return d["image_names"]
    names = sorted(f[:-4] for f in os.listdir(os.path.join(IMAGES, d["key"])) if f.endswith(".jpg") and not f.startswith("colour-"))
    return names


def rows(base, drop_tag):
    out = []
    for d in json.load(open(DESIGNS, encoding="utf-8"))["designs"]:
        key, colour = d["key"], d["colours"][0]
        url = lambda f: f"{base}{key}/{f}.jpg"  # noqa: E731
        fmt = {"name": d["name"], "kanji": d["kanji"], "romaji": d["romaji"], "colour": colour.lower()}
        images = [(url(n), ALT.get(n, "{name} oversized tee").format(**fmt)) for n in image_names(d)]
        variants = [{
            "Option1 Name": "Color", "Option1 Value": c, "Option2 Name": "Size", "Option2 Value": s,
            "Variant SKU": f"HF-{key.upper()[:6]}-{COLOUR_CODE.get(c, c[:1])}-{s}", "Variant Grams": 290,
            "Variant Inventory Policy": "deny", "Variant Fulfillment Service": "manual",
            "Variant Price": d["price"], "Variant Compare At Price": "",
            "Variant Requires Shipping": "TRUE", "Variant Taxable": "TRUE",
            "Variant Image": url(f"colour-{c.lower()}"), "Variant Weight Unit": "g",
        } for c in d["colours"] for s in SIZES]
        tags = ", ".join(["warrior", "japanese", "kanji", "oversized", "new", "unisex", f"{d['kind']}-print", key, drop_tag]
                         + [c.lower() for c in d["colours"]])
        for i in range(max(len(variants), len(images))):
            row = {"Handle": d["handle"]}
            if i == 0:
                row.update({
                    "Title": f"{d['name']} {d['kanji']} Oversized T-Shirt", "Body (HTML)": body(d), "Vendor": "HAIKUFIT",
                    "Type": "Oversized T-Shirt", "Tags": tags, "Published": "FALSE",
                    "SEO Title": f"{d['name']} {d['kanji']} {d['subtitle'].title()} Oversized T-Shirt | HAIKUFIT"[:70],
                    "SEO Description": (f"{d['name']} ({d['kanji']}, {d['romaji']}): {d['meaning']} "
                                        "Japanese warrior oversized tee by HAIKUFIT, heavyweight cotton, COD available.")[:320],
                    "Status": "draft",
                })
            if i < len(variants):
                row.update(variants[i])
            if i < len(images):
                row.update({"Image Src": images[i][0], "Image Position": i + 1, "Image Alt Text": images[i][1]})
            out.append(row)
    return out


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--branch", default="claude/gallant-mccarthy-c7q5hk")
    ap.add_argument("--out", default=os.path.join(HERE, "..", "products-storm-drop.csv"))
    a = ap.parse_args()
    drop = json.load(open(DESIGNS, encoding="utf-8"))["drop"]
    data = rows(REPO_RAW.format(branch=a.branch), drop["tag"])
    with open(a.out, "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=FIELDS)
        w.writeheader()
        w.writerows(data)
    handles = sorted({r["Handle"] for r in data})
    print(f"{len(handles)} products ({', '.join(handles)}), {sum(1 for r in data if r.get('Option1 Value'))} variants -> {os.path.normpath(a.out)}")


if __name__ == "__main__":
    main()
