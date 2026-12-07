/**
 * ============================================================================
 * SHOP BY CONCERN — OFFICIAL PRODUCT MAPPING DATA
 * Source: Shop_by_Concern_Developer_Instructions.docx
 * Shine & Happy (Greenlake Naturals)
 * ============================================================================
 */

(function () {
  'use strict';

  const CONCERNS_DATA = [
    {
      id: 1,
      slug: 'oil-control-acne',
      cardImage: 'image/concoer/web/oil-control-acne.webp', // Shop by Concern card photo
      title: 'Oil Control & Acne Care',
      shortTitle: 'Oil Control & Acne',
      tagline: 'Care for Oily & Blemish-Prone Skin',
      description: 'Helps cleanse pores and balance excess oil with Activated Charcoal, Niacinamide and balancing French Lavender.',
      icon: '🍃',
      accentColor: '#10b981',
      bannerImage: 'image/banner/Green Herbal Serum Still Life_02.webp',
      featuredHerb: 'Activated Charcoal • Niacinamide • Lavender',
      productIds: [
        'soap-charcoal',
        'serum-niacinamide',
        'facegel-anti-acne',
        'facewash-charcoal',
        'toner-lavender'
      ]
    },
    {
      id: 2,
      slug: 'pigmentation-dark-spots',
      cardImage: 'image/concoer/web/pigmentation-brightening.webp', // Shop by Concern card photo
      title: 'Pigmentation, Dark Spots & Skin Brightening',
      shortTitle: 'Pigmentation & Brightening',
      tagline: 'Care for Dark Spots & an Even-Looking Glow',
      description: 'Brightening care with Kojic Acid, Alpha Arbutin, saffron-infused Kumkumadi Thailam and Manjistha to help skin look more even-toned.',
      icon: '✨',
      accentColor: '#f59e0b',
      bannerImage: 'image/all_cat_banner/Natural Manjistha Soap Spa Advertisement_12.webp',
      featuredHerb: 'Kojic Acid • Alpha Arbutin • Kumkumadi • Manjistha',
      productIds: [
        'soap-kojic',
        'soap-lumi',
        'serum-alpha-arbutin',
        'serum-kumkumadi-oil',
        'facepack-skin-brightening',
        'facepack-detan',
        'facepack-skin-whitening',
        'cream-kojic-night',
        'facewash-manjistha',
        'facegel-manjistha'
      ]
    },
    {
      id: 3,
      slug: 'anti-aging-wrinkles',
      cardImage: 'image/concoer/web/anti-aging-firming.webp', // Shop by Concern card photo
      title: 'Anti-Aging, Fine Lines & Wrinkles',
      shortTitle: 'Anti-Aging & Firming',
      tagline: 'Care for Fine Lines & Firm-Looking Skin',
      description: 'Antioxidant-rich care with French Red Wine polyphenols and Kashmiri Saffron to help skin look smoother and more supple.',
      icon: '🍇',
      accentColor: '#9333ea',
      bannerImage: 'image/all_cat_banner/Serum_banner_01.webp',
      featuredHerb: 'Red Wine Resveratrol • Kashmiri Saffron • Manjistha',
      productIds: [
        'soap-red-wine',
        'serum-red-wine',
        'facegel-red-wine',
        'facewash-red-wine',
        'facegel-saffron',
        'cream-manjistha-day'
      ]
    },
    {
      id: 4,
      slug: 'dryness-deep-moisturization',
      cardImage: 'image/concoer/web/dryness-hydration.webp', // Shop by Concern card photo
      title: 'Dryness & Deep Moisturization',
      shortTitle: 'Dryness & Hydration',
      tagline: 'Quench Dehydrated Skin & Seal Protective Moisture',
      description: 'Replenish dry, flaky skin with rich farm-fresh Goat Milk butter fats, skin-identical Ceramides, enzyme-packed Papaya, cold-pressed Aloe Vera, and soothing hydro-distilled floral toners.',
      icon: '💧',
      accentColor: '#3b82f6',
      bannerImage: 'image/all_cat_banner/Radiant Papaya Skincare Retreat_05.webp',
      featuredHerb: 'Goat Milk • Ceramides • Papaya Butter • Pure Rose',
      productIds: [
        'soap-goat-milk',
        'soap-manjistha-goat-milk',
        'soap-goat-milk-saffron',
        'moisturizer-ceramide',
        'lotion-papaya',
        'facegel-aloe-vera',
        'facewash-aloe-vera',
        'toner-rose',
        'toner-lavender'
      ]
    },
    {
      id: 5,
      slug: 'skin-allergies-sensitive-care',
      cardImage: 'image/concoer/web/sensitive-care.webp', // Shop by Concern card photo
      title: 'Sensitive Skin Care',
      aliases: ['Skin Allergies, Itching & Sensitive Care', 'Sensitive & Allergy Care'],
      shortTitle: 'Sensitive Skin Care',
      tagline: 'Gentle Care for Sensitive Skin',
      description: 'Gentle, soothing care handcrafted with Veppalai (Wrightia tinctoria), Kuppaimeni, cooling Pachai Karpooram, Potato starch and Avaram Poo flowers.',
      icon: '🌿',
      accentColor: '#16a34a',
      bannerImage: 'image/banner/Fresh Potato Soap Skincare Glow.webp',
      featuredHerb: 'Veppalai Herb • Kuppaimeni • Green Camphor • Avaram Poo',
      productIds: [
        'soap-kuppaimeni',
        'soap-pachai-karpooram',
        'soap-potato',
        'soap-avarampoo',
        'soap-herbal-veppalai',
        'oil-herbal-veppalai',
        'bath-kuliyal-podi-100g'
      ]
    },
    {
      id: 6,
      slug: 'tan-removal-sun-protection',
      cardImage: 'image/concoer/web/tan-removal-sun-shield.webp', // Shop by Concern card photo
      title: 'Tan Removal & Sun Protection',
      shortTitle: 'Tan Removal & Sun Shield',
      tagline: 'Care for Tanned Skin & Daily Sun Protection',
      description: 'Helps reduce the look of sun tan with Manjistha and herbal De-Tan clay packs, plus SPF 50+ sunscreen for daily sun protection.',
      icon: '☀️',
      accentColor: '#ea580c',
      bannerImage: 'image/banner/Minimalist Sunscreen Flat Lay_04.webp',
      featuredHerb: 'SPF 50+ Mineral Shield • Manjistha Root • Herbal Detan',
      productIds: [
        'soap-manjistha',
        'soap-manjistha-premium',
        'soap-manjistha-goat-milk',
        'cream-manjistha-day',
        'cream-sunscreen-spf50',
        'facepack-detan'
      ]
    },
    {
      id: 7,
      slug: 'hair-fall-growth-scalp',
      cardImage: 'image/concoer/web/hair-fall-growth.webp', // Shop by Concern card photo
      title: 'Hair Fall, Hair Growth & Scalp Care',
      shortTitle: 'Hair Fall & Growth',
      tagline: 'Care for Hair Fall, Dandruff & a Healthy Scalp',
      description: 'Traditional hair care with wood-pressed oils prepared with 21 herbs, Rosemary, Bhringraj, Hibiscus petals and gentle Rice Milk.',
      icon: '💆',
      accentColor: '#059669',
      bannerImage: 'image/all_cat_banner/Natural Herbal Hair Oil Ritual_09.webp',
      featuredHerb: '21-Herb Hair Oil • Rosemary Peptides • Bhringraj • Hibiscus',
      productIds: [
        'oil-herbal-hair',
        'oil-herbal-veppalai',
        'serum-rosemary-hair-growth',
        'serum-anti-frizz',
        'shampoo-bhringraj',
        'shampoo-hibiscus',
        'shampoo-rice-milk',
        'shampoo-aloe-protein',
        'oil-rabbit-hair-100ml',
        'oil-rabbit-hair-500ml',
        'shampoo-aloe-transparent-200ml',
        'shampoo-aloe-transparent-500ml',
        'shampoo-hibiscus-transparent-200ml',
        'shampoo-hibiscus-transparent-500ml'
      ]
    },
    {
      id: 8,
      slug: 'grey-coverage-natural-color',
      cardImage: 'image/concoer/web/grey-coverage.webp', // Shop by Concern card photo
      title: 'Grey Coverage & Natural Hair Color',
      shortTitle: 'Grey Coverage',
      tagline: 'Plant-Based Colour for Grey Hair',
      description: 'Covers grey strands with sun-dried Henna (Lawsonia) and Indigo leaves enriched with Amla and Bhringraj for natural-looking black hair.',
      icon: '🌱',
      accentColor: '#334155',
      bannerImage: 'image/all_cat_banner/Radiant Rice Milk Shampoo Spa Scene_07.webp',
      featuredHerb: 'Organic Indigofera • Fresh Henna • Amla • Bhringraj',
      productIds: [
        'hair-natural-dye',
        'hair-dye-20g-pouch'
      ]
    },
    {
      id: 9,
      slug: 'lip-care',
      cardImage: 'image/concoer/web/herbal-lip-care.webp', // Shop by Concern card photo
      title: 'Nourishing Lip Care',
      aliases: ['Lip Care'],
      shortTitle: 'Herbal Lip Care',
      tagline: 'Care for Dry Lips with a Natural Tint',
      description: 'Beeswax, cocoa butter and fruit extracts to moisturise dry, chapped lips and leave a natural healthy tint.',
      icon: '🍓',
      accentColor: '#e11d48',
      bannerImage: 'image/all_cat_banner/Natural Beetroot Lip Balm Advertisement_11.webp',
      featuredHerb: 'Organic Beeswax • Cocoa Butter • Fresh Beetroot & Strawberry',
      productIds: [
        'lipbalm-strawberry',
        'lipbalm-beetroot',
        'lipbalm-vanilla'
      ]
    }
  ];

  window.SHINE_CONCERNS_DATA = CONCERNS_DATA;

  // Initialize Homepage Interactive Filter Bar
  function initConcernFilters() {
    const filterPills = document.querySelectorAll('.gw-concern-filter-pill');
    const cards = document.querySelectorAll('.gw-concern-card[data-concern]');
    if (!filterPills.length || !cards.length) return;

    filterPills.forEach(pill => {
      pill.addEventListener('click', (e) => {
        e.preventDefault();
        const target = pill.getAttribute('data-concern-filter');

        filterPills.forEach(p => {
          const isActive = p === pill;
          p.classList.toggle('is-active', isActive);
          p.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });

        cards.forEach(card => {
          const concern = card.getAttribute('data-concern');
          if (target === 'all' || concern === target) {
            card.classList.remove('is-hidden');
            card.style.display = '';
            setTimeout(() => {
              card.style.opacity = '1';
              card.style.transform = '';
            }, 30);
          } else {
            card.classList.add('is-hidden');
            card.style.opacity = '0';
            card.style.transform = 'scale(0.96)';
            setTimeout(() => {
              if (card.classList.contains('is-hidden')) {
                card.style.display = 'none';
              }
            }, 260);
          }
        });
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initConcernFilters);
  } else {
    initConcernFilters();
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = CONCERNS_DATA;
  }
})();
