import cv2
import numpy as np
from PIL import Image

def analyze(path, name):
    im = cv2.imread(path)
    if im is None:
        print("Cannot read", path)
        return
    h, w = im.shape[:2]
    print(f"\n=== {name} ({w}x{h}) ===")
    # Find bounding box of foreground
    gray = cv2.cvtColor(im, cv2.COLOR_BGR2GRAY)
    # Check edges
    edges = cv2.Canny(gray, 30, 100)
    nz_y, nz_x = np.nonzero(edges)
    if len(nz_x) > 0:
        print(f"Edges range X: {np.min(nz_x)} - {np.max(nz_x)} ({np.min(nz_x)/w:.2f} - {np.max(nz_x)/w:.2f})")
        print(f"Edges range Y: {np.min(nz_y)} - {np.max(nz_y)} ({np.min(nz_y)/h:.2f} - {np.max(nz_y)/h:.2f})")

analyze('image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.png', 'Hair Oil')
analyze('image/Face Wash Gel/Red Wine Face Wash Gel Advertisement_02.png', 'Face Wash')
analyze('image/Shampoo Collection/Hibiscus Shampoo Botanical Display_04.png', 'Hibiscus Shampoo')
analyze('image/Lip Balm/2.png', 'Lip Balm 2')
analyze('image/Serum Collection/4.png', 'Kumkumadi 4')
analyze('image/Soap/13.png', 'Goat Milk Soap 13')
