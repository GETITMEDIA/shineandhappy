import json

for filepath in ['backend/storage/products.json', 'data/products.json']:
    with open(filepath, 'r', encoding='utf-8') as f:
        prods = json.load(f)
    orig_len = len(prods)
    filtered = [p for p in prods if p.get('id') != 'prod-skin-brightening-cream-kojic-with-papaya--0e46']
    new_len = len(filtered)
    with open(filepath, 'w', encoding='utf-8') as f:
        json.dump(filtered, f, indent=2, ensure_ascii=False)
    print(f"{filepath}: removed {orig_len - new_len} items (was {orig_len}, now {new_len})")
