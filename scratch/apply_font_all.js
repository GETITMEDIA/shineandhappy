const fs = require('fs');

const files = [
  'css/about-page.css',
  'css/about-v2.css',
  'css/about-v3.css',
  'css/about-v4.css',
  'css/concern-story.css',
  'css/festival-celebration.css',
  'css/footer-redesign.css',
  'css/home-order.css',
  'css/home-sections-v2.css',
  'css/index2.css',
  'css/my-account-v2.css',
  'css/product-detail-redesign.css',
  'css/rituals.css',
  'css/sensitivity-skin.css',
  'css/shop-by-concern.css',
  'css/skin-insights.css',
  'css/styles.css',
  'js/store.js'
];

let totalReplacements = 0;
for (const f of files) {
  let content = fs.readFileSync(f, 'utf8');
  const before = content;
  content = content
    .replace(/["']Cormorant Garamond["']\s*,\s*Georgia\s*,\s*serif/g, "'Plus Jakarta Sans', sans-serif")
    .replace(/["']Cormorant Garamond["']\s*,\s*serif/g, "'Plus Jakarta Sans', sans-serif")
    .replace(/["']Cormorant Garamond["']/g, "'Plus Jakarta Sans'");
  if (content !== before) {
    fs.writeFileSync(f, content, 'utf8');
    const count = (before.match(/Cormorant Garamond/g) || []).length;
    totalReplacements += count;
    console.log(`${f}: replaced ${count}`);
  }
}
console.log('Total replacements:', totalReplacements);
