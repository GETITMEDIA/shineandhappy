import re

with open('js/app.js', 'r', encoding='utf-8') as f:
    text = f.read()

# Load all products from backend storage or js/app.js
# Let's inspect backend/storage/products.json if it exists
import json, os
if os.path.exists('backend/storage/products.json'):
    with open('backend/storage/products.json', 'r', encoding='utf-8') as f:
        prods = json.load(f)
        print("Backend storage products count:", len(prods))
        bs_ids = ['serum-alpha-arbutin', 'facegel-red-wine', 'soap-herbal-veppalai', 'oil-herbal-veppalai', 'soap-manjistha', 'soap-kojic', 'serum-niacinamide', 'cream-manjistha-day', 'oil-herbal-hair', 'facewash-red-wine', 'shampoo-hibiscus', 'lipbalm-beetroot', 'serum-kumkumadi-oil', 'soap-goat-milk']
        for p in prods:
            if p.get('id') in bs_ids:
                print(f"ID: {p.get('id')}, Name: {p.get('name')}, cartPrice: {p.get('cartPrice')}, salePrice: {p.get('salePrice')}, mrp: {p.get('mrp') or p.get('regularPrice')}")
