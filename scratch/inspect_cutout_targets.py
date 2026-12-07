import cv2
import numpy as np
from PIL import Image

targets = [
    ('goat_soap', 'image/Soap/11.png'),
    ('goat_soap_hd', 'image/Soap/11.1.png'),
    ('kojic_cream', 'image/Cream/Greenlake Skin Brightening Cream Spa Display_01.png'),
    ('kumkumadi', 'image/Serum Collection/4.png'),
    ('rice_shampoo', 'image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.png'),
    ('hair_dye', 'image/hairdye/Greenhido Herbal Hair Dye Pouch.png'),
    ('lip_balm', 'image/Lip Balm/2.png'),
    ('lip_balm_hd', 'image/Lip Balm/2.1.png')
]

for tag, path in targets:
    im = cv2.imread(path)
    if im is None:
        print(f"Error reading {path}")
        continue
    h, w = im.shape[:2]
    # Check corner pixels
    tl = im[5, 5].tolist()
    tr = im[5, w-5].tolist()
    bl = im[h-5, 5].tolist()
    br = im[h-5, w-5].tolist()
    print(f"[{tag}] {w}x{h} | Corners: TL={tl}, TR={tr}, BL={bl}, BR={br}")
