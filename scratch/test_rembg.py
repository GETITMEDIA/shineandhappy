import sys
from PIL import Image

try:
    from rembg import remove
    print("rembg imported successfully!")
    
    # Test on one image
    test_src = "image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.png"
    im = Image.open(test_src)
    print("Opened image:", im.size)
    out = remove(im)
    print("Removed bg successfully! Out size:", out.size, "mode:", out.mode)
    out.save("scratch/test_rembg_output.png")
    print("Saved test output!")
except Exception as e:
    print("Error:", e)
