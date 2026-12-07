import os
from PIL import Image, ImageDraw, ImageFont

out_dir = 'Redesign Images'
scratch = r'C:\Users\rafee\.gemini\antigravity\brain\99f6f785-42a9-4bc4-9b1a-178c2dea9744'

final_14 = [
    ('1-alpha-serum.png', 'Alpha Arbutin Serum', '', 249),
    ('2-red-wine-gel.png', 'Red Wine Face Gel', '', 249),
    ('3-vepali-soap.png', 'Herbal Soap – Vetpalai', '', 150),
    ('4-vepali-oil.png', 'Herbal Oil – Vetpalai', '', 200),
    ('5-manjistha-soap.png', 'Manjistha Soap', '', 79),
    ('6-kojic-soap.png', 'Kojic Soap', '', 90),
    ('7-niacinamide-serum.png', 'Herbal Face Serum', '(Niacinamide Face Serum)', 249),
    ('8-manjistha-cream.png', 'Manjistha Day Cream', '', 179),
    ('9-goat-milk-saffron-soap.png', 'Goat Milk Saffron Soap', '', 150),
    ('10-kojic-night-cream.png', 'Kojic Night Cream', '', 179),
    ('11-kumkumadi-oil.png', 'Kumkumadi Oil', '', 249),
    ('12-rice-milk-shampoo.png', 'Rice Milk Shampoo', '', 200),
    ('13-hair-dye.png', 'Hair Dye', '', 249),
    ('14-beetroot-lipbalm.png', 'Beetroot Lip Balm', '', 99)
]

print("=== CHECKING CUTOUTS ===")
for fname, name, subname, price in final_14:
    fpath = os.path.join(out_dir, fname)
    if not os.path.exists(fpath):
        print(f"MISSING: {fpath}")
    else:
        im = Image.open(fpath)
        bbox = im.getbbox()
        w = bbox[2] - bbox[0] if bbox else 0
        h = bbox[3] - bbox[1] if bbox else 0
        disc_price = round(price * 0.85, 2)
        print(f"OK: {fname:28s} | size: {im.size} | bbox w/h: {w}x{h} | Base: ₹{price} -> 15% OFF: ₹{disc_price}")

# Generate Contact Sheet
cols = 7
rows = 2
cell_w = 220
cell_h = 320

sheet = Image.new('RGB', (cols * cell_w, rows * cell_h), (247, 244, 240))
draw = ImageDraw.Draw(sheet)

for idx, (fname, name, subname, price) in enumerate(final_14):
    fpath = os.path.join(out_dir, fname)
    r = idx // cols
    c = idx % cols
    x0 = c * cell_w
    y0 = r * cell_h
    
    # Draw arch card background
    draw.rounded_rectangle([x0 + 10, y0 + 10, x0 + cell_w - 10, y0 + cell_h - 10], radius=32, fill=(255, 255, 255), outline=(225, 218, 212), width=2)
    
    # Paste cutout
    if os.path.exists(fpath):
        im = Image.open(fpath).convert('RGBA')
        thumb = im.copy()
        thumb.thumbnail((cell_w - 36, cell_h - 110), Image.Resampling.LANCZOS)
        px = x0 + (cell_w - thumb.width) // 2
        py = y0 + cell_h - 90 - thumb.height
        sheet.paste(thumb, (px, py), thumb)
    
    # 15% OFF badge
    draw.rounded_rectangle([x0 + cell_w - 75, y0 + 16, x0 + cell_w - 16, y0 + 36], radius=8, fill=(196, 142, 60))
    draw.text((x0 + cell_w - 70, y0 + 19), "15% OFF", fill=(255, 255, 255))
    
    # Text
    clean_name = name.encode('ascii', 'replace').decode('ascii')
    clean_subname = subname.encode('ascii', 'replace').decode('ascii')
    draw.text((x0 + 14, y0 + cell_h - 78), clean_name[:22], fill=(22, 46, 35))
    if subname:
        draw.text((x0 + 14, y0 + cell_h - 62), clean_subname[:26], fill=(85, 107, 96))
        
    disc_price = round(price * 0.85, 2)
    price_str = f"Rs.{disc_price:.2f} (was Rs.{price})"
    draw.text((x0 + 14, y0 + cell_h - 42), price_str, fill=(40, 110, 60))

preview_artifact = os.path.join(scratch, 'final_14_best_sellers_verified.png')
sheet.save(preview_artifact)
print(f"\nPreview saved to: {preview_artifact}")
