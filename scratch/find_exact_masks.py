import cv2
import numpy as np
from PIL import Image

# 1. Soap 11 (330x440)
im_soap = cv2.imread('image/Soap/11.png')
sh, sw = im_soap.shape[:2]
# In Soap 11, the background is light gradient. 
# Let's inspect where the soap bar and box boundaries are in pixels:
# Soap bar: top edge, left edge, right edge
# Soap box: left edge, right edge, bottom edge
print(f"Soap 11 size: {sw}x{sh}")

# 2. Kojic Cream (1254x1254)
im_cream = cv2.imread('image/Cream/Greenlake Skin Brightening Cream Spa Display_01.png')
ch, cw = im_cream.shape[:2]
print(f"Kojic Cream size: {cw}x{ch}")

# 3. Kumkumadi (1086x1448)
im_kum = cv2.imread('image/Serum Collection/4.png')
kh, kw = im_kum.shape[:2]
print(f"Kumkumadi size: {kw}x{kh}")

# 4. Rice Shampoo (1024x1536)
im_shamp = cv2.imread('image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.png')
rh, rw = im_shamp.shape[:2]
print(f"Rice Shampoo size: {rw}x{rh}")

# 5. Hair Dye (1254x1254)
im_dye = cv2.imread('image/hairdye/Greenhido Herbal Hair Dye Pouch.png')
dh, dw = im_dye.shape[:2]
print(f"Hair Dye size: {dw}x{dh}")

# 6. Lip Balm (330x440)
im_lip = cv2.imread('image/Lip Balm/2.png')
lh, lw = im_lip.shape[:2]
print(f"Lip Balm size: {lw}x{lh}")
