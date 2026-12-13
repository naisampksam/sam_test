#!/usr/bin/env python3
"""Shopify import CSV for the Nobori-Ryū 昇り龍 (Rising Dragon) drop.

Same columns and description format as the Etsy collection (build_etsy_collection_csv.py).
Imported as a draft: publish it at launch time (Products → Nobori-Ryū → Status: Active).

    python3 tools/build_nobori_ryu_csv.py [--branch claude/gallant-mccarthy-c7q5hk]
"""
import argparse
import csv
import html
import os

from build_etsy_collection_csv import FIELDS, SIZES

REPO_RAW = "https://raw.githubusercontent.com/naisampksam/sam_test/{branch}/shopify/product-images/etsy/noboriryu/"
KEY = "noboriryu"
HANDLE = "noboriryu-oversized-tee"
NAME, KANJI, ROMAJI = "Nobori-Ryū", "昇り龍", "nobori-ryū"
MEANING = "The rising dragon: a dragon climbing through the clouds toward the sky. In Japan, a symbol of rising fortune, courage and ambition."
STORY = ("A hand-drawn dragon climbs the left side of the tee through clouds and black flame, claws out, from the hem "
         "almost to the chest. Above it, ウォリアー (woriā, \"warrior\") is slashed across the chest in red. "
         "On the left sleeve, an embroidered sakura blooms in a burst of ink: the warrior's flower, a reminder that every moment passes.")
HAIKU = ["Out of the dark cloud", "a dragon of ink and fire", "no chain holds the storm"]
PRICE = "999.00"
COLOURS = ["White"]
IMAGES = [
    ("01-hero", f"{NAME} {KANJI} oversized tee, white, front print"),
    ("02-lifestyle", f"{NAME} oversized tee worn, front dragon print"),
    ("03-lifestyle", f"{NAME} oversized tee worn, dragon print and embroidered sleeve"),
    ("04-meaning", f"What {KANJI} ({ROMAJI}) means"),
    ("05-placement", f"{NAME} print placement and sizes"),
    ("06-detail", f"{NAME} dragon line art, sleeve embroidery and chest type"),
    ("07-back", f"{NAME} back with embroidered sakura on the left sleeve"),
]


def body():
    lines = "<br>".join(html.escape(x) for x in HAIKU)
    return (
        f'<div class="design-story"><p class="design-story__kanji">{KANJI}</p>'
        f'<p class="design-story__name">{html.escape(NAME)} · {html.escape(ROMAJI)}</p>'
        f'<p class="design-story__haiku">{lines}</p></div>'
        f'<p><strong>What it means:</strong> {html.escape(MEANING)}</p>'
        f'<p>{html.escape(STORY)}</p>'
        "<ul>"
        "<li>Oversized drop-shoulder fit, 100% heavyweight cotton</li>"
        "<li>Front print: left-side dragon, approx. 10 × 18 in (DTF) + chest ウォリアー</li>"
        "<li>Embroidered sakura on the left sleeve · clean back</li>"
        "<li>Rib crew neck · double-stitched sleeve and bottom hems</li>"
        "<li>Real Japanese, meaning checked</li>"
        "<li>Bio-washed &amp; pre-shrunk · Haiku card in every box</li>"
        "</ul>"
    )


def rows(base):
    url = lambda f: f"{base}{f}.jpg"  # noqa: E731
    images = [(url(f), alt) for f, alt in IMAGES]
    variants = [{
        "Option1 Name": "Color", "Option1 Value": c, "Option2 Name": "Size", "Option2 Value": s,
        "Variant SKU": f"HF-NOBORI-W-{s}", "Variant Grams": 290,
        "Variant Inventory Policy": "deny", "Variant Fulfillment Service": "manual",
        "Variant Price": PRICE, "Variant Compare At Price": "",
        "Variant Requires Shipping": "TRUE", "Variant Taxable": "TRUE",
        "Variant Image": url("colour-white"), "Variant Weight Unit": "g",
    } for c in COLOURS for s in SIZES]
    tags = "warrior, japanese, kanji, oversized, new, unisex, front-print, embroidered, dragon, noboriryu, white, new-drop"
    out = []
    for i in range(max(len(variants), len(images))):
        row = {"Handle": HANDLE}
        if i == 0:
            row.update({
                "Title": f"{NAME} {KANJI} Oversized T-Shirt", "Body (HTML)": body(), "Vendor": "HAIKUFIT",
                "Type": "Oversized T-Shirt", "Tags": tags, "Published": "FALSE",
                "SEO Title": f"{NAME} {KANJI} Rising Dragon Oversized T-Shirt | HAIKUFIT",
                "SEO Description": (f"{NAME} ({KANJI}): the rising dragon, a Japanese symbol of rising fortune and courage. "
                                    "Hand-drawn dragon print, embroidered sakura sleeve, heavyweight oversized cotton. COD available.")[:320],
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
    ap.add_argument("--out", default=os.path.join(os.path.dirname(__file__), "..", "products-nobori-ryu.csv"))
    a = ap.parse_args()
    data = rows(REPO_RAW.format(branch=a.branch))
    with open(a.out, "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=FIELDS)
        w.writeheader()
        w.writerows(data)
    print(f"{HANDLE}: {sum(1 for r in data if r.get('Option1 Value'))} variants, {len(IMAGES)} images -> {os.path.normpath(a.out)}")


if __name__ == "__main__":
    main()
