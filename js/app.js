/**
 * ============================================================================
 * GREENLAKE NATURALS (SHINE & HAPPY) — 2026 SCROLL-DRIVEN PRODUCT TRANSITION
 * Single Animation Clock (Lenis + GSAP Ticker + ScrollTrigger)
 * Hero Plinth [data-slot="hero"] <---> Best Sellers Arc [data-slot="bestseller"]
 * ============================================================================
 */

/* ----------------------------------------------------------------------------
   1. THE 8 BEST SELLER PRODUCTS (With Transparent PNG Cutouts & Arched Card BGs)
   ---------------------------------------------------------------------------- */
window.BEST_SELLER_PRODUCTS = [
  {
    index: 0,
    id: 'soap-manjistha',
    name: 'Manjistha Soap',
    shortName: 'Manjistha Soap',
    category: 'Artisanal Glow Soap • 100 g',
    price: 79,
    mrp: 99,
    cutout: 'image/best-sellers/5-manjistha-soap.webp',
    cardBg: 'image/redesign/bg-5-manjistha-soap.jpg',
    originalImage: 'image/Soap/6.webp'
  },
  {
    index: 1,
    id: 'cream-manjistha-day',
    name: 'Manjistha Day Cream',
    shortName: 'Manjistha Day Cream',
    category: 'Daily Brightening Cream • 50 g',
    price: 179,
    mrp: 299,
    cutout: 'image/best-sellers/8-manjistha-cream.webp',
    cardBg: 'image/redesign/bg-8-manjistha-cream.jpg',
    originalImage: 'image/Cream/Manjistha Cream Herbal Skincare Display_01.webp'
  },
  {
    index: 2,
    id: 'soap-herbal-veppalai',
    name: 'Herbal Soap – Vetpalai',
    shortName: 'Vetpalai Herbal Soap',
    category: 'Sensitive Safe Soap • 120 g',
    price: 150,
    mrp: 249,
    cutout: 'image/best-sellers/3-vepali-soap.webp',
    cardBg: 'image/redesign/bg-3-vepali-soap.jpg',
    originalImage: 'image/Soap/5.webp'
  },
  {
    index: 3,
    id: 'cream-sunscreen-spf50',
    name: 'Sunscreen (SPF 50+)',
    shortName: 'Sunscreen SPF 50+',
    category: 'Hyaluronic & Vitamin C Sunscreen • 50 g',
    price: 399,
    mrp: 599,
    cutout: 'image/best-sellers/15-sunscreen.webp',
    cardBg: 'image/Cream/Sunscreen in a Fresh Citrus Setting_01.webp',
    originalImage: 'image/Cream/Sunscreen in a Fresh Citrus Setting_01.webp'
  },
  {
    index: 4,
    id: 'serum-alpha-arbutin',
    name: 'Alpha Arbutin Serum',
    shortName: 'Alpha Arbutin Serum',
    category: 'Face Serum • 15 ml',
    price: 249,
    mrp: 449,
    cutout: 'image/best-sellers/1-alpha-serum.webp',
    cardBg: 'image/redesign/bg-1-alpha-serum.jpg',
    originalImage: 'image/Serum Collection/2.webp'
  },
  {
    index: 5,
    id: 'facegel-red-wine',
    name: 'Red Wine Face Gel',
    shortName: 'Red Wine Face Gel',
    category: 'Face Gel • 100 g',
    price: 249,
    mrp: 449,
    cutout: 'image/best-sellers/2-red-wine-gel.webp',
    cardBg: 'image/redesign/bg-2-red-wine-gel.jpg',
    originalImage: 'image/Face Gel Collection/Red Wine Face Gel Still Life_02.webp'
  },
  {
    index: 6,
    id: 'soap-goat-milk-saffron',
    name: 'Goat Milk Saffron Soap',
    shortName: 'Goat Milk Saffron Soap',
    category: 'Luxury Saffron Soap • 100 g',
    price: 150,
    mrp: 249,
    cutout: 'image/best-sellers/9-goat-milk-saffron-soap.webp',
    cardBg: 'image/redesign/bg-9-goat-milk-saffron-soap.jpg',
    originalImage: 'image/Soap/11.webp'
  }
];

/* ----------------------------------------------------------------------------
   2. COMPLETE 12-CATEGORY PRODUCT CATALOGUE
   ---------------------------------------------------------------------------- */
/* Built-in list: used only for home-page filter labels and as an offline fallback.
   Names, prices, offers, images and visibility come from the admin (live catalog). */
/* Hero slider products come from Main Admin > Hero Slider (live catalog).
   Fallback: the built-in list above, minus any product hidden in the admin. */
(function () {
  if (Array.isArray(window.SH_HERO_PRODUCTS) && window.SH_HERO_PRODUCTS.length) {
    window.BEST_SELLER_PRODUCTS = window.SH_HERO_PRODUCTS.map(function (p, i) { return Object.assign({}, p, { index: i }); });
    return;
  }
  if (window.GLOWORA_CATALOG_SOURCE === 'live' && Array.isArray(window.GLOWORA_PRODUCTS)) {
    var live = {};
    window.GLOWORA_PRODUCTS.forEach(function (p) { live[p.id] = true; });
    var kept = window.BEST_SELLER_PRODUCTS.filter(function (p) { return !p.id || live[p.id]; });
    if (kept.length) window.BEST_SELLER_PRODUCTS = kept.map(function (p, i) { return Object.assign({}, p, { index: i }); });
  }
})();

