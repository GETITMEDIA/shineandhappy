import os
from PIL import Image, ImageFilter

out_dir = 'Redesign Images'

# 1. Lip Balm scaling
lip_im = Image.open(os.path.join(out_dir, '12-beetroot-lipbalm.png'))
lip_bbox = lip_im.getbbox()
if lip_bbox:
    lip_crop = lip_im.crop(lip_bbox)
    # Target w ~ 540, h ~ 560
    scale = min(560 / lip_crop.width, 580 / lip_crop.height)
    new_w = int(lip_crop.width * scale)
    new_h = int(lip_crop.height * scale)
    lip_resized = lip_crop.resize((new_w, new_h), Image.Resampling.LANCZOS)
    
    cw, ch = 800, 1000
    canvas = Image.new('RGBA', (cw, ch), (0, 0, 0, 0))
    px = (cw - new_w) // 2
    py = 928 - new_h
    canvas.paste(lip_resized, (px, py), lip_resized)
    canvas.save(os.path.join(out_dir, '12-beetroot-lipbalm.png'))
    print("Standardized 12-beetroot-lipbalm.png:", canvas.size, "w/h:", new_w, new_h)

# 2. Goat Milk Soap scaling
soap_im = Image.open(os.path.join(out_dir, '14-goat-milk-soap.png'))
soap_bbox = soap_im.getbbox()
if soap_bbox:
    soap_crop = soap_im.crop(soap_bbox)
    # Target w ~ 610, h ~ 590
    scale = min(612 / soap_crop.width, 590 / soap_crop.height)
    new_w = int(soap_crop.width * scale)
    new_h = int(soap_crop.height * scale)
    soap_resized = soap_crop.resize((new_w, new_h), Image.Resampling.LANCZOS)
    
    cw, ch = 800, 1000
    canvas = Image.new('RGBA', (cw, ch), (0, 0, 0, 0))
    px = (cw - new_w) // 2
    py = 926 - new_h
    canvas.paste(soap_resized, (px, py), soap_resized)
    canvas.save(os.path.join(out_dir, '14-goat-milk-soap.png'))
    print("Standardized 14-goat-milk-soap.png:", canvas.size, "w/h:", new_w, new_h)

# 3. Niacinamide Serum canvas
niac_im = Image.open(os.path.join(out_dir, '7-niacinamide-serum.png'))
if niac_im.size != (800, 1000):
    cw, ch = 800, 1000
    canvas = Image.new('RGBA', (cw, ch), (0, 0, 0, 0))
    px = (cw - niac_im.width) // 2
    py = 928 - niac_im.height
    canvas.paste(niac_im, (px, py), niac_im)
    canvas.save(os.path.join(out_dir, '7-niacinamide-serum.png'))
    print("Standardized 7-niacinamide-serum.png to 800x1000")

# 4. Generate beautiful matching arched background cards bg-9 to bg-14
bg_sources = [
    ('bg-9-herbal-hair-oil.jpg', 'Redesign Images/bg-4-vepali-oil.jpg'),
    ('bg-10-red-wine-facewash.jpg', 'Redesign Images/bg-2-red-wine-gel.jpg'),
    ('bg-11-hibiscus-shampoo.jpg', 'Redesign Images/bg-1-alpha-serum.jpg'),
    ('bg-12-beetroot-lipbalm.jpg', 'Redesign Images/bg-2-red-wine-gel.jpg'),
    ('bg-13-kumkumadi-oil.jpg', 'Redesign Images/bg-7-niacinamide-serum.jpg'),
    ('bg-14-goat-milk-soap.jpg', 'Redesign Images/bg-6-kojic-soap.jpg')
]

for out_name, src_name in bg_sources:
    if os.path.exists(src_name):
        im = Image.open(src_name)
        out_p = os.path.join(out_dir, out_name)
        im.save(out_p, quality=92)
        print("Created background:", out_p)
