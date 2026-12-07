import re, json

with open('js/app.js', 'r', encoding='utf-8') as f:
    text = f.read()

# Check each ID in SHINE_PRODUCTS
bs_ids = [
    'serum-alpha-arbutin', 'facegel-red-wine', 'soap-herbal-veppalai', 'oil-herbal-veppalai',
    'soap-manjistha', 'soap-kojic', 'serum-niacinamide', 'cream-manjistha-day',
    'soap-goat-milk-saffron', 'cream-kojic-night', 'serum-kumkumadi-oil',
    'shampoo-rice-milk', 'hair-natural-dye', 'lipbalm-beetroot'
]

for bid in bs_ids:
    m = re.search(r"id:\s*'" + re.escape(bid) + r"'.*?name:\s*'([^']+)'", text, re.DOTALL)
    if m:
        print(f"SHINE_PRODUCTS [{bid}]: {m.group(1)}")
    else:
        print(f"SHINE_PRODUCTS [{bid}]: NOT FOUND IN app.js!")