window.SHINE_STATIC_PRODUCTS = [
  /* 1. SOAP COLLECTION */
  {
    id: 'soap-potato',
    name: 'Potato Soap',
    category: 'Soap',
    size: '100g',
    weightGrams: 100,
    mrp: 199,
    offerPrice: 149,
    image: 'image/Soap/14.webp',
    gallery: ['image/Soap/14.webp', 'image/banner/Fresh Potato Soap Skincare Glow.webp'],
    description: 'Peels away tan, restores natural glow, and gently cleanses delicate skin with fresh potato extracts.',
    sensitiveSafe: true,
    skinTypes: ['Normal', 'Sensitive'],
    concerns: ['Skin Allergies, Itching & Sensitive Care', 'Tan Removal & Sun Protection']
  },
  {
    id: 'soap-herbal-veppalai',
    name: 'Herbal Soap (Veppalai)',
    category: 'Soap',
    size: '100 g',
    weightGrams: 120,
    mrp: 249,
    offerPrice: 149,
    image: 'image/Soap/5.webp',
    gallery: ['image/Soap/5.webp'],
    description: 'Infused with anti-inflammatory Veppalai herbs to soothe skin allergies, calm irritation, and purify gently.',
    sensitiveSafe: true,
    skinTypes: ['Normal', 'Sensitive'],
    concerns: ['Skin Allergies, Itching & Sensitive Care']
  },
  {
    id: 'soap-pachai-karpooram',
    name: 'Pachai Karpooram Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 149,
    offerPrice: 79,
    image: 'image/Soap/4.webp',
    gallery: ['image/Soap/4.webp'],
    description: 'Handmade Green Camphor (Pachai Karpooram) soap with cooling, soothing, and purifying botanical care.',
    sensitiveSafe: true,
    skinTypes: ['Normal', 'Sensitive'],
    concerns: ['Skin Allergies, Itching & Sensitive Care']
  },
  {
    id: 'soap-goat-milk-saffron',
    name: 'Goat Milk with Saffron Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 199,
    offerPrice: 149,
    image: 'image/Soap/11.webp',
    gallery: ['image/Soap/11.webp'],
    description: 'Goat Milk Saffron soap nourishes the skin, improves brightness, and keeps it soft and radiant.',
    sensitiveSafe: true,
    skinTypes: ['Dry', 'Normal', 'Sensitive'],
    concerns: ['Dryness & Deep Moisturization']
  },
  {
    id: 'soap-goat-milk',
    name: 'Goat Milk Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 99,
    offerPrice: 69,
    image: 'image/Soap/13.webp',
    gallery: ['image/Soap/13.webp'],
    description: 'Goat Milk soap gently moisturizes skin, keeps it soft, smooth, and naturally healthy.',
    sensitiveSafe: true,
    skinTypes: ['Dry', 'Normal', 'Sensitive'],
    concerns: ['Dryness & Deep Moisturization']
  },
  {
    id: 'soap-kuppaimeni',
    name: 'Kuppaimeni Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 100,
    offerPrice: 70,
    image: 'image/Soap/8.webp',
    gallery: ['image/Soap/8.webp'],
    description: 'Kuppaimeni & Neem Soap deeply cleanses skin, helps control blemishes, and keeps skin clear and fresh.',
    sensitiveSafe: true,
    skinTypes: ['Normal', 'Sensitive'],
    concerns: ['Skin Allergies, Itching & Sensitive Care']
  },
  {
    id: 'soap-manjistha',
    name: 'Manjistha Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 99,
    offerPrice: 69,
    image: 'image/Soap/6.webp',
    gallery: ['image/Soap/6.webp', 'image/banner/Natural Manjistha Soap Skincare Ad.webp'],
    description: 'Manjistha handmade soap gently cleanses, improves skin tone, and gives a natural glow.',
    sensitiveSafe: false,
    skinTypes: ['Dry', 'Normal'],
    concerns: ['Tan Removal & Sun Protection', 'Pigmentation, Dark Spots & Skin Brightening']
  },
  {
    id: 'soap-manjistha-premium',
    name: 'Manjistha Soap (Premium)',
    category: 'Soap',
    size: '100 g',
    weightGrams: 120,
    mrp: 199,
    offerPrice: 149,
    image: 'image/Soap/15.webp',
    gallery: ['image/Soap/15.webp'],
    description: 'Manjistha Premium soap deeply purifies skin, enhances complexion, and reveals a healthy natural glow.',
    sensitiveSafe: false,
    skinTypes: ['Dry', 'Normal'],
    concerns: ['Tan Removal & Sun Protection', 'Pigmentation, Dark Spots & Skin Brightening']
  },
  {
    id: 'soap-manjistha-goat-milk',
    name: 'Manjistha Goat Milk Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 199,
    offerPrice: 149,
    image: 'image/Soap/10.webp',
    gallery: ['image/Soap/10.webp'],
    description: 'Manjistha with Goat Milk Soap gently cleanses, nourishes skin, and enhances natural brightness.',
    sensitiveSafe: false,
    skinTypes: ['Dry', 'Normal'],
    concerns: ['Dryness & Deep Moisturization', 'Tan Removal & Sun Protection']
  },
  {
    id: 'soap-red-wine',
    name: 'Red Wine Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 99,
    offerPrice: 69,
    image: 'image/Soap/9.webp',
    gallery: ['image/Soap/9.webp'],
    description: 'Red Wine Soap gently cleanses, refreshes skin, and adds a natural glow.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Normal'],
    concerns: ['Anti-Aging, Fine Lines & Wrinkles']
  },
  {
    id: 'soap-avarampoo',
    name: 'Avarampoo Wild Turmeric Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 99,
    offerPrice: 69,
    image: 'image/Soap/3.webp',
    gallery: ['image/Soap/3.webp'],
    description: 'Avaram Poo & Wild Turmeric soap gently cleanses, improves skin tone, and gives a fresh natural glow.',
    sensitiveSafe: false,
    skinTypes: ['Normal'],
    concerns: ['Skin Allergies, Itching & Sensitive Care']
  },
  {
    id: 'soap-kojic',
    name: 'Kojic Soap',
    category: 'Soap',
    size: '80 g',
    weightGrams: 80,
    mrp: 149,
    offerPrice: 79,
    image: 'image/Soap/7.webp',
    gallery: ['image/Soap/7.webp'],
    description: 'Kojic soap helps brighten skin, reduce dark spots, and promote an even tone.',
    sensitiveSafe: false,
    skinTypes: ['Dry'],
    concerns: ['Pigmentation, Dark Spots & Skin Brightening']
  },
  {
    id: 'soap-lumi',
    name: 'Lumi Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 199,
    offerPrice: 99,
    image: 'image/Soap/12.webp',
    gallery: ['image/Soap/12.webp'],
    description: 'Nourishing skin-brightening botanical bar that targets dullness and promotes luminous clarity.',
    sensitiveSafe: false,
    skinTypes: ['Dry', 'Normal'],
    concerns: ['Pigmentation, Dark Spots & Skin Brightening']
  },
  {
    id: 'soap-premium-potato',
    name: 'Premium Potato Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 199,
    offerPrice: 149,
    image: 'image/Soap/14.webp',
    gallery: ['image/Soap/14.webp'],
    description: 'Concentrated Premium Potato Soap formula for intensive tan removal and radiant complexion.',
    sensitiveSafe: false,
    skinTypes: ['Normal'],
    concerns: ['Tan Removal & Sun Protection', 'Pigmentation, Dark Spots & Skin Brightening']
  },
  {
    id: 'soap-charcoal',
    name: 'Charcoal Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 100,
    mrp: 99,
    offerPrice: 69,
    image: 'image/Soap/2.webp',
    gallery: ['image/Soap/2.webp'],
    description: 'Charcoal Soap deeply cleanses pores, removes impurities, and keeps skin fresh.',
    sensitiveSafe: false,
    skinTypes: ['Oily'],
    concerns: ['Oil Control & Acne Care']
  },
  {
    id: 'soap-premium-charcoal',
    name: 'Premium Charcoal Soap',
    category: 'Soap',
    size: '100 g',
    weightGrams: 120,
    mrp: 199,
    offerPrice: 149,
    image: 'image/Soap/1.webp',
    gallery: ['image/Soap/1.webp'],
    description: 'Premium Charcoal Soap deeply detoxifies pores, removes excess oil, and leaves skin clear and fresh.',
    sensitiveSafe: false,
    skinTypes: ['Oily'],
    concerns: ['Oil Control & Acne Care']
  },

  /* 2. SERUM COLLECTION */
  {
    id: 'serum-red-wine',
    name: 'Red Wine Serum',
    category: 'Serum Collection',
    size: '15 ml',
    weightGrams: 60,
    mrp: 599,
    offerPrice: 299,
    image: 'image/Serum Collection/5.webp',
    gallery: [
      'image/Serum Collection/5.webp',
      'image/Serum Collection/5.1.webp',
      'image/Serum Collection/5.2.webp',
      'image/Serum Collection/5.3.webp'
    ],
    description: 'Red Wine Serum hydrates skin, improves glow, and supports a youthful look.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Anti-Aging, Fine Lines & Wrinkles']
  },
  {
    id: 'serum-alpha-arbutin',
    name: 'Alpha Arbutin Serum',
    category: 'Serum Collection',
    size: '15 ml',
    weightGrams: 60,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Serum Collection/2.webp',
    gallery: [
      'image/Serum Collection/2.webp',
      'image/Serum Collection/2.1.webp',
      'image/Serum Collection/2.2.webp',
      'image/Serum Collection/2.3.webp'
    ],
    description: 'Alpha Arbutin Serum helps fade dark spots, brightens skin, and promotes an even tone.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Pigmentation, Dark Spots & Skin Brightening']
  },
  {
    id: 'serum-niacinamide',
    name: 'Herbal Face Serum (Niacinamide Face Serum)',
    category: 'Serum Collection',
    size: '15 ml',
    weightGrams: 60,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Serum Collection/3.webp',
    gallery: [
      'image/Serum Collection/3.webp',
      'image/Serum Collection/3.1.webp',
      'image/Serum Collection/3.2.webp',
      'image/Serum Collection/niacinamide-serum.webp'
    ],
    description: 'Niacinamide Face Serum minimizes pores, controls oil, and improves overall skin texture.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Oil Control & Acne Care']
  },
  {
    id: 'serum-rosemary-hair-growth',
    name: 'Rosemary Hair Growth Serum (Hair Growth Oil)',
    category: 'Serum Collection',
    size: '15 ml',
    weightGrams: 60,
    mrp: 450,
    offerPrice: 250,
    image: 'image/Serum Collection/1.webp',
    gallery: [
      'image/Serum Collection/1.webp',
      'image/Serum Collection/1.1.webp',
      'image/Serum Collection/1.2.webp',
      'image/Serum Collection/1.3.webp'
    ],
    description: 'Hair Growth Oil strengthens roots, supports faster growth, and makes hair thick and healthy.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Hair Fall, Hair Growth & Scalp Care']
  },
  {
    id: 'serum-kumkumadi-oil',
    name: 'Kumkumadi Oil',
    category: 'Serum Collection',
    size: '15 ml',
    weightGrams: 60,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Serum Collection/4.webp',
    gallery: [
      'image/Serum Collection/4.webp',
      'image/Serum Collection/4.1.webp',
      'image/Serum Collection/4.2.webp',
      'image/Serum Collection/4.3.webp'
    ],
    description: 'Kumkumadi Oil nourishes skin, improves brightness, and promotes a radiant glow.',
    sensitiveSafe: false,
    skinTypes: ['Dry'],
    concerns: ['Pigmentation, Dark Spots & Skin Brightening']
  },

  /* 3. HAIR & BATHING CARE */
  {
    id: 'oil-herbal-hair',
    name: 'Herbal Hair Oil',
    category: 'Hari Oil',
    size: '100 ml',
    weightGrams: 100,
    mrp: 449,
    offerPrice: 299,
    image: 'image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.webp',
    gallery: [
      'image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.webp',
      'image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.1.webp',
      'image/Hari Oil/Greenlake Herbal Hair Oil Botanical Display_05.webp'
    ],
    description: 'Herbal Hair Oil nourishes roots, reduces hair fall, and promotes healthy hair growth.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Hair Fall, Hair Growth & Scalp Care']
  },
  {
    id: 'oil-herbal-veppalai',
    name: 'Herbal Oil (Veppalai)',
    category: 'Hari Oil',
    size: '100 ml',
    weightGrams: 120,
    mrp: 280,
    offerPrice: 200,
    image: 'image/Hari Oil/Greenlake Naturals Herbal Oil Advertisement_02.webp',
    gallery: [
      'image/Hari Oil/Greenlake Naturals Herbal Oil Advertisement_02.webp',
      'image/Hari Oil/Greenlake Naturals Herbal Oil Advertisement_02.1.webp',
      'image/Hari Oil/Greenlake Naturals Herbal Oil Advertisement_02.2.webp'
    ],
    description: 'Traditional Veppalai herbal oil crafted to soothe scalp & skin irritation while supporting healthy roots.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Skin Allergies, Itching & Sensitive Care', 'Hair Fall, Hair Growth & Scalp Care']
  },
  {
    id: 'bath-kuliyal-podi',
    name: 'Kuliyal Podi (Herbal Bath Powder)',
    category: 'Hari Oil',
    size: '100 g',
    weightGrams: 150,
    mrp: 199,
    offerPrice: 149,
    image: 'image/Face Pack Collection/Organic Turmeric Face Pack Pouch_02.webp',
    gallery: ['image/Face Pack Collection/Organic Turmeric Face Pack Pouch_02.webp'],
    description: 'Kuliyal Podi gently cleanses the body, removes impurities, and keeps skin fresh and healthy.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Skin Allergies, Itching & Sensitive Care']
  },
  {
    id: 'hair-natural-dye',
    name: 'Natural Herbal Hair Dye (Soft, Smooth & Shiny Hair)',
    category: 'Hair Dye',
    size: '100 g',
    weightGrams: 100,
    mrp: 220,
    offerPrice: 150,
    image: 'image/hairdye/Greenhido Herbal Hair Dye Pouch.webp',
    gallery: ['image/hairdye/Greenhido Herbal Hair Dye Pouch.webp'],
    description: 'Herbal hair color care formulated for natural grey coverage and soft, smooth, shiny hair.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Grey Coverage & Natural Hair Color']
  },

  /* 4. SHAMPOO COLLECTION */
  {
    id: 'shampoo-bhringraj',
    name: 'Bhringraj Shampoo',
    category: 'Shampoo Collection',
    size: '100 ml',
    weightGrams: 200,
    mrp: 449,
    offerPrice: 299,
    image: 'image/Shampoo Collection/Greenlake Bhringraj Shampoo Botanical Display_02.webp',
    gallery: ['image/Shampoo Collection/Greenlake Bhringraj Shampoo Botanical Display_02.webp'],
    description: 'Bhringraj Shampoo cleanses the scalp, strengthens roots, and supports healthy hair growth.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Hair Fall, Hair Growth & Scalp Care']
  },
  {
    id: 'shampoo-hibiscus',
    name: 'Hibiscus Shampoo',
    category: 'Shampoo Collection',
    size: '100 ml | 200 ml | 500 ml',
    weightGrams: 270,
    mrp: 350,
    offerPrice: 200,
    image: 'image/Shampoo Collection/Hibiscus Shampoo Botanical Display_04.webp',
    gallery: [
      'image/Shampoo Collection/Hibiscus Shampoo Botanical Display_04.webp',
      'image/banner/Hibiscus Harmony Botanical Shampoo Display_03.webp'
    ],
    description: 'Hibiscus Shampoo gently cleanses scalp, reduces hair fall, and keeps hair soft and healthy.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Hair Fall, Hair Growth & Scalp Care']
  },
  {
    id: 'shampoo-aloe-protein',
    name: 'Aloe Vera & Aloe Vera Shampoo',
    category: 'Shampoo Collection',
    size: '100 ml | 200 ml | 500 ml',
    weightGrams: 270,
    mrp: 119,
    offerPrice: 89,
    image: 'image/Shampoo Collection/Aloe Vera Shampoo Spa Still Life_01.webp',
    gallery: [
      'image/Shampoo Collection/Aloe Vera Shampoo Spa Still Life_01.webp',
      'image/Shampoo Collection/Aloe Vera Shampoo Spa Still Life_01.1.webp'
    ],
    description: 'Protein & Aloe Vera Shampoo strengthens hair strands, reduces breakage, and keeps hair healthy.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Hair Fall, Hair Growth & Scalp Care']
  },
  {
    id: 'shampoo-rice-milk',
    name: 'Rice Milk Shampoo',
    category: 'Shampoo Collection',
    size: '100 ml',
    weightGrams: 270,
    mrp: 300,
    offerPrice: 220,
    image: 'image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.webp',
    gallery: ['image/Shampoo Collection/Greenlake Rice Milk Shampoo Still Life_03.webp'],
    description: 'Nourishing Rice Milk Shampoo for silky texture, root strength, and gentle daily scalp care.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Hair Fall, Hair Growth & Scalp Care']
  },
  {
    id: 'serum-anti-frizz',
    name: 'Anti-Frizz Hair Serum',
    category: 'Shampoo Collection',
    size: '15 ml',
    weightGrams: 60,
    mrp: 450,
    offerPrice: 250,
    image: 'image/Shampoo Collection/Anti Frizz Serum Giveaway_05.webp',
    gallery: [
      'image/Shampoo Collection/Anti Frizz Serum Giveaway_05.webp',
      'image/Shampoo Collection/Anti Frizz Serum Giveaway_05.1.webp'
    ],
    description: 'Anti-Frizzy Serum smooths hair, controls frizz, and adds a soft natural shine.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Hair Fall, Hair Growth & Scalp Care']
  },

  /* 5. FACE WASH GEL */
  {
    id: 'facewash-red-wine',
    name: 'Red Wine Face Wash Gel',
    category: 'Face Wash Gel',
    size: '100 ml',
    weightGrams: 120,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Face Wash Gel/Red Wine Face Wash Gel Advertisement_02.webp',
    gallery: ['image/Face Wash Gel/Red Wine Face Wash Gel Advertisement_02.webp'],
    description: 'Red Wine Face Wash gently cleanses, refreshes skin, and adds a natural glow.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Anti-Aging, Fine Lines & Wrinkles']
  },
  {
    id: 'facewash-aloe-vera',
    name: 'Aloe Vera Face Wash Gel',
    category: 'Face Wash Gel',
    size: '100 ml',
    weightGrams: 100,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Face Wash Gel/Greenlake Aloe Vera Face Wash Oasis_03.webp',
    gallery: ['image/Face Wash Gel/Greenlake Aloe Vera Face Wash Oasis_03.webp'],
    description: 'Aloe Vera Face Wash soothes skin, cleanses gently, and keeps it fresh and hydrated.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Dryness & Deep Moisturization']
  },
  {
    id: 'facewash-manjistha',
    name: 'Manjistha Face Wash Gel',
    category: 'Face Wash Gel',
    size: '100 ml',
    weightGrams: 100,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Face Wash Gel/Greenlake Manjistha Face Wash Still Life_01.webp',
    gallery: ['image/Face Wash Gel/Greenlake Manjistha Face Wash Still Life_01.webp'],
    description: 'Manjistha Face Wash gently cleanses skin, improves clarity, and boosts a natural glow.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Pigmentation, Dark Spots & Skin Brightening']
  },
  {
    id: 'facewash-charcoal',
    name: 'Charcoal Face Wash',
    category: 'Face Wash Gel',
    size: '100 ml',
    weightGrams: 100,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Face Wash Gel/Greenlake Charcoal Spa Cleanser_04.webp',
    gallery: ['image/Face Wash Gel/Greenlake Charcoal Spa Cleanser_04.webp'],
    description: 'Deep-cleansing Charcoal Face Wash that draws out pore impurities and controls excess oil.',
    sensitiveSafe: false,
    skinTypes: ['Oily'],
    concerns: ['Oil Control & Acne Care']
  },

  /* 6. FACE GEL COLLECTION */
  {
    id: 'facegel-saffron',
    name: 'Saffron Fresh Face Gel',
    category: 'Face Gel Collection',
    size: '100g',
    weightGrams: 120,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Face Gel Collection/Saffron Fresh Face Gel Botanical Still Life_01.webp',
    gallery: ['image/Face Gel Collection/Saffron Fresh Face Gel Botanical Still Life_01.webp'],
    description: 'Saffron Face Gel hydrates skin, enhances brightness, and gives a fresh glow.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Anti-Aging, Fine Lines & Wrinkles']
  },
  {
    id: 'facegel-aloe-vera',
    name: 'Aloe Vera Fresh Face Gel',
    category: 'Face Gel Collection',
    size: '100g',
    weightGrams: 100,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Face Gel Collection/Aloe Vera Fresh Face Gel in Nature_04.webp',
    gallery: ['image/Face Gel Collection/Aloe Vera Fresh Face Gel in Nature_04.webp'],
    description: 'Aloe Vera Face Gel soothes skin, hydrates deeply, and keeps it fresh.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Dryness & Deep Moisturization']
  },
  {
    id: 'facegel-red-wine',
    name: 'Red Wine Fresh Face Gel',
    category: 'Face Gel Collection',
    size: '100 g',
    weightGrams: 120,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Face Gel Collection/Red Wine Face Gel Still Life_02.webp',
    gallery: ['image/Face Gel Collection/Red Wine Face Gel Still Life_02.webp'],
    description: 'Hydrates skin and boosts glow with powerful red wine antioxidants. Leaves your face fresh, smooth, and youthful.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Anti-Aging, Fine Lines & Wrinkles']
  },
  {
    id: 'facegel-manjistha',
    name: 'Manjistha Fresh Face Gel',
    category: 'Face Gel Collection',
    size: '100g',
    weightGrams: 120,
    mrp: 449,
    offerPrice: 249,
    image: 'image/Face Gel Collection/Manjistha Fresh Face Gel Botanical Display_1.webp',
    gallery: ['image/Face Gel Collection/Manjistha Fresh Face Gel Botanical Display_1.webp'],
    description: 'Clears blemishes and evens skin tone with the power of Manjistha. Soothes skin and gives a fresh, healthy glow.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Pigmentation, Dark Spots & Skin Brightening']
  },
  {
    id: 'facegel-anti-acne',
    name: 'Anti-Acne Fresh Face Gel',
    category: 'Face Gel Collection',
    size: '100g',
    weightGrams: 120,
    mrp: 250,
    offerPrice: 180,
    image: 'image/Face Gel Collection/happ_03.webp',
    gallery: ['image/Face Gel Collection/happ_03.webp'],
    description: 'Anti-Acne Face Gel helps control pimples, soothes skin, and keeps it clear.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Oil Control & Acne Care']
  },

  /* 7. FACE CREAM COLLECTION */
  {
    id: 'cream-manjistha-day',
    name: 'Manjistha Cream',
    category: 'Cream',
    size: '50 g',
    weightGrams: 50,
    mrp: 299,
    offerPrice: 179,
    image: 'image/Cream/Manjistha Cream Herbal Skincare Display_03.webp',
    gallery: ['image/Cream/Manjistha Cream Herbal Skincare Display_03.webp'],
    description: 'Manjistha Cream brightens skin, evens tone, and keeps it fresh and hydrated all day.',
    sensitiveSafe: false,
    skinTypes: ['Dry', 'Normal'],
    concerns: ['Anti-Aging, Fine Lines & Wrinkles', 'Tan Removal & Sun Protection']
  },
  {
    id: 'cream-sunscreen-spf50',
    name: 'Sunscreen (SPF 50+)',
    category: 'Cream',
    size: '50g',
    weightGrams: 50,
    mrp: 599,
    offerPrice: 399,
    image: 'image/Cream/Sunscreen in a Fresh Citrus Setting_02.webp',
    gallery: [
      'image/Cream/Sunscreen in a Fresh Citrus Setting_02.webp',
      'image/banner/Minimalist Sunscreen Flat Lay_04.webp'
    ],
    description: 'Sunscreen protects skin from harmful sun rays, prevents tanning, and keeps skin healthy.',
    sensitiveSafe: false,
    skinTypes: ['Dry', 'Normal'],
    concerns: ['Tan Removal & Sun Protection']
  },
  {
    id: 'cream-kojic-night',
    name: 'Skin Brightening Cream (Kojic Face Cream)',
    category: 'Cream',
    size: '50g',
    weightGrams: 80,
    mrp: 299,
    offerPrice: 179,
    image: 'image/Cream/Greenlake Skin Brightening Cream Spa Display_01.webp',
    gallery: ['image/Cream/Greenlake Skin Brightening Cream Spa Display_01.webp'],
    description: 'Kojic Face Cream targets pigmentation, refines skin texture, and reveals a clearer, brighter look.',
    sensitiveSafe: false,
    skinTypes: ['Dry', 'Normal'],
    concerns: ['Pigmentation, Dark Spots & Skin Brightening']
  },

  /* 8. FACE TONER COLLECTION */
  {
    id: 'toner-rose',
    name: 'Rose Toner',
    category: 'Face Toner Collection',
    size: '100 ml',
    weightGrams: 100,
    mrp: 399,
    offerPrice: 149,
    image: 'image/Face Toner Collection/Rose Toner in a Blooming Garden_02.webp',
    gallery: [
      'image/Face Toner Collection/Rose Toner in a Blooming Garden_02.webp',
      'image/banner/Rose Toner in Bloom_cta_01.webp'
    ],
    description: 'Rose Toner refreshes skin, soothes gently, and maintains natural balance.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Dryness & Deep Moisturization']
  },
  {
    id: 'toner-lavender',
    name: 'Lavender Toner',
    category: 'Face Toner Collection',
    size: '100 ml',
    weightGrams: 100,
    mrp: 399,
    offerPrice: 149,
    image: 'image/Face Toner Collection/Greenlake Lavender Toner Still Life_01.webp',
    gallery: ['image/Face Toner Collection/Greenlake Lavender Toner Still Life_01.webp'],
    description: 'Lavender Toner refreshes skin, tightens pores, and balances oil naturally.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Oil Control & Acne Care', 'Dryness & Deep Moisturization']
  },

  /* 9. MOISTURIZER COLLECTION */
  {
    id: 'moisturizer-ceramide',
    name: 'Ceramide Face Moisturizer',
    category: 'Moisturizer Collection',
    size: '100 g',
    weightGrams: 50,
    mrp: 299,
    offerPrice: 179,
    image: 'image/Moisturizer Collection/Greenlake Ceramide Moisturizer Botanical Still Life_01.webp',
    gallery: ['image/Moisturizer Collection/Greenlake Ceramide Moisturizer Botanical Still Life_01.webp'],
    description: 'Ceramide Moisturizer strengthens the skin barrier, locks in moisture, and keeps skin soft.',
    sensitiveSafe: false,
    skinTypes: ['Dry', 'Normal'],
    concerns: ['Dryness & Deep Moisturization']
  },

  /* 10. FACE PACK COLLECTION */
  {
    id: 'facepack-skin-brightening',
    name: 'Skin Brightening Face Pack',
    category: 'Face Pack Collection',
    size: '100 g',
    weightGrams: 100,
    mrp: 399,
    offerPrice: 149,
    image: 'image/Face Pack Collection/Organic Turmeric Face Pack Pouch_02.webp',
    gallery: ['image/Face Pack Collection/Organic Turmeric Face Pack Pouch_02.webp'],
    description: 'Skin Brightening Face Pack helps improve glow, evens skin tone, and refreshes the skin.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Pigmentation, Dark Spots & Skin Brightening']
  },
  {
    id: 'facepack-detan',
    name: 'Detan Pack',
    category: 'Face Pack Collection',
    size: '100 g',
    weightGrams: 100,
    mrp: 399,
    offerPrice: 149,
    image: 'image/Face Pack Collection/Organic Detan Pack Spa Display_01.webp',
    gallery: ['image/Face Pack Collection/Organic Detan Pack Spa Display_01.webp'],
    description: 'Detan Pack helps remove tan, refreshes skin, and restores natural brightness.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Pigmentation, Dark Spots & Skin Brightening', 'Tan Removal & Sun Protection']
  },

  /* 11. BODY LOTION COLLECTION */
  {
    id: 'lotion-papaya',
    name: 'Papaya Body Lotion',
    category: 'Body Lotion',
    size: '100 ml',
    weightGrams: 200,
    mrp: 199,
    offerPrice: 149,
    image: 'image/Body Lotion/Papaya Body Lotion Botanical Glow_01.webp',
    gallery: ['image/Body Lotion/Papaya Body Lotion Botanical Glow_01.webp'],
    description: 'Papaya Body Lotion moisturizes deeply, smooths skin, and enhances natural glow.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Dryness & Deep Moisturization']
  },

  /* 12. LIP BALM COLLECTION */
  {
    id: 'lipbalm-strawberry',
    name: 'Strawberry Lip Balm',
    category: 'Lip Balm',
    size: '10g',
    weightGrams: 30,
    mrp: 99,
    offerPrice: 49,
    image: 'image/Lip Balm/1.webp',
    gallery: [
      'image/Lip Balm/1.webp',
      'image/Lip Balm/5.webp',
      'image/banner/Strawberry and Beetroot Lip Balm Flat Lay_05.webp'
    ],
    description: 'Strawberry Lip Balm moisturizes lips, prevents dryness, and keeps them soft and smooth.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Lip Care']
  },
  {
    id: 'lipbalm-beetroot',
    name: 'Beetroot Lip Balm',
    category: 'Lip Balm',
    size: '10g',
    weightGrams: 10,
    mrp: 99,
    offerPrice: 49,
    image: 'image/Lip Balm/2.webp',
    gallery: [
      'image/Lip Balm/2.webp',
      'image/Lip Balm/4.webp',
      'image/banner/Strawberry and Beetroot Lip Balm Flat Lay_05.webp'
    ],
    description: 'Beetroot Lip Balm adds a natural tint, moisturizes lips, and keeps them soft.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Lip Care']
  },
  {
    id: 'lipbalm-vanilla',
    name: 'Vanilla Lip Balm',
    category: 'Lip Balm',
    size: '10g',
    weightGrams: 30,
    mrp: 99,
    offerPrice: 49,
    image: 'image/Lip Balm/3.webp',
    gallery: ['image/Lip Balm/3.webp', 'image/Lip Balm/6.webp'],
    description: 'Vanilla Lip Balm nourishes lips, prevents chapping, and keeps them soft and supple.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Lip Care']
  },
  {
    id: 'lipbalm-beetroot-stick',
    name: 'Beetroot Lip Balm Stick',
    category: 'Lip Balm',
    size: '5g',
    weightGrams: 20,
    mrp: 120,
    offerPrice: 80,
    image: 'image/Lip Balm/4.webp',
    gallery: ['image/Lip Balm/4.webp'],
    description: 'Beetroot Lip Balm Stick adds a natural tint, moisturizes lips, and keeps them soft.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Lip Care']
  },
  {
    id: 'lipbalm-strawberry-stick',
    name: 'Strawberry Lip Balm Stick',
    category: 'Lip Balm',
    size: '5g',
    weightGrams: 20,
    mrp: 120,
    offerPrice: 80,
    image: 'image/Lip Balm/5.webp',
    gallery: ['image/Lip Balm/5.webp'],
    description: 'Strawberry Lip Balm Stick moisturizes lips, prevents dryness, and keeps them soft and smooth.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Lip Care']
  },
  {
    id: 'lipbalm-vanilla-stick',
    name: 'Vanilla Lip Balm Stick',
    category: 'Lip Balm',
    size: '5g',
    weightGrams: 20,
    mrp: 120,
    offerPrice: 80,
    image: 'image/Lip Balm/6.webp',
    gallery: ['image/Lip Balm/6.webp'],
    description: 'Vanilla Lip Balm Stick nourishes lips, prevents chapping, and keeps them soft and supple.',
    sensitiveSafe: false,
    skinTypes: ['Oily', 'Dry', 'Normal'],
    concerns: ['Lip Care']
  }
];

