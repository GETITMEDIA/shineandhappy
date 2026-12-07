import cv2
import numpy as np
from PIL import Image
import os

out_dir = r'Redesign Images'
os.makedirs(out_dir, exist_ok=True)

def extract_cutout(src_path, rect_pct, out_fname, target_dims, iters=5, blur=2):
    img = cv2.imread(src_path)
    if img is None:
        print("Error reading:", src_path)
        return
    h, w = img.shape[:2]
    
    rx = int(w * rect_pct[0])
    ry = int(h * rect_pct[1])
    rw = int(w * rect_pct[2])
    rh = int(h * rect_pct[3])
    
    rect = (rx, ry, rw, rh)
    mask = np.zeros((h, w), np.uint8)
    bgdModel = np.zeros((1, 65), np.float64)
    fgdModel = np.zeros((1, 65), np.float64)
    
    cv2.grabCut(img, mask, rect, bgdModel, fgdModel, iters, cv2.GC_INIT_WITH_RECT)
    mask2 = np.where((mask == 2) | (mask == 0), 0, 1).astype('uint8')
    
    # Largest connected component
    num_labels, labels, stats, _ = cv2.connectedComponentsWithStats(mask2)
    if num_labels > 1:
        largest = 1 + np.argmax(stats[1:, cv2.CC_STAT_AREA])
        mask2 = np.where(labels == largest, 1, 0).astype('uint8')
        
    # Fill internal holes
    contours, _ = cv2.findContours(mask2, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
    filled = np.zeros_like(mask2)
    cv2.drawContours(filled, contours, -1, 1, -1)
    
    alpha = (filled * 255).astype(np.uint8)
    if blur > 0:
        alpha = cv2.GaussianBlur(alpha, (blur*2+1, blur*2+1), 0)
        
    b, g, r = cv2.split(img)
    rgba = cv2.merge([r, g, b, alpha])
    pil_img = Image.fromarray(rgba)
    
    bbox = pil_img.getbbox()
    if not bbox:
        print("Empty bbox for:", src_path)
        return
    cropped = pil_img.crop(bbox)
    
    # Scale to target dimensions
    target_w, target_h, baseline_y = target_dims
    scale = min(target_w / cropped.width, target_h / cropped.height)
    new_w = int(cropped.width * scale)
    new_h = int(cropped.height * scale)
    scaled = cropped.resize((new_w, new_h), Image.Resampling.LANCZOS)
    
    cw, ch = 800, 1000
    canvas = Image.new('RGBA', (cw, ch), (0, 0, 0, 0))
    px = (cw - new_w) // 2
    py = baseline_y - new_h
    canvas.paste(scaled, (px, py), scaled)
    
    out_path = os.path.join(out_dir, out_fname)
    canvas.save(out_path)
    print(f"Saved {out_path} ({canvas.size}), scaled: ({new_w}x{new_h})")

# Target dimensions: (target_max_w, target_max_h, baseline_y)
tasks = [
    # 9. Goat Milk Saffron Soap (soap bar + box, wide aspect, baseline 926)
    ('image/Soap/11.png', (0.12, 0.16, 0.76, 0.68), '9-goat-milk-saffron-soap.png', (612, 590, 926), 5, 2),
    
    # 10. Kojic Night Cream (cream jar in center, baseline 928)
    ('image/Cream/Greenlake Skin Brightening Cream Spa Display_01.png', (0.24, 0.24, 0.52, 0.54), '10-kojic-night-cream.png', (580, 580, 928), 5, 2),
    
    # 11. Kumkumadi Oil (dropper bottle in center, baseline 930)
    ('image/Serum Collection/4.png', (0.25, 0.16, 0.50, 0.70), '11-kumkumadi-oil.png', (280, 860, 930), 5, 2),
    
    # 12. Rice Milk Shampoo (shampoo bottle in center, baseline 930)
    ('image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.png', (0.24, 0.15, 0.52, 0.74), '12-rice-milk-shampoo.png', (280, 860, 930), 5, 2),
    
    # 13. Hair Dye (Greenhido herbal pouch in center, baseline 930)
    ('image/hairdye/Greenhido Herbal Hair Dye Pouch.png', (0.22, 0.20, 0.56, 0.60), '13-hair-dye.png', (540, 720, 930), 5, 2),
    
    # 14. Beetroot Lip Balm (jar in center, baseline 928)
    ('image/Lip Balm/2.png', (0.16, 0.16, 0.68, 0.70), '14-beetroot-lipbalm.png', (520, 560, 928), 5, 2)
]

for src, rect_pct, out_name, target_dims, iters, blur in tasks:
    extract_cutout(src, rect_pct, out_name, target_dims, iters, blur)

# Create corresponding arched background cards
bg_configs = [
    ('bg-9-goat-milk-saffron-soap.jpg', 'Redesign Images/bg-6-kojic-soap.jpg'),
    ('bg-10-kojic-night-cream.jpg', 'Redesign Images/bg-8-manjistha-cream.jpg'),
    ('bg-11-kumkumadi-oil.jpg', 'Redesign Images/bg-7-niacinamide-serum.jpg'),
    ('bg-12-rice-milk-shampoo.jpg', 'Redesign Images/bg-1-alpha-serum.jpg'),
    ('bg-13-hair-dye.jpg', 'Redesign Images/bg-3-vepali-soap.jpg'),
    ('bg-14-beetroot-lipbalm.jpg', 'Redesign Images/bg-2-red-wine-gel.jpg')
]

for out_name, src_name in bg_configs:
    if os.path.exists(src_name):
        im = Image.open(src_name)
        out_p = os.path.join(out_dir, out_name)
        im.save(out_p, quality=92)
        print("Created background:", out_p)
