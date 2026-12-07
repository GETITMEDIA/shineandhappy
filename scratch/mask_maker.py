import cv2
import numpy as np
from PIL import Image, ImageDraw, ImageFilter

def make_polygon_cutout(path, build_mask_fn, blur_radius=2.0):
    im = Image.open(path).convert('RGBA')
    w, h = im.size
    scale = 2
    mask_im = Image.new('L', (w * scale, h * scale), 0)
    draw = ImageDraw.Draw(mask_im)
    build_mask_fn(draw, w * scale, h * scale)
    mask_im = mask_im.resize((w, h), Image.Resampling.LANCZOS)
    if blur_radius > 0:
        mask_im = mask_im.filter(ImageFilter.GaussianBlur(blur_radius))
    im.putalpha(mask_im)
    return im

def place_on_plinth(cim, target_max_w, target_max_h, baseline_y=928):
    bbox = cim.getbbox()
    if not bbox:
        return cim
    cropped = cim.crop(bbox)
    scale = min(target_max_w / cropped.width, target_max_h / cropped.height)
    new_w = int(cropped.width * scale)
    new_h = int(cropped.height * scale)
    scaled = cropped.resize((new_w, new_h), Image.Resampling.LANCZOS)
    
    cw, ch = 800, 1000
    canvas = Image.new('RGBA', (cw, ch), (0, 0, 0, 0))
    px = (cw - new_w) // 2
    py = baseline_y - new_h
    canvas.paste(scaled, (px, py), scaled)
    return canvas

# ==========================================
# 9. Goat Milk Saffron Soap (image/Soap/11.png)
# ==========================================
# In Soap 11 (330x440):
# The soap bar is sitting on top, the white soap box is in front.
# Let's inspect coordinates on 330x440:
# Soap bar: top around y=44 (0.10*H), left ~68 (0.20*W), right ~315 (0.95*W), bottom ~200 (0.45*H)
# Box: top ~155 (0.35*H), left ~25 (0.07*W), right ~315 (0.95*W), bottom ~335 (0.76*H)
def mask_goat_soap(draw, W, H):
    # Top soap bar (with rounded top edge)
    draw.rounded_rectangle([W*0.190, H*0.098, W*0.965, H*0.480], radius=int(W*0.035), fill=255)
    # Front soap box (clean rectangular box with subtle rounded corners)
    draw.rounded_rectangle([W*0.070, H*0.352, W*0.965, H*0.765], radius=int(W*0.025), fill=255)

# ==========================================
# 10. Kojic Night Cream (image/Cream/Greenlake Skin Brightening Cream Spa Display_01.png)
# ==========================================
# Size: 1254x1254
# Tube in center:
# Top crimp: y ~ 0.23*H to 0.28*H, width from x ~ 0.35*W to 0.65*W
# Tube body: extends down to bottom rim at y ~ 0.72*H
# Notice in user screenshot, the bottom had green leaves and torn paper.
# By setting the bottom rim cleanly at y=0.71*H, leaves & podium are completely excluded!
def mask_kojic_cream(draw, W, H):
    # Tube body polygon: crimp at top tapering down to cap/bottom
    draw.polygon([
        (W*0.350, H*0.235), (W*0.650, H*0.235),
        (W*0.625, H*0.480), (W*0.605, H*0.690),
        (W*0.395, H*0.690), (W*0.375, H*0.480)
    ], fill=255)
    # Rounded top crimp
    draw.rounded_rectangle([W*0.345, H*0.230, W*0.655, H*0.275], radius=int(W*0.015), fill=255)
    # Rounded bottom edge/cap (no leaves!)
    draw.rounded_rectangle([W*0.395, H*0.680, W*0.605, H*0.710], radius=int(W*0.020), fill=255)

