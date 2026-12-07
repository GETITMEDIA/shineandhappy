import os, sys
sys.path.append(os.path.abspath('scratch'))
from PIL import Image
from mask_maker import (
    make_polygon_cutout, place_on_plinth,
    mask_goat_soap, mask_kojic_cream, mask_kumkumadi_oil,
    mask_rice_shampoo, mask_hair_dye, mask_beetroot_lipbalm
)

out_dir = 'Redesign Images'

cutouts_def = [
    # 9. Goat Milk Saffron Soap
    ('image/Soap/11.png', mask_goat_soap, '9-goat-milk-saffron-soap.png', (612, 590, 926)),
    
    # 10. Kojic Night Cream
    ('image/Cream/Greenlake Skin Brightening Cream Spa Display_01.png', mask_kojic_cream, '10-kojic-night-cream.png', (580, 580, 928)),
    
    # 11. Kumkumadi Oil
    ('image/Serum Collection/4.png', mask_kumkumadi_oil, '11-kumkumadi-oil.png', (280, 860, 930)),
    
    # 12. Rice Milk Shampoo
    ('image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.png', mask_rice_shampoo, '12-rice-milk-shampoo.png', (280, 860, 930)),
    
    # 13. Hair Dye
    ('image/hairdye/Greenhido Herbal Hair Dye Pouch.png', mask_hair_dye, '13-hair-dye.png', (540, 720, 930)),
    
    # 14. Beetroot Lip Balm
    ('image/Lip Balm/2.png', mask_beetroot_lipbalm, '14-beetroot-lipbalm.png', (520, 560, 928))
]

for src_path, mask_fn, out_fname, target_dims in cutouts_def:
    cim = make_polygon_cutout(src_path, mask_fn, blur_radius=2.0)
    canvas = place_on_plinth(cim, target_dims[0], target_dims[1], target_dims[2])
    out_path = os.path.join(out_dir, out_fname)
    canvas.save(out_path)
    bbox = canvas.getbbox()
    print(f"Saved {out_path} | bbox={bbox}")

print("\nAll 6 cutouts recreated with polygon anti-aliased masks!")
