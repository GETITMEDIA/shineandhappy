import cv2
import numpy as np

images = [
    ('hair_oil', 'image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.png'),
    ('facewash', 'image/Face Wash Gel/Red Wine Face Wash Gel Advertisement_02.png'),
    ('shampoo', 'image/Shampoo Collection/Hibiscus Shampoo Botanical Display_04.png'),
    ('lipbalm_small', 'image/Lip Balm/2.png'),
    ('lipbalm_large', 'image/Lip Balm/2.1.png'),
    ('kumkumadi', 'image/Serum Collection/4.png'),
    ('soap_small', 'image/Soap/13.png'),
    ('soap_large', 'image/Soap/13.1.png')
]

for tag, path in images:
    im = cv2.imread(path)
    if im is None:
        print("Missing:", path)
        continue
    h, w = im.shape[:2]
    print(f"\n--- {tag} ({w}x{h}) ---")
    # Sample slices across the center vertical line
    center_col = im[:, w//2]
    # Check top 10%, 25%, 50%, 75%, 90%
    for pct in [5, 15, 25, 40, 50, 60, 75, 85, 95]:
        y = int(h * pct / 100)
        print(f"y={pct}%: BGR={center_col[y].tolist()}")
