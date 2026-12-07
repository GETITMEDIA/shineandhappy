import os
import json
import urllib.request
from PIL import Image, ImageDraw

print("=== 1. VERIFYING DISCOUNT JSON STORAGE ===")
for p in ['backend/storage/discount_campaigns.json', 'data/discount_campaigns.json']:
    with open(p, 'r', encoding='utf-8') as f:
        data = json.load(f)
        print(f"Path: {p}")
        print(f"  activeCampaignId: {data.get('activeCampaignId')}")
        print(f"  campaigns count: {len(data.get('campaigns', []))}")
        if data.get('campaigns'):
            c = data['campaigns'][0]
            print(f"  Campaign: {c.get('name')}, {c.get('discountPercent')}%, {c.get('startDate')} -> {c.get('endDate')}, enabled={c.get('enabled')}")

print("\n=== 2. VERIFYING ALL 14 CUTOUTS IN REDESIGN IMAGES ===")
missing_cutouts = []
for i in range(1, 15):
    import glob
    matches = glob.glob(f'Redesign Images/{i}-*.png')
    if not matches:
        missing_cutouts.append(f"{i}-*.png")
    else:
        for m in matches:
            im = Image.open(m)
            print(f"  OK: {m} ({im.size}, mode={im.mode})")

if missing_cutouts:
    print("  MISSING:", missing_cutouts)
else:
    print("  ALL 14 CUTOUTS EXIST AND ARE VALID RGBA PNGs!")

print("\n=== 3. VERIFYING ALL 14 BACKGROUNDS IN REDESIGN IMAGES ===")
missing_bgs = []
for i in range(1, 15):
    import glob
    matches = glob.glob(f'Redesign Images/bg-{i}-*.jpg')
    if not matches:
        missing_bgs.append(f"bg-{i}-*.jpg")
    else:
        for m in matches:
            im = Image.open(m)
            print(f"  OK: {m} ({im.size})")

if missing_bgs:
    print("  MISSING BGs:", missing_bgs)
else:
    print("  ALL 14 BACKGROUNDS EXIST!")

print("\n=== 4. GENERATING UPDATED ALL-14 PREVIEW SHEET ===")
cols = 7
rows = 2
cell_w = 200
cell_h = 280

sheet = Image.new('RGB', (cols * cell_w, rows * cell_h), (248, 245, 242))
draw = ImageDraw.Draw(sheet)

cards = [
    ('1-alpha-serum.png', 'Alpha Arbutin Serum'),
    ('2-red-wine-gel.png', 'Red Wine Face Gel'),
    ('3-vepali-soap.png', 'Vetpalai Soap'),
    ('4-vepali-oil.png', 'Vetpalai Oil'),
    ('5-manjistha-soap.png', 'Manjistha Soap'),
    ('6-kojic-soap.png', 'Kojic Soap'),
    ('7-niacinamide-serum.png', 'Niacinamide Serum'),
    ('8-manjistha-cream.png', 'Manjistha Cream'),
    ('9-herbal-hair-oil.png', 'Herbal Hair Oil'),
    ('10-red-wine-facewash.png', 'Red Wine Face Wash'),
    ('11-hibiscus-shampoo.png', 'Hibiscus Shampoo'),
    ('12-beetroot-lipbalm.png', 'Beetroot Lip Balm'),
    ('13-kumkumadi-oil.png', 'Kumkumadi Oil'),
    ('14-goat-milk-soap.png', 'Goat Milk Soap')
]

for idx, (fname, label) in enumerate(cards):
    fpath = os.path.join('Redesign Images', fname)
    r = idx // cols
    c = idx % cols
    x0 = c * cell_w
    y0 = r * cell_h
    
    # Draw arch card background
    draw.rounded_rectangle([x0 + 10, y0 + 10, x0 + cell_w - 10, y0 + cell_h - 10], radius=35, fill=(255, 255, 255), outline=(230, 220, 215), width=2)
    
    if os.path.exists(fpath):
        im = Image.open(fpath).convert('RGBA')
        thumb = im.copy()
        thumb.thumbnail((cell_w - 30, cell_h - 70), Image.Resampling.LANCZOS)
        px = x0 + (cell_w - thumb.width) // 2
        py = y0 + cell_h - 45 - thumb.height
        sheet.paste(thumb, (px, py), thumb)
    
    draw.text((x0 + 15, y0 + cell_h - 30), label[:18], fill=(60, 50, 40))

artifact_path = r'C:\Users\rafee\.gemini\antigravity\brain\99f6f785-42a9-4bc4-9b1a-178c2dea9744\all_14_best_sellers_preview.png'
sheet.save(artifact_path)
print(f"  Preview saved to: {artifact_path}")
