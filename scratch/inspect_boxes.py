import cv2
import numpy as np

items = [
    ('goat_soap', 'image/Soap/11.png'),
    ('kojic_cream', 'image/Cream/Greenlake Skin Brightening Cream Spa Display_01.png'),
    ('kumkumadi', 'image/Serum Collection/4.png'),
    ('rice_shampoo', 'image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.png'),
    ('hair_dye', 'image/hairdye/Greenhido Herbal Hair Dye Pouch.png'),
    ('lip_balm', 'image/Lip Balm/2.png')
]

for tag, path in items:
    im = cv2.imread(path)
    h, w = im.shape[:2]
    print(f"\n=== {tag} ({w}x{h}) ===")
    # vertical center line samples
    col = im[:, w//2]
    for p in range(10, 95, 10):
        y = int(h * p / 100)
        print(f"  y={p:2d}%: {col[y].tolist()}")
