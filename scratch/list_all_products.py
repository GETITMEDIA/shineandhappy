import json

with open('data/products.json', 'r', encoding='utf-8') as f:
    products = json.load(f)

for i, p in enumerate(products, 1):
    print(f"{i:2d}. id: {p['id']:<30} | name: {p['name']:<45} | cat: {p.get('categoryName','')}")
