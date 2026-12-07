from PIL import Image
import os

check_list = [
    ('Soap 11', 'image/Soap/11.png'),
    ('Soap 11.1', 'image/Soap/11.1.png'),
    ('Kojic Cream', 'image/Cream/Greenlake Skin Brightening Cream Spa Display_01.png'),
    ('Kumkumadi', 'image/Serum Collection/4.png'),
    ('Rice Shampoo', 'image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.png'),
    ('Hair Dye', 'image/hairdye/Greenhido Herbal Hair Dye Pouch.png'),
    ('Lip Balm', 'image/Lip Balm/2.png')
]

for label, p in check_list:
    if os.path.exists(p):
        im = Image.open(p)
        print(f"{label:15s} | {p:65s} | size: {im.size} | mode: {im.mode}")
    else:
        print(f"{label:15s} | NOT FOUND: {p}")
