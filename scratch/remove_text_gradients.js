const fs = require('fs');

const replacements = [
  {
    file: 'css/about-v2.css',
    from: /background:\s*linear-gradient\([^;]+\);\s*background-size:\s*[^;]+;\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*color:\s*transparent;\s*animation:\s*[^;]+;/g,
    to: 'color: #f3d27a;'
  },
  {
    file: 'css/bestsellers-fx.css',
    from: /background:\s*linear-gradient\([^;]+\);\s*background-size:\s*[^;]+;\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*color:\s*transparent;\s*animation:\s*[^;]+;/g,
    to: 'color: #162e23;'
  },
  {
    file: 'css/festival-celebration.css',
    from: /background:\s*linear-gradient\([^;]+\);\s*-webkit-background-clip:\s*text;\s*-webkit-text-fill-color:\s*transparent;/g,
    to: 'color: #fef08a;'
  },
  {
    file: 'css/home-sections-v2.css',
    from: /#shop-by-concern \.gw-concern-heading em \{\s*font-style:\s*normal;\s*background:\s*linear-gradient\([^;]+\);\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*color:\s*transparent;\s*\}/g,
    to: '#shop-by-concern .gw-concern-heading em { font-style: normal; color: #174432; }'
  },
  {
    file: 'css/home-sections-v2.css',
    from: /#why-our-brand \.nx-headline em \{\s*font-style:\s*normal;\s*background:\s*linear-gradient\([^;]+\);\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*color:\s*transparent;\s*\}/g,
    to: '#why-our-brand .nx-headline em { font-style: normal; color: #f3d27a; }'
  },
  {
    file: 'css/home-sections-v2.css',
    from: /#why-our-brand \.nx-headline em \{\s*background:\s*linear-gradient\([^;]+\);\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*color:\s*transparent;\s*\}/g,
    to: '#why-our-brand .nx-headline em { color: #174432; }'
  },
  {
    file: 'css/index2.css',
    from: /background:\s*linear-gradient\([^;]+\);\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*color:\s*transparent;/g,
    to: 'color: #f3d27a;'
  },
  {
    file: 'css/my-account-v2.css',
    from: /\.ma-hero__title span \{\s*background:\s*linear-gradient\([^;]+\);\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*color:\s*transparent;\s*font-style:\s*normal;\s*\}/g,
    to: '.ma-hero__title span { color: #f3d27a; font-style: normal; }'
  },
  {
    file: 'css/my-account-v2.css',
    from: /\.ma-hero__title span \{\s*background:\s*linear-gradient\([^;]+\);\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*\}/g,
    to: '.ma-hero__title span { color: #174432; }'
  },
  {
    file: 'css/rituals.css',
    from: /background:\s*linear-gradient\([^;]+\);\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*color:\s*transparent;/g,
    to: 'color: #ffb347;'
  },
  {
    file: 'css/shop-by-concern.css',
    from: /background:\s*linear-gradient\([^;]+\);\s*-webkit-background-clip:\s*text;\s*-webkit-text-fill-color:\s*transparent;/g,
    to: 'color: #174432;'
  },
  {
    file: 'css/skin-insights.css',
    from: /background:\s*linear-gradient\([^;]+\);\s*background-size:\s*[^;]+;\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*color:\s*transparent;\s*animation:\s*[^;]+;/g,
    to: 'color: #174432;'
  },
  {
    file: 'css/why-choose.css',
    from: /background:\s*linear-gradient\([^;]+\);\s*background-size:\s*[^;]+;\s*-webkit-background-clip:\s*text;\s*background-clip:\s*text;\s*color:\s*transparent;\s*animation:\s*[^;]+;/g,
    to: 'color: #d9534f;'
  },
  {
    file: 'js/store.js',
    from: /background:linear-gradient\(180deg,#fffaf0 10%,#f3d27a 55%,#c9a04a\);-webkit-background-clip:text;background-clip:text;color:transparent;/g,
    to: 'color:#f3d27a;'
  }
];

let changed = 0;
for (const r of replacements) {
  let content = fs.readFileSync(r.file, 'utf8');
  const next = content.replace(r.from, r.to);
  if (next !== content) {
    fs.writeFileSync(r.file, next, 'utf8');
    changed++;
    console.log('Updated:', r.file);
  } else {
    console.warn('No match in:', r.file);
  }
}
console.log('Files updated:', changed);
