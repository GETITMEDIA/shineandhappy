import cv2
import numpy as np
from PIL import Image

sources = [
    ('hair-oil', 'image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.png'),
    ('facewash', 'image/Face Wash Gel/Red Wine Face Wash Gel Advertisement_02.png'),
    ('shampoo', 'image/Shampoo Collection/Hibiscus Shampoo Botanical Display_04.png'),
    ('lipbalm', 'image/Lip Balm/2.png'),
    ('kumkumadi', 'image/Serum Collection/4.png'),
    ('soap', 'image/Soap/13.png')
]

for tag, p in sources:
    im = cv2.imread(p)
    h, w = im.shape[:2]
    # Check 4 corners
    tl = im[10, 10].tolist()
    tr = im[10, w-10].tolist()
    bl = im[h-10, 10].tolist()
    br = im[h-10, w-10].tolist()
    center = im[h//2, w//2].tolist()
    print(f"[{tag}] {w}x{h}: TL={tl}, TR={tr}, BL={bl}, BR={br}, Center={center}")