# ==========================================
# 11. Kumkumadi Oil (image/Serum Collection/4.png)
# ==========================================
# Size: 1086x1448
# Amber dropper bottle:
# Dropper bulb: x ~ 0.44 to 0.56, y ~ 0.16 to 0.28
# Collar: gold ring x ~ 0.38 to 0.62, y ~ 0.28 to 0.39
# Shoulder polygon: x ~ 0.33 to 0.67, y ~ 0.39 to 0.49
# Bottle body: x ~ 0.33 to 0.67, y ~ 0.49 to 0.84
# Absolutely NO cyan background card included!
def mask_kumkumadi_oil(draw, W, H):
    # Dropper rubber bulb dome + cylinder
    draw.ellipse([W*0.445, H*0.170, W*0.555, H*0.245], fill=255)
    draw.rectangle([W*0.442, H*0.200, W*0.558, H*0.290], fill=255)
    # Gold collar ring
    draw.rounded_rectangle([W*0.392, H*0.285, W*0.608, H*0.395], radius=int(W*0.015), fill=255)
    # Neck & Shoulder polygon
    draw.polygon([
        (W*0.400, H*0.390), (W*0.600, H*0.390),
        (W*0.655, H*0.480), (W*0.345, H*0.480)
    ], fill=255)
    # Bottle cylinder body
    draw.rounded_rectangle([W*0.345, H*0.470, W*0.655, H*0.842], radius=int(W*0.035), fill=255)

# ==========================================
# 12. Rice Milk Shampoo (image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.png)
# ==========================================
# Size: 1024x1536
# Pump bottle in center:
# Pump nozzle: x ~ 0.36 to 0.58, y ~ 0.15 to 0.25
# Pump collar: x ~ 0.41 to 0.59, y ~ 0.25 to 0.33
# Bottle body: x ~ 0.32 to 0.68, y ~ 0.33 to 0.84
def mask_rice_shampoo(draw, W, H):
    # Pump head / spout
    draw.rounded_rectangle([W*0.350, H*0.165, W*0.580, H*0.235], radius=int(W*0.015), fill=255)
    # Stem & collar
    draw.rectangle([W*0.435, H*0.220, W*0.525, H*0.275], fill=255)
    draw.rounded_rectangle([W*0.395, H*0.270, W*0.605, H*0.335], radius=int(W*0.015), fill=255)
    # Shoulder polygon
    draw.polygon([
        (W*0.405, H*0.330), (W*0.595, H*0.330),
        (W*0.665, H*0.410), (W*0.335, H*0.410)
    ], fill=255)
    # Main bottle body
    draw.rounded_rectangle([W*0.335, H*0.400, W*0.665, H*0.845], radius=int(W*0.035), fill=255)

# ==========================================
# 13. Hair Dye (image/hairdye/Greenhido Herbal Hair Dye Pouch.png)
# ==========================================
# Size: 1254x1254
# Stand-up pouch in center:
# Top seal: x ~ 0.26 to 0.74, y ~ 0.22 to 0.28
# Pouch body: x ~ 0.24 to 0.76, y ~ 0.28 to 0.78
def mask_hair_dye(draw, W, H):
    # Sealed top crimp with rounded edges
    draw.rounded_rectangle([W*0.265, H*0.218, W*0.735, H*0.275], radius=int(W*0.015), fill=255)
    # Pouch polygon tapering slightly down to gusset base
    draw.polygon([
        (W*0.265, H*0.270), (W*0.735, H*0.270),
        (W*0.755, H*0.580), (W*0.740, H*0.775),
        (W*0.260, H*0.775), (W*0.245, H*0.580)
    ], fill=255)
    # Rounded base
    draw.rounded_rectangle([W*0.260, H*0.760, W*0.740, H*0.785], radius=int(W*0.020), fill=255)

# ==========================================
# 14. Beetroot Lip Balm (image/Lip Balm/2.png)
# ==========================================
# Size: 330x440
# Small jar in center:
# Cap: x ~ 0.18 to 0.82, y ~ 0.20 to 0.42
# Jar body: x ~ 0.18 to 0.82, y ~ 0.40 to 0.76
def mask_beetroot_lipbalm(draw, W, H):
    # Cap top dome / rounded rectangle
    draw.rounded_rectangle([W*0.180, H*0.205, W*0.820, H*0.440], radius=int(W*0.035), fill=255)
    # Glass jar base
    draw.rounded_rectangle([W*0.190, H*0.420, W*0.810, H*0.770], radius=int(W*0.040), fill=255)

print("Mask maker defined successfully!")
