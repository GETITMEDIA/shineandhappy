import json

with open('backend/storage/products.json', 'r', encoding='utf-8') as f:
    products = json.load(f)

print('Total backend products:', len(products))
search_terms = ['goat', 'saffron', 'night', 'cream', 'rice', 'shampoo', 'dye', 'papaya', 'kojic']
for p in products:
    name = p.get('name', '')
    id_ = p.get('id', '')
    for t in search_terms:
        if t in name.lower() or t in id_.lower():
            print(f"ID: {id_} | Name: {name} | Cat: {p.get('category')} | Price: {p.get('cartPrice') or p.get('salePrice')} | Img: {p.get('image') or p.get('frontImage')}")
            break
