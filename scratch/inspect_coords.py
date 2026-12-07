import cv2
import numpy as np
from PIL import Image

# 1. Soap 11 (330x440)
# Let's inspect where the soap bar and box are
im_soap = Image.open('image/Soap/11.png')
w, h = im_soap.size
print("Soap 11 size:", w, h)

# 2. Kojic Cream (1254x1254)
im_cream = Image.open('image/Cream/Greenlake Skin Brightening Cream Spa Display_01.png')
w, h = im_cream.size
print("Kojic Cream size:", w, h)

# 3. Kumkumadi (1086x1448)
im_kum = Image.open('image/Serum Collection/4.png')
w, h = im_kum.size
print("Kumkumadi size:", w, h)

# 4. Rice Shampoo (1024x1536)
im_shamp = Image.open('image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.png')
w, h = im_shamp.size
print("Rice Shampoo size:", w, h)

# 5. Hair Dye (1254x1254)
im_dye = Image.open('image/hairdye/Greenhido Herbal Hair Dye Pouch.png')
w, h = im_dye.size
print("Hair Dye size:", w, h)

# 6. Lip Balm (330x440)
im_lip = Image.open('image/Lip Balm/2.png')
w, h = im_lip.size
print("Lip Balm size:", w, h)