/* Merge with the admin-managed live catalog (api/catalog.php). Live data wins for
   everything customers see; products hidden or deleted in the admin disappear, and
   products added in the admin appear automatically. */
window.SHINE_PRODUCTS = (function mergeLiveCatalog(staticList) {
  const live = window.GLOWORA_CATALOG_SOURCE === 'live' && Array.isArray(window.GLOWORA_PRODUCTS) ? window.GLOWORA_PRODUCTS : null;
  if (!live) return staticList;
  const byId = {};
  live.forEach((p) => { byId[p.id] = p; });
  const folderByCat = {};
  (window.GLOWORA_CATEGORIES || []).forEach((c) => { folderByCat[c.id] = c.folderName || c.name; });
  const labelByCat = {};
  staticList.forEach((s) => {
    const l = byId[s.id];
    if (l && l.categoryId && !labelByCat[l.categoryId]) labelByCat[l.categoryId] = s.category;
  });
  const withDefaults = (l, categoryLabel) => Object.assign({}, l, {
    category: categoryLabel,
    image: l.frontImage || l.image,
    gallery: l.galleryImages || l.gallery || [l.frontImage || l.image],
    skinTypes: Array.isArray(l.skinTypes) ? l.skinTypes : [],
    concerns: Array.isArray(l.concerns) ? l.concerns : []
  });
  const used = {};
  const merged = [];
  staticList.forEach((s) => {
    const l = byId[s.id];
    if (!l) return;
    used[s.id] = true;
    merged.push(withDefaults(l, s.category));
  });
  live.forEach((l) => {
    if (!used[l.id]) merged.push(withDefaults(l, labelByCat[l.categoryId] || folderByCat[l.categoryId] || l.category));
  });
  return merged;
})(window.SHINE_STATIC_PRODUCTS);

/* ============================================================================
   3. SCROLL-DRIVEN PRODUCT TRANSITION + ARCHED FAN CAROUSEL CONTROLLER
   ============================================================================ */
class GreenlakeLandingController {
  constructor() {
    this.bestSellers = window.BEST_SELLER_PRODUCTS;
    this.products = window.SHINE_PRODUCTS || window.GLOWORA_PRODUCTS || [];

    // Approved homepage: the first hero slide is Manjistha Soap (index 0)
    this.selectedProductIndex = 0;
    this.carouselTarget = this.selectedProductIndex;
    this.carouselCurrent = this.selectedProductIndex;

    // ScrollTrigger Scrub State (0 = Hero Plinth, 1 = Best Sellers Center Card)
    this.targetScrollProgress = 0;
    this.smoothScrollProgress = 0;

    // Base dimensions of #floating-product (matches CSS width: 280px, height: 350px)
    this.baseWidth = 280;
    this.baseHeight = 350;
    this.lastTickerTime = 0;

    // Hero & Best Sellers Product Auto-Slider State
    this.heroAutoSlideDelay = 3000;
    this.heroAutoSlideTimer = null;
    this.heroAutoSlidePaused = false;
    this.isDraggingArc = false;
    this.heroSlideSwapTimer = null;
    this.preloadedHeroImages = [];

    // Storefront state
    this.activeFilterType = 'all';
    this.activeFilterValue = 'all';
    this.cart = [];
    this.selectedCourier = 'ST Courier';

    this.init();
  }

  init() {
    this.cacheDOM();
    this.preloadHeroProductImages();
    this.renderBestSellersArc();
    this.updateArchedCarouselTransforms();
    this.syncSelectedProductUI(0);
    this.initSmoothScrollAndSingleClock();
    this.bindCarouselInteractions();
    this.initHeroAutoSlider();
    this.renderProducts();
    this.bindFilterControls();
    this.bindHeaderCustomEvents();
    this.initShippingAndTracking();
    this.initCartDrawer();
  }

