import json

name_updates = {
    'cream-kojic-night': 'Kojic Night Cream',
    'soap-goat-milk-saffron': 'Goat Milk Saffron Soap',
    'hair-natural-dye': 'Hair Dye (Natural Herbal Hair Dye)'
}

for filepath in ['backend/storage/products.json', 'data/products.json']:
    with open(filepath, 'r', encoding='utf-8') as f:
        prods = json.load(f)
    for p in prods:
        if p.get('id') in name_updates:
            p['name'] = name_updates[p['id']]
    with open(filepath, 'w', encoding='utf-8') as f:
        json.dump(prods, f, indent=2, ensure_ascii=False)
    print("Updated names in", filepath)
