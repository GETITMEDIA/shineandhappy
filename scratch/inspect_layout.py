import cv2
from PIL import Image

# Let's inspect the bounding boxes and visual layout of the products
print("Inspecting images...")
for p in [
    'image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.png',
    'image/Face Wash Gel/Red Wine Face Wash Gel Advertisement_02.png',
    'image/Shampoo Collection/Hibiscus Shampoo Botanical Display_04.png',
    'image/Lip Balm/2.png',
    'image/Serum Collection/4.png',
    'image/Soap/13.png'
]:
    im = Image.open(p)
    print(p, "size:", im.size, "mode:", im.mode)