  cacheDOM() {
    this.floatingEl = document.querySelector('#floating-product');
    this.floatingImg = document.querySelector('#floatingProductImg');
    this.heroSlot = document.querySelector('[data-slot="hero"]');
    this.heroSlotImg = document.querySelector('#heroSlotGhostImg');
    this.heroStage = document.querySelector('.gn-hero__stage');
    this.heroSwitcher = document.querySelector('.gn-hero__switcher');
    this.heroSwitcherInfo = document.querySelector('.gn-hero__switcher-info');

    this.heroProductNameEl = document.querySelector('#gnHeroProductName');
    this.heroProductCatEl = document.querySelector('#gnHeroProductCat');
    this.heroPrevBtn = document.querySelector('#gnHeroPrevBtn');
    this.heroNextBtn = document.querySelector('#gnHeroNextBtn');
    this.heroDotsContainer = document.querySelector('#gnHeroDots');

    this.arcStage = document.querySelector('#gnArcStage');
    this.arcPrevBtn = document.querySelector('#gnArcPrevBtn');
    this.arcNextBtn = document.querySelector('#gnArcNextBtn');
    this.arcDotsContainer = document.querySelector('#gnArcDots');

    // No Best-Sellers arc on this page -> the hero product never flies anywhere.
    // Put the product layer inside the hero slot so it scrolls natively with the page
    // (before, JS moved a fixed layer every frame to follow the scroll, which lagged / shook).
    if (!this.arcStage && this.floatingEl && this.heroSlot) {
      this.heroSlot.appendChild(this.floatingEl);
      const s = this.floatingEl.style;
      s.position = 'absolute';
      s.top = '0'; s.left = '0';
      s.width = '100%'; s.height = '100%';
      s.transform = 'none';
      s.willChange = 'auto';
      s.zIndex = '2';
      this.floatingDocked = true;
    }
  }

  preloadHeroProductImages() {
    if (!Array.isArray(this.bestSellers)) return;
    this.preloadedHeroImages = [];
    this.bestSellers.forEach((item) => {
      if (item.cutout) {
        const img = new Image();
        img.decoding = 'async';
        img.src = item.cutout;
        this.preloadedHeroImages.push(img);
      }
      if (item.cardBg) {
        const bgImg = new Image();
        bgImg.decoding = 'async';
        bgImg.src = item.cardBg;
        this.preloadedHeroImages.push(bgImg);
      }
    });
  }

