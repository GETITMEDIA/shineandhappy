from PIL import Image
import numpy as np

imgs = [
    ('Soap 11', 'image/Soap/11.png'),
    ('Soap 11.1', 'image/Soap/11.1.png'),
    ('Kojic Cream', 'image/Cream/Greenlake Skin Brightening Cream Spa Display_01.png'),
    ('Kumkumadi', 'image/Serum Collection/4.png'),
    ('Rice Shampoo', 'image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.png'),
    ('Hair Dye', 'image/hairdye/Greenhido Herbal Hair Dye Pouch.png'),
    ('Lip Balm', 'image/Lip Balm/2.png'),
    ('Lip Balm 2.1', 'image/Lip Balm/2.1.png')
]

for label, p in imgs:
    im = Image.open(p)
    print(f"=== {label} ({im.size}) ===")
    # Save a half-size thumbnail to inspect
    thumb = im.convert('RGB')
    thumb.thumbnail((400, 400))
    thumb.save(f"scratch/inspect_{label.replace(' ', '_').lower()}.jpg", quality=85)
    print(f"  Saved scratch/inspect_{label.replace(' ', '_').lower()}.jpg")
