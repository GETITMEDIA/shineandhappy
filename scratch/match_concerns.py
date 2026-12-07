import json

with open('data/products.json', 'r', encoding='utf-8') as f:
    products = json.load(f)

print(f"Total products: {len(products)}")
prod_map = {p['id']: p['name'] for p in products}

concerns_doc = {
    "1. Oil Control & Acne Care": [
        "Charcoal Soap", "Herbal Niacinamide Face Serum", "Anti-Acne Fresh Face Gel",
        "Charcoal Face Wash", "Lavender Toner"
    ],
    "2. Pigmentation, Dark Spots & Skin Brightening": [
        "Kojic Soap", "Lumi Soap", "Alpha Arbutin Serum", "Kumkumadi Oil",
        "Skin Brightening Face Pack", "Detan Pack", "Skin Brightening Cream",
        "Manjistha Face Wash", "Manjistha Fresh Face Gel"
    ],
    "3. Anti-Aging, Fine Lines & Wrinkles": [
        "Red Wine Soap", "Red Wine Serum", "Red Wine Fresh Face Gel",
        "Red Wine Face Wash", "Saffron Fresh Face Gel", "Manjistha Cream"
    ],
    "4. Dryness & Deep Moisturization": [
        "Goat Milk Soap", "Goat Milk with Manjistha Soap", "Goat Milk Saffron Soap",
        "Ceramide Face Moisturizer", "Papaya Body Lotion", "Aloe Vera Fresh Face Gel",
        "Aloe Vera Face Wash", "Rose Toner", "Lavender Toner"
    ],
    "5. Skin Allergies, Itching & Sensitive Care": [
        "Kuppaimeni & Neem Soap", "Pachai", "Potato Soap", "Avaram Poo",
        "Herbal Soap (Veppalai)", "Herbal Oil (Veppalai)", "Kuliyal Podi"
    ],
    "6. Tan Removal & Sun Protection": [
        "Manjistha Soap", "Goat Milk with Manjistha Soap", "Manjistha Cream",
        "Sun Screen", "Detan Pack"
    ],
    "7. Hair Fall, Hair Growth & Scalp Care": [
        "Herbal Hair Oil", "Herbal Oil (Veppalai)", "Hair Growth Serum",
        "Anti Frizz Hair Serum", "Bhringraj Shampoo", "Hibiscus Shampoo",
        "Rice Milk Shampoo", "Aloevera Shampoo"
    ],
    "8. Grey Coverage & Natural Hair Color": [
        "Hair Dye"
    ],
    "9. Lip Care": [
        "Strawberry Lip Balm", "Beetroot Lip Balm", "Vanilla Lip Balm"
    ]
}

print("\n--- MATCHING PRODUCTS ---")
for concern, items in concerns_doc.items():
    print(f"\n{concern}:")
    for item in items:
        matched = []
        for p in products:
            if item.lower() in p['name'].lower() or item.lower() in p['id'].lower():
                matched.append(f"{p['id']} ('{p['name']}')")
        if matched:
            print(f"  [OK] '{item}' -> {', '.join(matched)}")
        else:
            print(f"  [NOT FOUND] '{item}'")