  /* --------------------------------------------------------------------------
     RENDER ARCHED FAN CAROUSEL CARDS & DOTS
     -------------------------------------------------------------------------- */
  renderBestSellersArc() {
    if (!this.arcStage) {
      // Approved homepage: Best Sellers are rendered as a separate 5-card section (js/home-v2.js).
      // The hero keeps its own round pedestal slider + dots.
      this.cardEls = [];
      if (this.heroDotsContainer) {
        this.heroDotsContainer.innerHTML = this.bestSellers
          .map((item, idx) => `<button type="button" class="gn-hero__dot ${idx === this.selectedProductIndex ? 'is-active' : ''}" data-select-index="${idx}" aria-label="Show ${item.name}"></button>`)
          .join('');
      }
      return;
    }

    this.arcStage.innerHTML = this.bestSellers
      .map(
        (item, idx) => {
          const prod = window.gloworaStore ? window.gloworaStore.findProduct(item.id) : null;
          const pricing = window.gloworaStore ? window.gloworaStore.calculatePricing(prod || item) : null;
          const effPrice = pricing ? pricing.effectivePrice.toFixed(2) : Number(item.price).toFixed(2);
          const origPrice = (pricing && pricing.hasDiscount && pricing.originalPrice) ? pricing.originalPrice.toFixed(2) : '';
          const badgeHtml = (pricing && pricing.hasDiscount && pricing.badge) ? `<span class="sh-product-card__discount" style="margin-left:6px;font-size:0.68rem;padding:2px 7px;background:#166534;color:#fff;border-radius:999px;font-weight:700;">${pricing.badge}</span>` : '';
          const titleHtml = item.subname
            ? `<span>${item.name}</span><span class="bs-card__subname">${item.subname}</span>`
            : `<span>${item.name}</span>`;
          return `
        <article class="bs-card ${idx === this.selectedProductIndex ? 'is-center' : ''}" data-bs-index="${idx}">
          <div class="bs-card__arch">
            <div class="bs-card__slot" ${
              idx === this.selectedProductIndex ? 'data-slot="bestseller"' : ''
            }>
              <img src="${item.cutout}" alt="${item.name}" class="bs-card__cutout" loading="eager" />
            </div>
          </div>
          <h3 class="bs-card__title">${titleHtml}</h3>
          <div class="bs-card__price">
            <span class="bs-card__price-eff">₹${effPrice}</span>
            ${origPrice ? `<del class="bs-card__price-orig" style="margin-left:6px;font-size:0.82em;color:#8c8290;">₹${origPrice}</del>` : ''}
            ${badgeHtml}
          </div>
          <button type="button" class="bs-card__btn" data-bs-add="${item.id}">
            ADD TO CART
          </button>
        </article>
      `;
        }
      )
      .join('');

    this.cardEls = Array.from(this.arcStage.querySelectorAll('.bs-card'));

    // Render Hero Dots
    if (this.heroDotsContainer) {
      this.heroDotsContainer.innerHTML = this.bestSellers
        .map(
          (item, idx) => `
          <button type="button" class="gn-hero__dot ${idx === this.selectedProductIndex ? 'is-active' : ''}" data-select-index="${idx}" aria-label="Select ${item.name}"></button>
        `
        )
        .join('');
    }

    // Render Best Sellers Pagination Dots
    if (this.arcDotsContainer) {
      this.arcDotsContainer.innerHTML = this.bestSellers
        .map(
          (item, idx) => `
          <button type="button" class="gn-arc-dot ${idx === this.selectedProductIndex ? 'is-active' : ''}" data-select-index="${idx}" aria-label="Select ${item.name}"></button>
        `
        )
        .join('');
    }

    // Bind Add to Cart inside Best Seller cards
    this.arcStage.querySelectorAll('[data-bs-add]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const prodId = btn.getAttribute('data-bs-add');
        this.addToCart(prodId, btn);
      });
    });

    // Clicking a non-center card selects it and rotates it to the center peak
    this.cardEls.forEach((card) => {
      card.addEventListener('click', () => {
        const idx = parseInt(card.getAttribute('data-bs-index'), 10);
        if (idx !== this.selectedProductIndex) {
          this.selectProductByIndex(idx);
          this.resetHeroAutoSlider();
        }
      });
    });
  }

  /* --------------------------------------------------------------------------
     SYNC SELECTED PRODUCT ACROSS HERO PLINTH, FLOATING LAYER & BEST SELLERS ARC
     -------------------------------------------------------------------------- */
  selectProductByIndex(newIndex, stepDirection = null) {
    const N = this.bestSellers.length;
    const wrapped = ((newIndex % N) + N) % N;

    let slideDir = 1;
    if (stepDirection !== null) {
      this.carouselTarget += stepDirection;
      slideDir = stepDirection >= 0 ? 1 : -1;
    } else {
      // Shortest circular distance for smooth fan rotation
      let diff = wrapped - (((Math.round(this.carouselTarget) % N) + N) % N);
      if (diff > N / 2) diff -= N;
      if (diff < -N / 2) diff += N;
      this.carouselTarget = Math.round(this.carouselTarget) + diff;
      slideDir = diff >= 0 ? 1 : -1;
    }

    this.selectedProductIndex = wrapped;
    this.syncSelectedProductUI(slideDir);
  }

  syncSelectedProductUI(slideDirection = 0) {
    const activeItem = this.bestSellers[this.selectedProductIndex];
    if (!activeItem) return;

    const currentSrc = this.floatingImg ? this.floatingImg.getAttribute('src') : '';
    const shouldAnimateSlide =
      slideDirection !== 0 &&
      this.floatingImg &&
      currentSrc !== activeItem.cutout &&
      this.smoothScrollProgress < 0.65;

    if (this.heroSlideSwapTimer) {
      clearTimeout(this.heroSlideSwapTimer);
      this.heroSlideSwapTimer = null;
    }

    if (shouldAnimateSlide) {
      const dir = slideDirection >= 0 ? 1 : -1;
      const offsetPx = 0; // approved hero: products change with a smooth fade on the stone (no sliding)

      // Phase 1: Smooth slide-out of current Hero product without overlap
      this.floatingImg.style.transition = 'opacity 260ms ease';
      this.floatingImg.style.transform = 'none';
      this.floatingImg.style.opacity = '0';
      if (this.heroSlotImg) this.heroSlotImg.classList.add('is-fading'); // mobile/tablet hero image fades too

      if (this.heroSwitcherInfo) {
        this.heroSwitcherInfo.style.transition = 'transform 160ms ease, opacity 160ms ease';
        this.heroSwitcherInfo.style.transform = `translate3d(${-dir * 12}px, 0, 0)`;
        this.heroSwitcherInfo.style.opacity = '0';
      }

      this.heroSlideSwapTimer = setTimeout(() => {
        // Swap preloaded product cutout & text at midpoint (zero flicker)
        if (this.floatingImg) {
          this.floatingImg.src = activeItem.cutout;
          this.floatingImg.alt = activeItem.name;
          this.floatingImg.style.transition = 'none';
          this.floatingImg.style.transform = 'none';
          this.floatingImg.style.opacity = '0';
          void this.floatingImg.offsetWidth;

          // Phase 2: Smooth fade-in of incoming Hero product on the stone
          this.floatingImg.style.transition = 'opacity 420ms ease';
          this.floatingImg.style.transform = 'none';
          this.floatingImg.style.opacity = '1';
        }

        if (this.heroSlotImg) {
          this.heroSlotImg.src = activeItem.cutout;
          this.heroSlotImg.alt = activeItem.name;
          const slotImg = this.heroSlotImg;
          requestAnimationFrame(() => requestAnimationFrame(() => slotImg.classList.remove('is-fading')));
        }

        if (this.heroProductNameEl) {
          const prod = window.gloworaStore ? window.gloworaStore.findProduct(activeItem.id) : null;
          const pricing = window.gloworaStore ? window.gloworaStore.calculatePricing(prod || activeItem) : null;
          const heroPrice = pricing ? pricing.effectivePrice.toFixed(2) : Number(activeItem.price).toFixed(2);
          const origHeroPrice = (pricing && pricing.hasDiscount && pricing.originalPrice) ? pricing.originalPrice.toFixed(2) : '';
          const heroBadge = (pricing && pricing.hasDiscount && pricing.badge) ? pricing.badge : '';
          this.heroProductNameEl.innerHTML = `${activeItem.shortName} &mdash; <span style="color:#1f5c44;font-weight:800;">₹${heroPrice}</span>${origHeroPrice ? ` <del style="color:#8c8290;font-size:0.85em;margin-left:4px;">₹${origHeroPrice}</del>` : ''}${heroBadge ? ` <span class="sh-product-card__discount" style="margin-left:6px;font-size:0.68rem;padding:2px 7px;background:#166534;color:#fff;border-radius:999px;font-weight:700;">${heroBadge}</span>` : ''}`;
        }
        if (this.heroProductCatEl) {
          this.heroProductCatEl.textContent = activeItem.category;
        }

        if (this.heroSwitcherInfo) {
          this.heroSwitcherInfo.style.transition = 'none';
          this.heroSwitcherInfo.style.transform = `translate3d(${dir * 12}px, 0, 0)`;
          this.heroSwitcherInfo.style.opacity = '0';
          void this.heroSwitcherInfo.offsetWidth;
          this.heroSwitcherInfo.style.transition = 'transform 320ms cubic-bezier(0.22, 1, 0.36, 1), opacity 280ms ease';
          this.heroSwitcherInfo.style.transform = 'translate3d(0, 0, 0)';
          this.heroSwitcherInfo.style.opacity = '1';
        }

        this.heroSlideSwapTimer = null;
      }, 180);
    } else {
      // Immediate sync (initial render or when scrolled down into Best Sellers)
      if (this.floatingImg && currentSrc !== activeItem.cutout) {
        this.floatingImg.src = activeItem.cutout;
        this.floatingImg.alt = activeItem.name;
        this.floatingImg.style.transform = 'translate3d(0, 0, 0) scale(1)';
        this.floatingImg.style.opacity = '1';
      }
      if (this.heroSlotImg) {
        this.heroSlotImg.src = activeItem.cutout;
        this.heroSlotImg.alt = activeItem.name;
      }
      if (this.heroProductNameEl) {
        const prod = window.gloworaStore ? window.gloworaStore.findProduct(activeItem.id) : null;
        const pricing = window.gloworaStore ? window.gloworaStore.calculatePricing(prod || activeItem) : null;
        const heroPrice = pricing ? pricing.effectivePrice.toFixed(2) : Number(activeItem.price).toFixed(2);
        const origHeroPrice = (pricing && pricing.hasDiscount && pricing.originalPrice) ? pricing.originalPrice.toFixed(2) : '';
          const heroBadge = (pricing && pricing.hasDiscount && pricing.badge) ? pricing.badge : '';
        this.heroProductNameEl.innerHTML = `${activeItem.shortName} &mdash; <span style="color:#1f5c44;font-weight:800;">₹${heroPrice}</span>${origHeroPrice ? ` <del style="color:#8c8290;font-size:0.85em;margin-left:4px;">₹${origHeroPrice}</del>` : ''}${heroBadge ? ` <span class="sh-product-card__discount" style="margin-left:6px;font-size:0.68rem;padding:2px 7px;background:#166534;color:#fff;border-radius:999px;font-weight:700;">${heroBadge}</span>` : ''}`;
      }
      if (this.heroProductCatEl) {
        this.heroProductCatEl.textContent = activeItem.category;
      }
      if (this.heroSwitcherInfo) {
        this.heroSwitcherInfo.style.transform = 'translate3d(0, 0, 0)';
        this.heroSwitcherInfo.style.opacity = '1';
      }
    }

    // Update [data-slot="bestseller"] assignment to the newly selected center card
    if (this.cardEls) {
      const isMidScrollFlight =
        this.smoothScrollProgress > 0.12 &&
        this.smoothScrollProgress < 0.85 &&
        Math.abs(this.carouselTarget - this.carouselCurrent) < 0.05;
      this.cardEls.forEach((card, idx) => {
        const isCenter = idx === this.selectedProductIndex;
        card.classList.toggle('is-center', isCenter);
        const slot = card.querySelector('.bs-card__slot');
        if (slot) {
          if (isCenter) {
            slot.setAttribute('data-slot', 'bestseller');
            slot.classList.toggle('is-awaiting', isMidScrollFlight);
          } else {
            slot.removeAttribute('data-slot');
            slot.classList.remove('is-awaiting');
          }
        }
      });
    }

    // Update dots in both Hero & Best Sellers
    document.querySelectorAll('[data-select-index]').forEach((dot) => {
      const idx = parseInt(dot.getAttribute('data-select-index'), 10);
      dot.classList.toggle('is-active', idx === this.selectedProductIndex);
    });
  }

  /* --------------------------------------------------------------------------
     SINGLE ANIMATION CLOCK: LENIS + GSAP SCROLLTRIGGER + LERP LOOP
     -------------------------------------------------------------------------- */
  initSmoothScrollAndSingleClock() {
    const hasGSAP = typeof window.gsap !== 'undefined' && typeof window.ScrollTrigger !== 'undefined';
    const hasLenis = typeof window.Lenis !== 'undefined';

    if (hasGSAP) {
      window.gsap.registerPlugin(window.ScrollTrigger);
      window.gsap.ticker.lagSmoothing(0);
    }

    if (hasLenis) {
      this.lenis = new window.Lenis({
        autoRaf: false,
        duration: 1.15,
        smoothWheel: true
      });

      if (hasGSAP) {
        this.lenis.on('scroll', window.ScrollTrigger.update);
      }
    }

    if (hasGSAP) {
      this.scrollTriggerInstance = window.ScrollTrigger.create({
        trigger: '#hero',
        start: 'top top',
        endTrigger: '#best-sellers',
        end: 'center center',
        scrub: true,
        onUpdate: (self) => {
          this.targetScrollProgress = self.progress;
        }
      });

      // Single Unified Clock driving Lenis, Arched Carousel Inertia, and #floating-product Transform
      window.gsap.ticker.add((time) => {
        const dt = this.lastTickerTime ? Math.min(0.05, time - this.lastTickerTime) : 1 / 60;
        this.lastTickerTime = time;

        if (this.lenis) {
          this.lenis.raf(time * 1000);
        }

        this.tickAnimations(dt);
      });

      // Refresh ScrollTrigger on resize and after images load
      window.addEventListener('resize', () => {
        window.ScrollTrigger.refresh();
      });
      window.addEventListener('load', () => {
        window.ScrollTrigger.refresh();
      });
    } else {
      // Fallback rAF loop if CDN is offline
      const loop = (now) => {
        const time = now * 0.001;
        const dt = this.lastTickerTime ? Math.min(0.05, time - this.lastTickerTime) : 1 / 60;
        this.lastTickerTime = time;
        this.tickAnimations(dt);
        window.requestAnimationFrame(loop);
      };
      window.requestAnimationFrame(loop);
    }
  }

  tickAnimations(dt) {
    // Idle frames do nothing: only touch the page when the carousel moves, the page scrolls,
    // the window resizes or the cards change (plus a light re-check every ~0.5s for late layout shifts).
    // Same visuals as before, but the page can rest between frames, so scrolling stays smooth.
    const carouselMoving = this.carouselCurrent !== this.carouselTarget;
    const progressMoving = this.smoothScrollProgress !== this.targetScrollProgress;
    const sy = window.scrollY, vw = window.innerWidth, vh = window.innerHeight;
    this._tickN = (this._tickN || 0) + 1;
    const viewChanged = sy !== this._lastSY || vw !== this._lastVW || vh !== this._lastVH;
    const cardsChanged = this.cardEls !== this._lastCardEls;
    const periodic = this._tickN % 30 === 0;
    this._lastSY = sy; this._lastVW = vw; this._lastVH = vh; this._lastCardEls = this.cardEls;

    // 1. Frame-rate-independent damping for Arched Fan Carousel rotation
    const carouselAlpha = 1 - Math.exp(-6.2 * dt);
    this.carouselCurrent += (this.carouselTarget - this.carouselCurrent) * carouselAlpha;
    if (Math.abs(this.carouselTarget - this.carouselCurrent) < 0.0005) {
      this.carouselCurrent = this.carouselTarget;
    }
    if (carouselMoving || cardsChanged || vw !== this._carouselVW) {
      this._carouselVW = vw;
      this.updateArchedCarouselTransforms();
    }

    // 2. Frame-rate-independent damping for Scroll Handoff Progress
    const scrollAlpha = 1 - Math.exp(-16 * dt);
    this.smoothScrollProgress += (this.targetScrollProgress - this.smoothScrollProgress) * scrollAlpha;
    if (Math.abs(this.targetScrollProgress - this.smoothScrollProgress) < 0.0004) {
      this.smoothScrollProgress = this.targetScrollProgress;
    }

    if (carouselMoving || progressMoving || viewChanged || cardsChanged || periodic) {
      this.updateFloatingProductTransform(this.smoothScrollProgress);
    }
  }

  /* --------------------------------------------------------------------------
     ARCHED FAN CAROUSEL GEOMETRY (Upward Curve + Outward Rotate + Peak Scale)
     -------------------------------------------------------------------------- */
  updateArchedCarouselTransforms() {
    if (!this.cardEls || !this.cardEls.length) return;
    const N = this.bestSellers.length;
    const vw = window.innerWidth;
    const mob = vw < 768;
    const spacingX = mob ? Math.round(vw * 0.62) : vw < 1100 ? 205 : 238;
    const archDropY = vw < 768 ? 24 : 32;
    const rotFactor = vw < 768 ? 5.0 : 6.2;

    this.cardEls.forEach((card, i) => {
      // Exact circular modulo distance in [-N/2, +N/2) for endless seamless wrapping
      let rel = (((i - this.carouselCurrent) % N) + N + N / 2) % N - N / 2;

      const absRel = Math.abs(rel);
      const x = rel * spacingX;
      const y = Math.pow(absRel, 1.55) * archDropY;
      const rot = rel * rotFactor;
      const scale = mob ? Math.max(0.8, 1 - absRel * 0.16) : Math.max(0.72, 1.04 - absRel * 0.105);
      // mobile: one clear card in focus, neighbours only softly hinted at the edges
      const opacity = mob ? (absRel > 1.4 ? 0 : Math.max(0, 1 - absRel * 0.62)) : (absRel > 3.15 ? 0 : Math.max(0.25, 1 - Math.max(0, absRel - 2.1) * 0.65));
      const zIndex = Math.round(25 - absRel * 5);

      card.style.transform = `translate3d(${x.toFixed(2)}px, ${y.toFixed(2)}px, 0) scale(${scale.toFixed(4)}) rotate(${rot.toFixed(2)}deg)`;
      card.style.opacity = opacity.toFixed(3);
      card.style.zIndex = String(zIndex);
      card.style.pointerEvents = absRel > 2.6 ? 'none' : 'auto';
    });
  }

  /* --------------------------------------------------------------------------
     GPU-COMPOSITED FLOATING PRODUCT HANDOFF ([data-slot="hero"] -> [data-slot="bestseller"])
     -------------------------------------------------------------------------- */
  updateFloatingProductTransform(p) {
    if (!this.floatingEl || !this.heroSlot) return;
    if (this.floatingDocked) return; // sits inside the hero slot and scrolls with the page
    const destSlot = document.querySelector('[data-slot="bestseller"]') || this.heroSlot;
    if (destSlot === this.heroSlot) p = 0; // no fly-out: the product stays on the hero pedestal

    const heroRect = this.heroSlot.getBoundingClientRect();
    const destRect = destSlot.getBoundingClientRect();

    const clampedP = Math.min(1, p / 0.85);
    // Smooth ease-in-out curve for flight trajectory
    const easeP = clampedP < 0.5 ? 4 * clampedP * clampedP * clampedP : 1 - Math.pow(-2 * clampedP + 2, 3) / 2;

    // Subtle organic arc & tilt mid-flight (0 at p=0 and 0 at p=0.85)
    const sinArc = Math.sin(clampedP * Math.PI);
    const arcOffsetX = sinArc * -34;
    const arcLiftY = sinArc * -28;
    const rotDeg = sinArc * -6.0;

    const currentLeft = heroRect.left + (destRect.left - heroRect.left) * easeP + arcOffsetX;
    const currentTop = heroRect.top + (destRect.top - heroRect.top) * easeP + arcLiftY;
    const currentWidth = heroRect.width + (destRect.width - heroRect.width) * easeP;
    const scale = currentWidth / this.baseWidth;

    this.floatingEl.style.transform = `translate3d(${currentLeft.toFixed(2)}px, ${currentTop.toFixed(2)}px, 0) scale(${scale.toFixed(4)}) rotate(${rotDeg.toFixed(2)}deg)`;

    // Seamless handoff when docked at Best Sellers center card
    const isDocked = p >= 0.85;
    const isMidScrollFlight =
      p > 0.12 &&
      p < 0.85 &&
      Math.abs(this.carouselTarget - this.carouselCurrent) < 0.05;
    this.floatingEl.classList.toggle('is-docked', isDocked);
    destSlot.classList.toggle('is-awaiting', isMidScrollFlight);
  }

  /* --------------------------------------------------------------------------
     CAROUSEL BUTTONS, DOTS & POINTER DRAG INERTIA
     -------------------------------------------------------------------------- */
  bindCarouselInteractions() {
    if (this.heroPrevBtn) {
      this.heroPrevBtn.addEventListener('click', () => {
        this.selectProductByIndex(this.selectedProductIndex - 1, -1);
        this.resetHeroAutoSlider();
      });
    }
    if (this.heroNextBtn) {
      this.heroNextBtn.addEventListener('click', () => {
        this.selectProductByIndex(this.selectedProductIndex + 1, 1);
        this.resetHeroAutoSlider();
      });
    }
    if (this.arcPrevBtn) {
      this.arcPrevBtn.addEventListener('click', () => {
        this.selectProductByIndex(this.selectedProductIndex - 1, -1);
        this.resetHeroAutoSlider();
      });
    }
    if (this.arcNextBtn) {
      this.arcNextBtn.addEventListener('click', () => {
        this.selectProductByIndex(this.selectedProductIndex + 1, 1);
        this.resetHeroAutoSlider();
      });
    }

    // Pagination dots in Hero & Best Sellers
    document.addEventListener('click', (e) => {
      const dot = e.target.closest('[data-select-index]');
      if (dot) {
        const idx = parseInt(dot.getAttribute('data-select-index'), 10);
        this.selectProductByIndex(idx);
        this.resetHeroAutoSlider();
      }
    });

    // Touch / Pointer drag support on #gnArcStage
    if (this.arcStage) {
      let isDragging = false;
      let startX = 0;
      let startTarget = 0;

      this.arcStage.addEventListener('pointerdown', (e) => {
        if (e.target.closest('button')) return;
        isDragging = true;
        this.isDraggingArc = true;
        startX = e.clientX;
        startTarget = this.carouselTarget;
        this.arcStage.setPointerCapture(e.pointerId);
      });

      this.arcStage.addEventListener('pointermove', (e) => {
        if (!isDragging) return;
        const dx = e.clientX - startX;
        this.carouselTarget = startTarget - dx / 220;
      });

      const endDrag = () => {
        if (!isDragging) return;
        isDragging = false;
        this.isDraggingArc = false;
        const snapped = Math.round(this.carouselTarget);
        const N = this.bestSellers.length;
        this.carouselTarget = snapped;
        this.selectedProductIndex = ((snapped % N) + N) % N;
        this.syncSelectedProductUI();
        this.resetHeroAutoSlider();
      };

      this.arcStage.addEventListener('pointerup', endDrag);
      this.arcStage.addEventListener('pointercancel', endDrag);
    }
  }

  /* --------------------------------------------------------------------------
     HERO & BEST SELLERS AUTOMATIC PRODUCT SLIDER (Desktop, Tablet & Mobile)
     -------------------------------------------------------------------------- */
  initHeroAutoSlider() {
    this.startHeroAutoSlider();

    // Pause while the customer interacts with the hero (hover, keyboard focus, touch)
    const heroSection = document.getElementById('hero');
    if (heroSection) {
      heroSection.addEventListener('pointerenter', () => { this.heroAutoSlidePaused = true; });
      heroSection.addEventListener('pointerleave', () => { this.heroAutoSlidePaused = false; });
      heroSection.addEventListener('focusin', () => { this.heroAutoSlidePaused = true; });
      heroSection.addEventListener('focusout', () => { this.heroAutoSlidePaused = false; });
    }

    // Pause auto-slider only when hovering interactive buttons so watching the section never stalls
    const buttonTargets = [
      this.heroPrevBtn,
      this.heroNextBtn,
      this.arcPrevBtn,
      this.arcNextBtn,
      this.heroDotsContainer,
      this.arcDotsContainer
    ].filter(Boolean);

    buttonTargets.forEach((el) => {
      el.addEventListener('pointerenter', () => {
        this.heroAutoSlidePaused = true;
      });
      el.addEventListener('pointerleave', () => {
        this.heroAutoSlidePaused = false;
      });
    });

    // Touch swipe support on Hero stage for mobile & tablet
    if (this.heroStage) {
      let touchStartX = 0;
      let touchStartY = 0;

      this.heroStage.addEventListener(
        'touchstart',
        (e) => {
          if (!e.touches || !e.touches.length) return;
          this.heroAutoSlidePaused = true;
          touchStartX = e.touches[0].clientX;
          touchStartY = e.touches[0].clientY;
        },
        { passive: true }
      );

      this.heroStage.addEventListener(
        'touchend',
        (e) => {
          this.heroAutoSlidePaused = false;
          if (!e.changedTouches || !e.changedTouches.length) return;
          const dx = e.changedTouches[0].clientX - touchStartX;
          const dy = e.changedTouches[0].clientY - touchStartY;
          if (Math.abs(dx) > 36 && Math.abs(dx) > Math.abs(dy)) {
            if (dx < 0) {
              this.selectProductByIndex(this.selectedProductIndex + 1, 1);
            } else {
              this.selectProductByIndex(this.selectedProductIndex - 1, -1);
            }
            this.resetHeroAutoSlider();
          }
        },
        { passive: true }
      );
    }

    // Pause when browser tab is inactive to prevent stacked transitions
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) {
        this.stopHeroAutoSlider();
      } else {
        this.resetHeroAutoSlider();
      }
    });
  }

  startHeroAutoSlider() {
    this.stopHeroAutoSlider();
    // Reduced motion: no automatic carousel (customers use the dots instead)
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    this.heroAutoSlideTimer = window.setInterval(() => {
      if (this.heroAutoSlidePaused || this.isDraggingArc || document.hidden) return;
      this.selectProductByIndex(this.selectedProductIndex + 1, 1);
    }, this.heroAutoSlideDelay);
  }

  stopHeroAutoSlider() {
    if (this.heroAutoSlideTimer) {
      window.clearInterval(this.heroAutoSlideTimer);
      this.heroAutoSlideTimer = null;
    }
  }

  resetHeroAutoSlider() {
    this.startHeroAutoSlider();
  }

  /* --------------------------------------------------------------------------
     COMPLETE 12-CATEGORY CATALOGUE & SKIN SUITABILITY ENGINE
     -------------------------------------------------------------------------- */
  getFilteredProducts() {
    if (this.activeFilterType === 'all' || this.activeFilterValue === 'all') {
      return this.products;
    }
    if (this.activeFilterType === 'category') {
      return this.products.filter((p) => p.category === this.activeFilterValue);
    }
    if (this.activeFilterType === 'skintype') {
      if (this.activeFilterValue === 'Sensitive') {
        return this.products.filter((p) => p.sensitiveSafe === true);
      }
      return this.products.filter((p) => p.skinTypes.includes(this.activeFilterValue));
    }
    if (this.activeFilterType === 'concern') {
      return this.products.filter((p) => p.concerns.includes(this.activeFilterValue));
    }
    return this.products;
  }

  renderProducts() {
    const grid = document.querySelector('#shProductGrid');
    const statusLabel = document.querySelector('#shCatalogStatusText');
    if (!grid) return;

    const filtered = this.getFilteredProducts();
    if (statusLabel) {
      statusLabel.textContent =
        this.activeFilterValue === 'all'
          ? `Showing all ${this.products.length} nature-inspired products across 12 categories`
          : `Filtered by ${this.activeFilterType.toUpperCase()}: "${this.activeFilterValue}" (${filtered.length} products)`;
    }

    grid.innerHTML = filtered
      .map((p) => {
        const suitabilityClass = p.sensitiveSafe ? 'sh-suitability-note--safe' : 'sh-suitability-note--warn';
        const suitabilityIcon = p.sensitiveSafe ? '✓' : '•';
        const suitabilityText = p.sensitiveSafe
          ? 'Suitable for Sensitive Skin'
          : 'Not Suitable for Sensitive Skin';

        const pricing = window.gloworaStore ? window.gloworaStore.calculatePricing(p) : null;
        const salePrice = pricing ? pricing.effectivePrice : (p.offerPrice || p.salePrice || p.cartPrice || p.price);
        const mrp = pricing ? pricing.originalPrice : (p.mrp || p.regularPrice);
        let priceHtml = '';
        let discountBadge = '';
        if (pricing && pricing.hasDiscount && mrp) {
          discountBadge = `<span class="sh-product-card__discount ${pricing.badgeClass || ''}">${pricing.badge}</span>`;
          priceHtml = `
            <div class="sh-price-block">
              <span class="sh-price-offer">₹${Number(salePrice).toFixed(2)}</span>
              <del class="sh-price-mrp">₹${Number(mrp).toFixed(2)}</del>
              <span class="sh-product-card__discount" style="margin-left:6px;font-size:0.7rem;padding:2px 7px;background:#166534;color:#fff;border-radius:999px;font-weight:700;">${pricing.badge}</span>
            </div>
          `;
        } else if (mrp && salePrice && mrp > salePrice) {
          const pct = Math.round(((mrp - salePrice) / mrp) * 100);
          discountBadge = `<span class="sh-product-card__discount">Save ${pct}%</span>`;
          priceHtml = `
            <div class="sh-price-block">
              <span class="sh-price-offer">₹${Number(salePrice).toFixed(2)}</span>
              <del class="sh-price-mrp">₹${Number(mrp).toFixed(2)}</del>
            </div>
          `;
        } else if (salePrice) {
          priceHtml = `
            <div class="sh-price-block">
              <span class="sh-price-offer">₹${Number(salePrice).toFixed(2)}</span>
            </div>
          `;
        } else {
          priceHtml = `<span class="sh-price-enquire">Enquire on WhatsApp</span>`;
        }

        const thumbsHtml =
          p.gallery && p.gallery.length > 1
            ? `<div class="sh-product-card__thumbs">
                ${p.gallery
                  .map(
                    (imgUrl, idx) => `
                  <button type="button" class="sh-product-card__thumb-btn ${idx === 0 ? 'is-active' : ''}" data-card-thumb="${imgUrl}" aria-label="View angle ${idx + 1}">
                    <img src="${imgUrl}" alt="" loading="lazy" />
                  </button>
                `
                  )
                  .join('')}
              </div>`
            : '';

        return `
          <article class="sh-product-card" id="product-${p.id}">
            ${window.shHeartBtn ? window.shHeartBtn(p.id) : ''}
            <div class="sh-product-card__media">
              <img src="${p.image}" alt="${p.name}" class="sh-product-card__img" loading="lazy" />
              <div class="sh-product-card__badges">
                <span class="sh-product-card__cat-tag">${p.category}</span>
                ${discountBadge}
              </div>
              ${thumbsHtml}
            </div>

            <div class="sh-product-card__body">
              <div class="sh-product-card__meta-row">
                <span class="sh-product-card__size">Size: ${p.size}</span>
                <div class="sh-product-card__skintypes">
                  ${(Array.isArray(p.skinTypes) ? p.skinTypes : []).map((st) => `<span class="sh-skin-chip">${st} Skin</span>`).join('')}
                </div>
              </div>

              <h3 class="sh-product-card__title">
                <a href="product/product-detail.html?id=${encodeURIComponent(p.id)}" class="gw-card-title-link">${p.name}</a>
              </h3>
              <p class="sh-product-card__desc">${p.description}</p>

              <div class="sh-suitability-note ${suitabilityClass}">
                <span aria-hidden="true">${suitabilityIcon}</span>
                <span>${suitabilityText}</span>
              </div>

              <div class="sh-product-card__footer">
                ${priceHtml}
              </div>

              <div class="sh-product-card__actions-dual">
                <a href="product/product-detail.html?id=${encodeURIComponent(p.id)}" class="gw-view-details-btn">
                  View Details
                </a>
                <button type="button" class="sh-add-btn" data-add-to-bag="${p.id}">
                  + Add to Cart
                </button>
              </div>
            </div>
          </article>
        `;
      })
      .join('');

    grid.querySelectorAll('[data-card-thumb]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const card = btn.closest('.sh-product-card');
        const mainImg = card.querySelector('.sh-product-card__img');
        const newSrc = btn.getAttribute('data-card-thumb');
        if (mainImg && newSrc) mainImg.src = newSrc;
        card.querySelectorAll('.sh-product-card__thumb-btn').forEach((b) => b.classList.remove('is-active'));
        btn.classList.add('is-active');
      });
    });

    grid.querySelectorAll('[data-add-to-bag]').forEach((btn) => {
      btn.addEventListener('click', () => {
        this.addToCart(btn.getAttribute('data-add-to-bag'), btn);
      });
    });

    if (window.ScrollTrigger) {
      window.ScrollTrigger.refresh();
    }
  }

  bindFilterControls() {
    document.querySelectorAll('[data-filter-btn]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const type = btn.getAttribute('data-filter-type');
        const value = btn.getAttribute('data-filter-value');
        this.applyFilter(type, value);
      });
    });
  }

  bindHeaderCustomEvents() {
    window.addEventListener('shine:filter', (e) => {
      const { type, value } = e.detail;
      this.applyFilter(type, value);
      const catalogSection = document.querySelector('#catalog-section');
      if (catalogSection) {
        catalogSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });

    window.addEventListener('shine:select-product', (e) => {
      const { id } = e.detail;
      this.applyFilter('all', 'all');
      setTimeout(() => {
        const card = document.querySelector(`#product-${id}`);
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }, 120);
    });
  }

  applyFilter(type, value) {
    this.activeFilterType = type;
    this.activeFilterValue = value;
    document.querySelectorAll('[data-filter-btn]').forEach((btn) => {
      const isMatch =
        btn.getAttribute('data-filter-type') === type &&
        btn.getAttribute('data-filter-value') === value;
      btn.classList.toggle('is-active', isMatch);
    });
    this.renderProducts();
  }

  /* --------------------------------------------------------------------------
     PINCODE-BASED COURIER SELECTION & STATE-WISE SHIPPING CALCULATOR
     -------------------------------------------------------------------------- */
  detectRegionFromPincode(pincode) {
    const clean = String(pincode).trim();
    if (!/^\d{6}$/.test(clean)) return null;
    const prefix2 = parseInt(clean.slice(0, 2), 10);
    const prefix3 = parseInt(clean.slice(0, 3), 10);

    if ((prefix3 >= 600 && prefix3 <= 643) || prefix3 === 605 || prefix3 === 609) {
      const isPondi = clean.startsWith('605') || clean.startsWith('609609');
      return {
        state: isPondi ? 'Puducherry (Pondicherry)' : 'Tamil Nadu',
        zone: 'TN',
        couriers: ['ST Courier', 'French Express', 'Professional Courier', 'DTDC', 'India Post'],
        baseCharge: 60,
        indiaPostBase: 70,
        extraPer700g: 30
      };
    }

    if (
      (prefix3 >= 670 && prefix3 <= 695) ||
      (prefix3 >= 560 && prefix3 <= 591) ||
      (prefix3 >= 500 && prefix3 <= 535)
    ) {
      let stateName = 'South India (KL / KA / AP / TS)';
      if (prefix3 >= 670 && prefix3 <= 695) stateName = 'Kerala';
      else if (prefix3 >= 560 && prefix3 <= 591) stateName = 'Karnataka';
      else if (prefix2 === 50) stateName = 'Telangana';
      else stateName = 'Andhra Pradesh';

      return {
        state: stateName,
        zone: 'SOUTH',
        couriers: ['Professional Courier', 'DTDC', 'India Post'],
        baseCharge: 90,
        indiaPostBase: 90,
        extraPer700g: 30
      };
    }

    if (prefix2 >= 11 && prefix2 <= 85) {
      return {
        state: 'Other States (North India / Rest of India)',
        zone: 'REST',
        couriers: ['Professional Courier', 'DTDC', 'India Post'],
        baseCharge: 150,
        indiaPostBase: 150,
        extraPer700g: 50
      };
    }
    return null;
  }

  calculateShippingFee(regionInfo, courierName, weightGrams) {
    if (!regionInfo) return 0;
    const base =
      regionInfo.zone === 'TN' && courierName === 'India Post'
        ? regionInfo.indiaPostBase
        : regionInfo.baseCharge;
    const w = Math.max(0, Number(weightGrams) || 0);
    if (w <= 700) return base;
    const incrementsOf700g = Math.ceil((w - 700) / 700);
    return base + incrementsOf700g * regionInfo.extraPer700g;
  }

  initShippingAndTracking() {
    const pinInput = document.querySelector('#shPincodeInput');
    const weightInput = document.querySelector('#shWeightInput');
    const courierContainer = document.querySelector('#shCourierOptions');
    const shippingSummary = document.querySelector('#shShippingResult');

    const updateShippingCalculator = () => {
      if (!pinInput || !weightInput || !courierContainer || !shippingSummary) return;
      const pin = pinInput.value.trim();
      const weight = parseFloat(weightInput.value) || 500;
      const region = this.detectRegionFromPincode(pin);

      if (!region) {
        courierContainer.innerHTML = `<span class="sh-product-card__size">Enter a valid 6-digit Indian PIN code (e.g., 600001, 560001, 110001).</span>`;
        shippingSummary.innerHTML = `<strong>Waiting for valid 6-digit PIN code...</strong>`;
        return;
      }

      if (!region.couriers.includes(this.selectedCourier)) {
        this.selectedCourier = region.couriers[0];
      }

      courierContainer.innerHTML = region.couriers
        .map(
          (c) => `
          <button type="button" class="sh-courier-option ${c === this.selectedCourier ? 'is-selected' : ''}" data-select-courier="${c}">
            ${c}
          </button>
        `
        )
        .join('');

      courierContainer.querySelectorAll('[data-select-courier]').forEach((btn) => {
        btn.addEventListener('click', () => {
          this.selectedCourier = btn.getAttribute('data-select-courier');
          updateShippingCalculator();
        });
      });

      const totalShipping = this.calculateShippingFee(region, this.selectedCourier, weight);
      const excessGrams = Math.max(0, Math.round((weight - 700) * 10000) / 10000);
      const increments = excessGrams > 0 ? Math.ceil(excessGrams / 700) : 0;

      shippingSummary.innerHTML = `
        <div><strong>Detected State / Region:</strong> ${region.state}</div>
        <div><strong>Selected Courier:</strong> ${this.selectedCourier}</div>
        <div><strong>Parcel Weight:</strong> ${weight} g ${
          increments > 0
            ? `(Exceeds 700 g by ${excessGrams} g &rarr; +${increments} &times; 700g slab at ₹${region.extraPer700g}/slab)`
            : '(Within 700 g Base Slab)'
        }</div>
        <div class="sh-shipping-total-highlight">
          <strong>Calculated Shipping Charge: ₹${totalShipping}</strong>
        </div>
      `;
    };

    if (pinInput && weightInput) {
      pinInput.addEventListener('input', updateShippingCalculator);
      weightInput.addEventListener('input', updateShippingCalculator);
      updateShippingCalculator();
    }

    const trackBtn = document.querySelector('#shTrackSubmitBtn');
    const trackIdInput = document.querySelector('#shTrackingIdInput');
    const trackCourierSelect = document.querySelector('#shTrackingCourierSelect');
    const trackOutput = document.querySelector('#shTrackingOutput');

    const courierUrls = {
      'ST Courier': 'https://stcourier.com/track/shipment',
      'French Express': 'https://frenchexpress.in/',
      'Professional Courier': 'https://www.tpcindia.com/',
      'DTDC': 'https://www.dtdc.in/trace.asp',
      'India Post': 'https://www.indiapost.gov.in/_layouts/15/dop.portal.tracking/trackconsignment.aspx'
    };

    if (trackBtn && trackIdInput && trackCourierSelect && trackOutput) {
      trackBtn.addEventListener('click', () => {
        const tid = trackIdInput.value.trim() || 'SH202688419IN';
        const courier = trackCourierSelect.value;
        const targetUrl = courierUrls[courier] || courierUrls['ST Courier'];

        trackOutput.innerHTML = `
          <div class="sh-shipping-result">
            <div><strong>Consignment / Tracking ID:</strong> <a href="${targetUrl}" target="_blank" rel="noopener noreferrer">${tid} &nearr;</a></div>
            <div><strong>Courier Partner:</strong> ${courier}</div>
            <div class="sh-tracking-cta-wrap">
              <a href="${targetUrl}" target="_blank" rel="noopener noreferrer" class="sh-add-btn sh-tracking-link-btn">
                Proceed to ${courier} Live Tracking Portal &rarr;
              </a>
            </div>
          </div>
        `;
      });
    }

    window.addEventListener('shine:open-tracking', () => {
      const section = document.querySelector('#shipping-tracking-section');
      if (section) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  /* --------------------------------------------------------------------------
     SHOPPING BAG DRAWER
     -------------------------------------------------------------------------- */
  initCartDrawer() {
    this.cartDrawer = document.querySelector('#shCartDrawer');
    this.cartCloseBtn = document.querySelector('#shCartCloseBtn');
    this.cartItemsContainer = document.querySelector('#shCartItems');
    this.cartBadge = document.querySelector('#shCartCountBadge');
    this.cartSubtotalEl = document.querySelector('#shCartSubtotal');
    this.cartWeightEl = document.querySelector('#shCartWeight');

    window.addEventListener('shine:open-cart', () => this.openCart());
    if (this.cartCloseBtn) {
      this.cartCloseBtn.addEventListener('click', () => this.closeCart());
    }
    this.renderCart();
  }

  openCart() {
    if (this.cartDrawer) {
      this.cartDrawer.classList.add('is-open');
      this.cartDrawer.setAttribute('aria-hidden', 'false');
    }
  }

  closeCart() {
    if (this.cartDrawer) {
      this.cartDrawer.classList.remove('is-open');
      this.cartDrawer.setAttribute('aria-hidden', 'true');
    }
  }

  addToCart(prodId, triggerEl = null) {
    if (window.gloworaStore) {
      window.gloworaStore.addToCart(prodId, 1, null, triggerEl);
      return;
    }
    const product = this.products.find((p) => p.id === prodId);
    if (!product) return;

    const existing = this.cart.find((item) => item.product.id === prodId);
    if (existing) {
      existing.qty += 1;
    } else {
      this.cart.push({ product, qty: 1 });
    }
    this.renderCart();
    this.openCart();
  }

  updateQty(prodId, delta) {
    const idx = this.cart.findIndex((item) => item.product.id === prodId);
    if (idx === -1) return;
    this.cart[idx].qty += delta;
    if (this.cart[idx].qty <= 0) {
      this.cart.splice(idx, 1);
    }
    this.renderCart();
  }

  renderCart() {
    const totalCount = this.cart.reduce((sum, i) => sum + i.qty, 0);
    if (this.cartBadge) this.cartBadge.textContent = String(totalCount);
    if (!this.cartItemsContainer) return;

    if (this.cart.length === 0) {
      this.cartItemsContainer.innerHTML = `
        <p class="sh-product-card__desc sh-cart-empty-msg">
          Your botanical shopping bag is empty. Add items from Our Best Sellers or the 12 Collections!
        </p>
      `;
      if (this.cartSubtotalEl) this.cartSubtotalEl.textContent = '₹0';
      if (this.cartWeightEl) this.cartWeightEl.textContent = '0 g';
      return;
    }

    let subtotal = 0;
    let totalWeight = 0;

    this.cartItemsContainer.innerHTML = this.cart
      .map(({ product, qty }) => {
        const linePrice = (product.offerPrice || 0) * qty;
        subtotal += linePrice;
        totalWeight += (product.weightGrams || 100) * qty;

        return `
          <div class="sh-cart-item">
            <img src="${product.image}" alt="${product.name}" class="sh-cart-item__img" />
            <div class="sh-cart-item__info">
              <span class="sh-cart-item__name">${product.name}</span>
              <span class="sh-cart-item__sub">₹${product.offerPrice || 150} &bull; ${product.size}</span>
            </div>
            <div class="sh-cart-item__qty">
              <button type="button" class="sh-qty-btn" data-cart-qty="${product.id}" data-delta="-1" aria-label="Decrease quantity">-</button>
              <span>${qty}</span>
              <button type="button" class="sh-qty-btn" data-cart-qty="${product.id}" data-delta="1" aria-label="Increase quantity">+</button>
            </div>
          </div>
        `;
      })
      .join('');

    if (this.cartSubtotalEl) this.cartSubtotalEl.textContent = `₹${subtotal}`;
    if (this.cartWeightEl) this.cartWeightEl.textContent = `${totalWeight} g`;

    const weightInput = document.querySelector('#shWeightInput');
    if (weightInput && totalWeight > 0) {
      weightInput.value = String(totalWeight);
      weightInput.dispatchEvent(new Event('input'));
    }

    this.cartItemsContainer.querySelectorAll('[data-cart-qty]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = btn.getAttribute('data-cart-qty');
        const delta = parseInt(btn.getAttribute('data-delta'), 10);
        this.updateQty(id, delta);
      });
    });
  }
}

