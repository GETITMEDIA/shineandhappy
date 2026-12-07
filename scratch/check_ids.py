import re

with open('js/app.js', 'r', encoding='utf-8') as f:
    text = f.read()

# Extract BEST_SELLER_PRODUCTS block
bs_match = re.search(r'window\.BEST_SELLER_PRODUCTS\s*=\s*\[(.*?)\];', text, re.DOTALL)
if bs_match:
    bs_block = bs_match.group(1)
    bs_ids = re.findall(r"id:\s*'([^']+)'", bs_block)
    print("BEST_SELLER IDs count:", len(bs_ids))
    print("BEST_SELLER IDs:", bs_ids)
else:
    print("Could not find BEST_SELLER_PRODUCTS")
    bs_ids = []

# Extract SHINE_PRODUCTS block
sp_match = re.search(r'window\.SHINE_PRODUCTS\s*=\s*\[(.*?)\];', text, re.DOTALL)
if sp_match:
    sp_block = sp_match.group(1)
    sp_ids = set(re.findall(r"id:\s*'([^']+)'", sp_block))
    print("SHINE_PRODUCTS IDs count:", len(sp_ids))
else:
    print("Could not find SHINE_PRODUCTS")
    sp_ids = set()

for bid in bs_ids:
    print(f"ID {bid}: {'FOUND in SHINE_PRODUCTS' if bid in sp_ids else 'MISSING!'}")
