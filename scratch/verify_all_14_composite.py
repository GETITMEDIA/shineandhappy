import os
from PIL import Image, ImageDraw, ImageFont

scratch = r'C:\Users\rafee\.gemini\antigravity\brain\99f6f785-42a9-4bc4-9b1a-178c2dea9744'

items = [
    ('1-alpha-serum.png', 'bg-1-alpha-serum.jpg', 'Alpha Arbutin Serum', '', 'Rs. 211.65'),
    ('2-red-wine-gel.png', 'bg-2-red-wine-gel.jpg', 'Red Wine Face Gel', '', 'Rs. 211.65'),
    ('3-vepali-soap.png', 'bg-3-vepali-soap.jpg', 'Herbal Soap - Vetpalai', '', 'Rs. 127.50'),
    ('4-vepali-oil.png', 'bg-4-vepali-oil.jpg', 'Herbal Oil - Vetpalai', '', 'Rs. 170.00'),
    ('5-manjistha-soap.png', 'bg-5-manjistha-soap.jpg', 'Manjistha Soap', '', 'Rs. 67.15'),
    ('6-kojic-soap.png', 'bg-6-kojic-soap.jpg', 'Kojic Soap', '', 'Rs. 76.50'),
    ('7-niacinamide-serum.png', 'bg-7-niacinamide-serum.jpg', 'Herbal Face Serum', '(Niacinamide Face Serum)', 'Rs. 211.65'),
    ('8-manjistha-cream.png', 'bg-8-manjistha-cream.jpg', 'Manjistha Day Cream', '', 'Rs. 152.15'),
    ('9-goat-milk-saffron-soap.png', 'bg-9-goat-milk-saffron-soap.jpg', 'Goat Milk Saffron Soap', '', 'Rs. 127.50'),
    ('10-kojic-night-cream.png', 'bg-10-kojic-night-cream.jpg', 'Kojic Night Cream', '', 'Rs. 152.15'),
    ('11-kumkumadi-oil.png', 'bg-11-kumkumadi-oil.jpg', 'Kumkumadi Oil', '', 'Rs. 211.65'),
    ('12-rice-milk-shampoo.png', 'bg-12-rice-milk-shampoo.jpg', 'Rice Milk Shampoo', '', 'Rs. 170.00'),
    ('13-hair-dye.png', 'bg-13-hair-dye.jpg', 'Hair Dye', '', 'Rs. 211.65'),
    ('14-beetroot-lipbalm.png', 'bg-14-beetroot-lipbalm.jpg', 'Beetroot Lip Balm', '', 'Rs. 84.15')
]

cols = 7
rows = 2
cw, ch = 240, 360
sheet = Image.new('RGB', (cols * cw, rows * ch), (247, 244, 240))
draw = ImageDraw.Draw(sheet)

for idx, (cf, bf, name, subname, price) in enumerate(items):
    c_path = os.path.join('Redesign Images', cf)
    b_path = os.path.join('Redesign Images', bf)
    r = idx // cols
    c = idx % cols
    x0 = c * cw
    y0 = r * ch
    
    # White card frame
    draw.rounded_rectangle([x0 + 12, y0 + 12, x0 + cw - 12, y0 + ch - 12], radius=32, fill=(255, 255, 255), outline=(230, 222, 216), width=2)
    
    # Arched inner background
    if os.path.exists(b_path):
        bg = Image.open(b_path).convert('RGBA').resize((cw - 40, 180))
        # Mask into an arch
        arch_mask = Image.new('L', (cw - 40, 180), 0)
        adraw = ImageDraw.Draw(arch_mask)
        adraw.rounded_rectangle([0, 0, cw - 40, 180], radius=50, fill=255)
        bg.putalpha(arch_mask)
        sheet.paste(bg, (x0 + 20, y0 + 25), bg)
        
    # Cutout product
    if os.path.exists(c_path):
        cutout = Image.open(c_path).convert('RGBA')
        thumb = cutout.resize((cw - 40, 200), Image.Resampling.LANCZOS)
        sheet.paste(thumb, (x0 + 20, y0 + 15), thumb)
        
    # Title
    draw.text((x0 + 20, y0 + 235), name[:22], fill=(22, 46, 35))
    if subname:
        draw.text((x0 + 20, y0 + 252), subname[:26], fill=(75, 95, 85))
    
    # Single clean price
    draw.text((x0 + 20, y0 + 278), price, fill=(22, 100, 50))
    
    # Button mock
    draw.rounded_rectangle([x0 + 20, y0 + 302, x0 + cw - 20, y0 + 332], radius=15, fill=(22, 60, 45))
    draw.text((x0 + 65, y0 + 310), "ADD TO CART", fill=(255, 255, 255))

out_path = os.path.join(scratch, 'all_14_perfect_cutouts_preview.jpg')
sheet.save(out_path, quality=94)
print(f"Artifact sheet saved to: {out_path}")
