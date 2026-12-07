import os
from PIL import Image

scratch = r'C:\Users\rafee\.gemini\antigravity\brain\99f6f785-42a9-4bc4-9b1a-178c2dea9744'

check_items = [
    ('9-goat-milk-saffron-soap.png', 'bg-9-goat-milk-saffron-soap.jpg', 'Goat Soap'),
    ('10-kojic-night-cream.png', 'bg-10-kojic-night-cream.jpg', 'Kojic Cream'),
    ('11-kumkumadi-oil.png', 'bg-11-kumkumadi-oil.jpg', 'Kumkumadi'),
    ('12-rice-milk-shampoo.png', 'bg-12-rice-milk-shampoo.jpg', 'Rice Shampoo'),
    ('13-hair-dye.png', 'bg-13-hair-dye.jpg', 'Hair Dye'),
    ('14-beetroot-lipbalm.png', 'bg-14-beetroot-lipbalm.jpg', 'Beetroot Balm')
]

sheet_w = 6 * 200
sheet_h = 280
sheet = Image.new('RGB', (sheet_w, sheet_h), (245, 240, 235))

for i, (cutout_f, bg_f, label) in enumerate(check_items):
    c_path = os.path.join('Redesign Images', cutout_f)
    b_path = os.path.join('Redesign Images', bg_f)
    
    bg = Image.open(b_path).convert('RGBA').resize((200, 280))
    cutout = Image.open(c_path).convert('RGBA').resize((200, 280), Image.Resampling.LANCZOS)
    
    comp = Image.alpha_composite(bg, cutout)
    sheet.paste(comp.convert('RGB'), (i * 200, 0))

out_prev = os.path.join(scratch, 'verified_last_6_cutouts_composite.jpg')
sheet.save(out_prev, quality=92)
print("Saved preview to:", out_prev)