function initGreenlakeApp() {
  if (!window.greenlakeApp) {
    window.greenlakeApp = new GreenlakeLandingController();
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initGreenlakeApp);
} else {
  initGreenlakeApp();
}


/* ============================================================================
   4. CREATIVE SECTIONS 01–11 INTERACTIVE 3D, GSAP PARALLAX & UI CONTROLLER
   (Preserves Navigation Bar, Hero & Best Sellers 100% Untouched)
   ============================================================================ */
class CreativeSectionsController {
  constructor() {
    this.init();
  }

  init() {
    this.init3dShowcase();
    this.initPortalTilt();
    this.initHairCareSanctuary();
    this.initTestimonialsCarousel();
    this.initNewsletterForm();
    this.bindGlobalAddToBagButtons();
    this.initGsapScrollAnimations();
    this.initAlternatingScrollText();
    this.initIndexPremiumExperience();
  }

  /* 1. Interactive 3D Beauty Showcase (Continuous 3D Rotation + Volumetric Parallax + Mouse/Touch Tilt) */
  init3dShowcase() {
    const stage = document.querySelector('#nx3dStage');
    const rig = document.querySelector('#nx3dTiltRig');
    const bottleWrap = document.querySelector('#nx3dBottleWrap') || document.querySelector('.nx-3d-bottle-wrap');
    const bottleImg = document.querySelector('#nx3dBottleImg');
    const depthImg = document.querySelector('#nx3dBottleDepthImg');
    const pedestalGlow = document.querySelector('.nx-3d-pedestal-glow');
    const activeTitle = document.querySelector('#nx3dActiveTitle');
    const activeSub = document.querySelector('#nx3dActiveSub');
    const addBtn = document.querySelector('#nx3dAddBtn');
    const switchBtns = Array.from(document.querySelectorAll('[data-3d-cutout]'));

    if (!stage || !rig || !bottleWrap) return;

    const prefersReducedMotion =
      window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    let isPointerInside = false;
    let pointerNX = 0;
    let pointerNY = 0;
    let curRotX = 0;
    let curRotY = 0;
    let curBottleRotY = 0;
    let curBottleRotX = 0;
    let curBottleRotZ = 0;
    let curFloatY = 0;
    let spinBoostY = 0;
    let lastTime = performance.now();

    const updatePointerFromClient = (clientX, clientY) => {
      const rect = stage.getBoundingClientRect();
      if (!rect.width || !rect.height) return;
      pointerNX = Math.max(-0.65, Math.min(0.65, (clientX - rect.left) / rect.width - 0.5));
      pointerNY = Math.max(-0.65, Math.min(0.65, (clientY - rect.top) / rect.height - 0.5));
    };

    stage.addEventListener('pointerenter', () => {
      isPointerInside = true;
      rig.classList.add('is-interacting');
    });

    stage.addEventListener('pointermove', (e) => {
      isPointerInside = true;
      rig.classList.add('is-interacting');
      updatePointerFromClient(e.clientX, e.clientY);
    });

    stage.addEventListener('pointerleave', () => {
      isPointerInside = false;
      rig.classList.remove('is-interacting');
      pointerNX = 0;
      pointerNY = 0;
    });

    // Mobile & tablet touch interaction
    stage.addEventListener(
      'touchstart',
      (e) => {
        if (!e.touches || !e.touches.length) return;
        isPointerInside = true;
        rig.classList.add('is-interacting');
        updatePointerFromClient(e.touches[0].clientX, e.touches[0].clientY);
      },
      { passive: true }
    );

    stage.addEventListener(
      'touchmove',
      (e) => {
        if (!e.touches || !e.touches.length) return;
        updatePointerFromClient(e.touches[0].clientX, e.touches[0].clientY);
      },
      { passive: true }
    );

    stage.addEventListener(
      'touchend',
      () => {
        isPointerInside = false;
        rig.classList.remove('is-interacting');
        pointerNX = 0;
        pointerNY = 0;
      },
      { passive: true }
    );

    // Continuous 60fps 3D orbital rotation + volumetric parallax loop
    const animate3dLab = (now) => {
      // performance: skip all work while the 3D product is off screen or the tab is hidden
      const vr = bottleWrap.getBoundingClientRect();
      if (document.hidden || vr.bottom < -100 || vr.top > window.innerHeight + 100) { lastTime = now; window.requestAnimationFrame(animate3dLab); return; }
      const dt = Math.min(0.05, (now - lastTime) * 0.001 || 1 / 60);
      lastTime = now;
      const t = now * 0.001;

      // Decay specimen-switch 360 spin boost smoothly
      spinBoostY *= Math.exp(-6.5 * dt);
      if (Math.abs(spinBoostY) < 0.05) spinBoostY = 0;

      // Autonomous 3D orbital rotation & levitation when not reduced-motion
      const autoRotY = prefersReducedMotion ? 0 : Math.sin(t * 1.15) * 20 + Math.cos(t * 0.55) * 6;
      const autoRotX = prefersReducedMotion ? 0 : Math.cos(t * 0.85) * 6.5;
      const autoRotZ = prefersReducedMotion ? 0 : Math.sin(t * 0.72) * 2.8;
      const targetFloatY = prefersReducedMotion ? 0 : Math.sin(t * 1.65) * -10;

      const targetRigRotY = isPointerInside ? pointerNX * 32 + autoRotY * 0.25 : autoRotY * 0.55;
      const targetRigRotX = isPointerInside ? -pointerNY * 20 + autoRotX * 0.25 : autoRotX * 0.55;

      const targetBottleRotY = (isPointerInside ? pointerNX * 36 : autoRotY) + spinBoostY;
      const targetBottleRotX = isPointerInside ? -pointerNY * 18 : autoRotX;
      const targetBottleRotZ = isPointerInside ? pointerNX * -4.5 : autoRotZ;

      const alpha = 1 - Math.exp(-7.5 * dt);
      curRotX += (targetRigRotX - curRotX) * alpha;
      curRotY += (targetRigRotY - curRotY) * alpha;
      curBottleRotY += (targetBottleRotY - curBottleRotY) * alpha;
      curBottleRotX += (targetBottleRotX - curBottleRotX) * alpha;
      curBottleRotZ += (targetBottleRotZ - curBottleRotZ) * alpha;
      curFloatY += (targetFloatY - curFloatY) * alpha;

      rig.style.transform = `rotateX(${curRotX.toFixed(2)}deg) rotateY(${curRotY.toFixed(2)}deg)`;

      bottleWrap.style.transform = `translate3d(0, ${curFloatY.toFixed(2)}px, 45px) rotateX(${curBottleRotX.toFixed(2)}deg) rotateY(${curBottleRotY.toFixed(2)}deg) rotateZ(${curBottleRotZ.toFixed(2)}deg)`;

      // Volumetric 3D depth rim shifts in opposite parallax to create cylindrical glass thickness
      if (depthImg) {
        const depthOffsetX = (-curBottleRotY * 0.36).toFixed(2);
        const depthOffsetY = (-curBottleRotX * 0.3).toFixed(2);
        depthImg.style.transform = `translate3d(${depthOffsetX}px, ${depthOffsetY}px, -14px) scale(0.975)`;
      }

      // Dynamic cylindrical glass reflection sweep
      const sheenPct = Math.max(15, Math.min(85, 50 + curBottleRotY * 1.15));
      const sheenAlpha = isPointerInside ? 0.62 : 0.42 + Math.abs(Math.sin(t * 1.15)) * 0.16;
      bottleWrap.style.setProperty('--sheen-x', `${sheenPct.toFixed(1)}%`);
      bottleWrap.style.setProperty('--sheen-opacity', sheenAlpha.toFixed(2));

      // Sync floor pedestal shadow & glow ring with bottle levitation height
      if (pedestalGlow) {
        const glowScale = 1 - curFloatY * 0.008;
        pedestalGlow.style.transform = `scale(${glowScale.toFixed(3)})`;
      }

      window.requestAnimationFrame(animate3dLab);
    };

    window.requestAnimationFrame(animate3dLab);

    // Specimen switcher with 3D Y-axis spin handoff
    switchBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        switchBtns.forEach((b) => b.classList.remove('is-active'));
        btn.classList.add('is-active');

        const cutout = btn.getAttribute('data-3d-cutout');
        const name = btn.getAttribute('data-3d-name');
        const sub = btn.getAttribute('data-3d-sub');
        const prodId = btn.getAttribute('data-3d-id');

        spinBoostY = 180;
        if (bottleImg && cutout) {
          setTimeout(() => {
            bottleImg.src = cutout;
            bottleImg.alt = name || '3D Showcase Product';
            if (depthImg) depthImg.src = cutout;
          }, 120);
        }
        if (activeTitle && name) activeTitle.textContent = name;
        if (activeSub && sub) activeSub.textContent = sub;
        if (addBtn && prodId) addBtn.setAttribute('data-add-to-bag', prodId);
      });
    });
  }

  /* 2. Magnetic 3D Hover Tilt on Sculptural Category Portals */
  initPortalTilt() {
    document.querySelectorAll('[data-nx-tilt]').forEach((portal) => {
      portal.addEventListener('pointermove', (e) => {
        if (window.innerWidth <= 768) return;
        const rect = portal.getBoundingClientRect();
        const x = (e.clientX - rect.left) / rect.width - 0.5;
        const y = (e.clientY - rect.top) / rect.height - 0.5;
        portal.style.transform = `perspective(900px) rotateX(${(-y * 6).toFixed(2)}deg) rotateY(${(x * 6).toFixed(2)}deg) translateY(-4px)`;
      });

      portal.addEventListener('pointerleave', () => {
        portal.style.transform = '';
      });
    });
  }

  /* 3. Hair Care Experience 3-Step Interactive Theatre */
  initHairCareSanctuary() {
    const steps = Array.from(document.querySelectorAll('.nx-hair-step'));
    const stageEl = document.querySelector('.nx-haircare__stage');
    const stageImg = document.querySelector('#nxHairStageImg');
    const stageStep = document.querySelector('#nxHairStageStep');
    const stageTitle = document.querySelector('#nxHairStageTitle');
    let swapTimer = null;

    // Preload all 3 ritual step images so switching never flickers or shifts layout
    steps.forEach((stepEl) => {
      const url = stepEl.getAttribute('data-hair-img');
      if (url) {
        const preload = new Image();
        preload.decoding = 'async';
        preload.src = url;
      }
    });

    if (stageEl && stageImg) {
      const initialImg = stageImg.getAttribute('src');
      if (initialImg) {
        stageEl.style.setProperty('--hair-stage-bg', `url("${encodeURI(initialImg)}")`);
      }
    }

    steps.forEach((stepEl) => {
      const activate = () => {
        steps.forEach((s) => s.classList.remove('is-active'));
        stepEl.classList.add('is-active');

        const newImg = stepEl.getAttribute('data-hair-img');
        const newPos = stepEl.getAttribute('data-hair-pos') || 'center 44%';
        const stepLabel = stepEl.getAttribute('data-hair-step');
        const titleLabel = stepEl.getAttribute('data-hair-title');

        if (stageStep && stepLabel) stageStep.textContent = stepLabel;
        if (stageTitle && titleLabel) stageTitle.textContent = titleLabel;

        if (stageEl && newImg) {
          stageEl.style.setProperty('--hair-stage-bg', `url("${encodeURI(newImg)}")`);
        }
        if (stageEl) {
          stageEl.style.setProperty('--hair-stage-pos', newPos);
        }

        if (stageImg && newImg && stageImg.getAttribute('src') !== newImg) {
          if (swapTimer) {
            clearTimeout(swapTimer);
            swapTimer = null;
          }
          if (stageEl) {
            stageEl.classList.remove('is-swapping');
            void stageEl.offsetWidth;
            stageEl.classList.add('is-swapping');
          }
          stageImg.style.opacity = '0.35';
          swapTimer = setTimeout(() => {
            stageImg.src = newImg;
            stageImg.style.opacity = '1';
            swapTimer = null;
          }, 130);
        }
      };

      stepEl.addEventListener('click', activate);
      stepEl.addEventListener('mouseenter', () => {
        if (window.innerWidth > 900) activate();
      });
    });
  }

  /* 4. Customer Love & Testimonials Horizontal Carousel (With Seamless Auto-Slide) */
  initTestimonialsCarousel() {
    const track = document.querySelector('#nxReviewsTrack');
    const prevBtn = document.querySelector('#nxRevPrevBtn');
    const nextBtn = document.querySelector('#nxRevNextBtn');
    const section = document.querySelector('#customer-love');
    if (!track) return;

    const origCards = Array.from(track.querySelectorAll('.nx-review-card'));
    const totalOrig = origCards.length;
    if (totalOrig === 0) return;

    // Clone original cards once for seamless infinite loop across Desktop (4-up), Tablet (2-up), and Mobile (1-up)
    if (!track.querySelector('[data-review-clone]')) {
      origCards.forEach((card) => {
        const clone = card.cloneNode(true);
        clone.setAttribute('data-review-clone', 'true');
        clone.setAttribute('aria-hidden', 'true');
        track.appendChild(clone);
      });
    }

    let currentIndex = 0;
    let isPaused = false;
    let autoTimer = null;
    let wrapResetTimer = null;
    const autoDelay = 3200;

    const getStepWidth = () => {
      const firstCard = track.querySelector('.nx-review-card');
      if (!firstCard) return 320;
      const styles = window.getComputedStyle(track);
      const gap = parseFloat(styles.columnGap || styles.gap || '21.6') || 21.6;
      return firstCard.getBoundingClientRect().width + gap;
    };

    const slideToIndex = (index, smooth = true) => {
      const stepW = getStepWidth();
      track.style.scrollBehavior = smooth ? 'smooth' : 'auto';
      track.scrollLeft = index * stepW;
    };

    const stepNext = () => {
      if (wrapResetTimer) {
        clearTimeout(wrapResetTimer);
        wrapResetTimer = null;
      }
      currentIndex += 1;
      slideToIndex(currentIndex, true);

      // Once we slide onto the first set of clones, silently reset back to index 0 after smooth scroll finishes
      if (currentIndex >= totalOrig) {
        wrapResetTimer = setTimeout(() => {
          currentIndex = currentIndex % totalOrig;
          slideToIndex(currentIndex, false);
          wrapResetTimer = null;
        }, 560);
      }
    };

    const stepPrev = () => {
      if (wrapResetTimer) {
        clearTimeout(wrapResetTimer);
        wrapResetTimer = null;
      }
      if (currentIndex <= 0) {
        // Silently jump to clone start and smoothly scroll back 1 card
        currentIndex = totalOrig;
        slideToIndex(currentIndex, false);
        void track.offsetWidth;
      }
      currentIndex -= 1;
      slideToIndex(currentIndex, true);
    };

    const startAutoSlide = () => {
      stopAutoSlide();
      autoTimer = window.setInterval(() => {
        if (isPaused || document.hidden) return;
        stepNext();
      }, autoDelay);
    };

    const stopAutoSlide = () => {
      if (autoTimer) {
        window.clearInterval(autoTimer);
        autoTimer = null;
      }
    };

    if (prevBtn) {
      prevBtn.addEventListener('click', () => {
        stepPrev();
        startAutoSlide();
      });
    }

    if (nextBtn) {
      nextBtn.addEventListener('click', () => {
        stepNext();
        startAutoSlide();
      });
    }

    // Pause on hover over cards or navigation controls, resume on leave
    const hoverTargets = [track, prevBtn, nextBtn].filter(Boolean);
    hoverTargets.forEach((el) => {
      el.addEventListener('pointerenter', () => {
        isPaused = true;
      });
      el.addEventListener('pointerleave', () => {
        isPaused = false;
      });
      el.addEventListener(
        'touchstart',
        () => {
          isPaused = true;
        },
        { passive: true }
      );
      el.addEventListener(
        'touchend',
        () => {
          isPaused = false;
        },
        { passive: true }
      );
    });

    window.addEventListener('resize', () => {
      slideToIndex(currentIndex, false);
    });

    document.addEventListener('visibilitychange', () => {
      if (document.hidden) {
        stopAutoSlide();
      } else {
        startAutoSlide();
      }
    });

    startAutoSlide();
  }

  /* 5. Newsletter Experience Subscription Handler */
  initNewsletterForm() {
    const form = document.querySelector('#nxNewsletterForm');
    const emailInput = document.querySelector('#nxNewsletterEmail');
    const feedback = document.querySelector('#nxNewsletterFeedback');
    if (!form || !emailInput || !feedback) return;

    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const email = emailInput.value.trim();
      if (!email || !email.includes('@')) {
        feedback.textContent = 'Please enter a valid email address to join the Greenlake Inner Circle.';
        return;
      }
      feedback.textContent = `Thank you! ${email} is now subscribed to Greenlake Naturals seasonal guides & exclusive offers.`;
      emailInput.value = '';
    });
  }

  /* 6. Connect Add-to-Bag Buttons in Creative Sections to Cart Engine */
  bindGlobalAddToBagButtons() {
    document.querySelectorAll('#showcase-3d [data-add-to-bag], #skincare-experience [data-add-to-bag], #haircare-experience [data-add-to-bag], #exclusive-offers [data-add-to-bag]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const prodId = btn.getAttribute('data-add-to-bag');
        if (window.greenlakeApp && prodId) {
          window.greenlakeApp.addToCart(prodId, btn);
        }
      });
    });
  }

  /* 7. GSAP ScrollTrigger Section Reveal & Image Parallax */
  initGsapScrollAnimations() {
    if (typeof window.gsap === 'undefined' || typeof window.ScrollTrigger === 'undefined') return;

    // Reveal elements smoothly on scroll (skip elements handled by staggered groups)
    document.querySelectorAll('[data-nx-reveal]').forEach((el) => {
      if (
        el.matches('#creative-categories .nx-portal, #skincare-experience .nx-look-card, #why-our-brand .nx-bento-card')
      ) {
        return;
      }
      window.gsap.fromTo(
        el,
        { y: 30, opacity: 0 },
        {
          y: 0,
          opacity: 1,
          duration: 0.8,
          ease: 'power3.out',
          clearProps: 'transform',
          scrollTrigger: {
            trigger: el,
            start: 'top 88%',
            toggleActions: 'play none none none'
          }
        }
      );
    });

    // Editorial image parallax
    document.querySelectorAll('[data-nx-parallax]').forEach((img) => {
      const yOffset = parseFloat(img.getAttribute('data-nx-parallax')) || -25;
      window.gsap.to(img, {
        yPercent: yOffset * 0.35,
        ease: 'none',
        scrollTrigger: {
          trigger: img,
          start: 'top bottom',
          end: 'bottom top',
          scrub: true
        }
      });
    });

    window.ScrollTrigger.refresh();
  }

  /* 8. Alternating Left / Right Scroll Text Reveal (Index Page Only) */
  initAlternatingScrollText() {
    const items = Array.from(document.querySelectorAll('[data-nx-scroll-text]'));
    if (!items.length) return;

    if (!('IntersectionObserver' in window)) {
      items.forEach((el) => el.classList.add('is-visible'));
      return;
    }

    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-visible');
            observer.unobserve(entry.target);
          }
        });
      },
      {
        threshold: 0.18,
        rootMargin: '0px 0px -60px 0px'
      }
    );

    items.forEach((el) => observer.observe(el));
  }

  /* 9. Premium Staggered Scroll Choreography for Unprotected Index Sections */
  initIndexPremiumExperience() {
    if (typeof window.gsap === 'undefined' || typeof window.ScrollTrigger === 'undefined') return;
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const staggerGroups = [
      { selector: '#skincare-experience .nx-look-card', from: { y: 36, opacity: 0 }, stagger: 0.11 },
      { selector: '#haircare-experience .nx-hair-step', from: { x: 28, opacity: 0 }, stagger: 0.1 },
      { selector: '#shipping-tracking-section .sh-card-panel', from: { y: 28, opacity: 0 }, stagger: 0.14 }
    ];

    staggerGroups.forEach((group) => {
      const els = Array.from(document.querySelectorAll(group.selector));
      if (!els.length) return;
      window.gsap.fromTo(
        els,
        group.from,
        {
          x: 0,
          y: 0,
          scale: 1,
          opacity: 1,
          duration: 0.78,
          stagger: group.stagger,
          ease: 'power3.out',
          clearProps: 'transform',
          scrollTrigger: {
            trigger: els[0].closest('section') || els[0],
            start: 'top 80%',
            once: true
          }
        }
      );
    });
  }
}

document.addEventListener('DOMContentLoaded', () => {
  window.creativeSections = new CreativeSectionsController();
});

window.addEventListener('glowora:discount-updated', () => {
  if (window.greenlakeApp) {
    if (typeof window.greenlakeApp.renderProducts === 'function') {
      window.greenlakeApp.renderProducts();
    }
    if (typeof window.greenlakeApp.renderBestSellersArc === 'function') {
      window.greenlakeApp.renderBestSellersArc();
    }
    if (typeof window.greenlakeApp.syncHeroFromBestSellers === 'function') {
      window.greenlakeApp.syncHeroFromBestSellers(false);
    }
    if (typeof window.greenlakeApp.syncSelectedProductUI === 'function') {
      window.greenlakeApp.syncSelectedProductUI(0);
    }
  }
});
