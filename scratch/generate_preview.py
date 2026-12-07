from PIL import Image, ImageDraw, ImageFont
import os

scratch = r'C:\Users\rafee\.gemini\antigravity\brain\99f6f785-42a9-4bc4-9b1a-178c2dea9744'
preview_path = os.path.join(scratch, 'all_14_cutouts_preview.png')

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

# Create a 7x2 grid
cols = 7
rows = 2
cell_w = 200
cell_h = 280

sheet = Image.new('RGB', (cols * cell_w, rows * cell_h), (248, 245, 242))
draw = ImageDraw.Draw(sheet)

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
        # Paste centered horizontally, aligned to bottom of arch
        px = x0 + (cell_w - thumb.width) // 2
        py = y0 + cell_h - 45 - thumb.height
        sheet.paste(thumb, (px, py), thumb)
    
    # Text
    draw.text((x0 + 15, y0 + cell_h - 30), label[:18], fill=(60, 50, 40))

sheet.save(preview_path)
print("Preview sheet saved to:", preview_path)
