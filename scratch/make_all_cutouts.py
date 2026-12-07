import cv2
import numpy as np
from PIL import Image
import os

out_dir = r'Redesign Images'
os.makedirs(out_dir, exist_ok=True)

def process_product(src_path, rect_pct, out_fname, iterations=5, blur=3):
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
    
    cv2.grabCut(img, mask, rect, bgdModel, fgdModel, iterations, cv2.GC_INIT_WITH_RECT)
    mask2 = np.where((mask == 2) | (mask == 0), 0, 1).astype('uint8')
    
    # Keep only largest connected component inside rect
    num_labels, labels, stats, _ = cv2.connectedComponentsWithStats(mask2)
    if num_labels > 1:
        largest = 1 + np.argmax(stats[1:, cv2.CC_STAT_AREA])
        mask2 = np.where(labels == largest, 1, 0).astype('uint8')
        
    # Fill any holes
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
    
    # Standardize to 800x1000 canvas with bottom resting at y=930
    cw, ch = 800, 1000
    canvas = Image.new('RGBA', (cw, ch), (0, 0, 0, 0))
    cropped.thumbnail((680, 860), Image.Resampling.LANCZOS)
    px = (cw - cropped.width) // 2
    py = 930 - cropped.height
    canvas.paste(cropped, (px, py), cropped)
    
    out_path = os.path.join(out_dir, out_fname)
    canvas.save(out_path)
    print(f"Saved {out_path} ({canvas.size}), cropped size: {cropped.size}")

configs = [
    # 9. Herbal Hair Oil (Bottle is centered, x: 22% to 78%, y: 14% to 88%)
    ('image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.png', (0.24, 0.14, 0.52, 0.74), '9-herbal-hair-oil.png', 5, 2),
    
    # 10. Red Wine Face Wash (Bottle is centered, x: 26% to 74%, y: 22% to 88%)
    ('image/Face Wash Gel/Red Wine Face Wash Gel Advertisement_02.png', (0.26, 0.22, 0.48, 0.68), '10-red-wine-facewash.png', 5, 2),
    
    # 11. Hibiscus Shampoo (Bottle is centered, x: 24% to 76%, y: 15% to 88%)
    ('image/Shampoo Collection/Hibiscus Shampoo Botanical Display_04.png', (0.24, 0.15, 0.52, 0.74), '11-hibiscus-shampoo.png', 5, 2),
    
    # 12. Beetroot Lip Balm (Jar is centered, x: 18% to 82%, y: 18% to 85%)
    ('image/Lip Balm/2.png', (0.16, 0.16, 0.68, 0.70), '12-beetroot-lipbalm.png', 5, 2),
    
    # 13. Kumkumadi Oil (Dropper bottle is centered, x: 25% to 75%, y: 16% to 86%)
    ('image/Serum Collection/4.png', (0.25, 0.16, 0.50, 0.70), '13-kumkumadi-oil.png', 5, 2),
    
    # 14. Goat Milk Soap (Soap bar + box, x: 12% to 88%, y: 16% to 82%)
    ('image/Soap/13.png', (0.12, 0.16, 0.76, 0.68), '14-goat-milk-soap.png', 5, 2)
]

for src, rect_pct, out_name, iters, blur in configs:
    process_product(src, rect_pct, out_name, iters, blur)
