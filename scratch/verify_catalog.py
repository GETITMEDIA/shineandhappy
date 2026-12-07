with open('js/catalog-data.js', 'r', encoding='utf-8') as f:
    text = f.read()

ids = [
  'serum-alpha-arbutin', 'facegel-red-wine', 'soap-herbal-veppalai', 'oil-herbal-veppalai',
  'soap-manjistha', 'soap-kojic', 'serum-niacinamide', 'cream-manjistha-day',
  'soap-goat-milk-saffron', 'cream-kojic-night', 'serum-kumkumadi-oil', 'shampoo-rice-milk',
  'hair-natural-dye', 'lipbalm-beetroot'
]

for idx, pid in enumerate(ids):
    status = "FOUND" if pid in text else "MISSING"
    print(f"{idx+1}. {pid}: {status}")
