from PIL import Image

bg = Image.open('Redesign Images/bg-4-vepali-oil.jpg').convert('RGBA')
bg = bg.resize((800, 1000))
cutout = Image.open('scratch/test_hair_oil.png')

comp = Image.alpha_composite(bg, cutout)
comp.save('scratch/preview_hair_oil_composite.jpg', quality=95)
print("Saved preview_hair_oil_composite.jpg")
