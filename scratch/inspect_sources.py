import cv2
import numpy as np
from PIL import Image

sources = [
    ('9-herbal-hair-oil.png', 'image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.png'),
    ('10-red-wine-facewash.png', 'image/Face Wash Gel/Red Wine Face Wash Gel Advertisement_02.png'),
    ('11-hibiscus-shampoo.png', 'image/Shampoo Collection/Hibiscus Shampoo Botanical Display_04.png'),
    ('12-beetroot-lipbalm.png', 'image/Lip Balm/2.png'),
    ('13-kumkumadi-oil.png', 'image/Serum Collection/4.png'),
    ('14-goat-milk-soap.png', 'image/Soap/13.png')
]

for fname, path in sources:
    im = cv2.imread(path)
    if im is None:
        print(f"Error reading {path}")
        continue
    h, w = im.shape[:2]
    print(f"{fname}: {path} ({w}x{h})")
