import json

with open('backend/storage/products.json', 'r', encoding='utf-8') as f:
    products = json.load(f)

prod_map = {p['id']: p for p in products}

bs_list = [
    ('serum-alpha-arbutin', 'Alpha Arbutin Serum', 249),
    ('facegel-red-wine', 'Red Wine Face Gel', 249),
    ('soap-herbal-veppalai', 'Herbal Soap – Vetpalai', 150),
    ('oil-herbal-veppalai', 'Herbal Oil – Vetpalai', 200),
    ('soap-manjistha', 'Manjistha Soap', 79),
    ('soap-kojic', 'Kojic Soap', 90),
    ('serum-niacinamide', 'Herbal Face Serum (Niacinamide Face Serum)', 249),
    ('cream-manjistha-day', 'Manjistha Day Cream', 179),
    ('soap-goat-milk-saffron', 'Goat Milk Saffron Soap', 150),
    ('cream-kojic-night', 'Kojic Night Cream', 179),
    ('serum-kumkumadi-oil', 'Kumkumadi Oil', 249),
    ('shampoo-rice-milk', 'Rice Milk Shampoo', 200),
    ('hair-natural-dye', 'Hair Dye', 249),
    ('lipbalm-beetroot', 'Beetroot Lip Balm', 99)
]

print("=== CHECKING ALL 14 BEST SELLERS IN BACKEND STORAGE ===")
for pid, expected_name, expected_price in bs_list:
    if pid in prod_map:
        p = prod_map[pid]
        curr_name = p.get('name')
        curr_price = p.get('cartPrice') or p.get('salePrice')
        print(f"[{pid}] Found: Name='{curr_name}', Price=₹{curr_price}")
    else:
        print(f"[{pid}] NOT FOUND IN STORAGE!")
