import cv2
import numpy as np
from PIL import Image

def test_grabcut(img_path, rect, out_path):
    img = cv2.imread(img_path)
    if img is None:
        print("Could not read:", img_path)
        return
    h, w = img.shape[:2]
    mask = np.zeros((h, w), np.uint8)
    bgdModel = np.zeros((1, 65), np.float64)
    fgdModel = np.zeros((1, 65), np.float64)
    
    cv2.grabCut(img, mask, rect, bgdModel, fgdModel, 5, cv2.GC_INIT_WITH_RECT)
    mask2 = np.where((mask == 2) | (mask == 0), 0, 1).astype('uint8')
    
    # Smooth edges
    alpha = (mask2 * 255).astype(np.uint8)
    alpha = cv2.GaussianBlur(alpha, (5, 5), 0)
    
    # Create RGBA
    b, g, r = cv2.split(img)
    rgba = cv2.merge([r, g, b, alpha])
    pil_img = Image.fromarray(rgba)
    
    # Trim to bounding box
    bbox = pil_img.getbbox()
    if bbox:
        cropped = pil_img.crop(bbox)
        # Place onto standard 800x1000 canvas
        cw, ch = 800, 1000
        canvas = Image.new('RGBA', (cw, ch), (0, 0, 0, 0))
        cropped.thumbnail((680, 860), Image.Resampling.LANCZOS)
        px = (cw - cropped.width) // 2
        py = 930 - cropped.height
        canvas.paste(cropped, (px, py), cropped)
        canvas.save(out_path)
        print("Saved:", out_path, "Size:", canvas.size)

# Test on Herbal Hair Oil
# Image is 1086x1448
# Let's see rect for Herbal Hair Oil bottle in Greenlake Herbal Hair Oil Botanical Showcase_01.png
h, w = 1448, 1086
rect = (int(w * 0.25), int(h * 0.15), int(w * 0.50), int(h * 0.75))
test_grabcut("image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.png", rect, "scratch/test_hair_oil.png")
