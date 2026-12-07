const fs = require('fs');
const path = require('path');

const rootDir = 'd:/work p/final_shine';

function walk(dir, results = []) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      if (/^(backup|index-backup|scratch|\.git|node_modules|data|backend)$/i.test(entry.name)) continue;
      if (full.toLowerCase().includes('backup')) continue;
      walk(full, results);
    } else if (/\.html$/i.test(entry.name)) {
      if (entry.name.toLowerCase().includes('backup')) continue;
      if (entry.name === 'contact.html') continue;
      results.push(full);
    }
  }
  return results;
}

const fbPill = `            <a href="https://www.facebook.com/happyshine2025" target="_blank" rel="noopener noreferrer" class="nx-social-pill" aria-label="Facebook">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>
              <span>Facebook</span>
            </a>`;

const mailPill = `            <a href="mailto:shineandhappy05@gmail.com" class="nx-social-pill" aria-label="Email Us">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
              <span>Mail Us</span>
            </a>`;

const fbAndAddressSupport = `            <li class="nx-footer__support-item">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>
              <div>
                <span class="nx-footer__support-label">Facebook</span>
                <a href="https://www.facebook.com/happyshine2025" target="_blank" rel="noopener noreferrer">Shine &amp; Happy</a>
              </div>
            </li>
            <li class="nx-footer__support-item">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
              <div>
                <span class="nx-footer__support-label">Address</span>
                <span>Tamil Nadu, India</span>
              </div>
            </li>`;

let updated = 0;
for (const file of walk(rootDir)) {
  let content = fs.readFileSync(file, 'utf8');
  if (!content.includes('nx-footer')) continue;
  const orig = content;
  const rel = path.relative(rootDir, file).replace(/\\/g, '/');
  const isNested = rel.includes('/');
  const contactHref = isNested ? '../contact.html' : 'contact.html';

  // 1. Link Contact Us to contact.html
  content = content.replace(/href="(?:\.\.\/|index\.html)?#contact-section">Contact Us<\/a>/g, `href="${contactHref}">Contact Us</a>`);

  // 2. Add Facebook & Mail pills to .nx-footer__socials if not already present
  if (!content.includes('facebook.com/happyshine2025') && content.includes('<div class="nx-footer__socials">')) {
    content = content.replace(
      '<div class="nx-footer__socials">',
      '<div class="nx-footer__socials">\n' + fbPill
    );
    content = content.replace(
      /(<span>Contact on WhatsApp<\/span>\s*<\/a>)/,
      '$1\n' + mailPill
    );
  }

  // 3. Add Facebook & Address under Customer Support (right after Instagram item)
  if (!content.includes('nx-footer__support-label">Address<') && content.includes('nx-footer__support-label">Instagram<')) {
    content = content.replace(
      /(<span class="nx-footer__support-label">Instagram<\/span>\s*<a[^>]*>@happyshine2025<\/a>\s*<\/div>\s*<\/li>)/,
      '$1\n' + fbAndAddressSupport
    );
  }

  if (content !== orig) {
    fs.writeFileSync(file, content, 'utf8');
    updated++;
  }
}

console.log('Updated footers in HTML files:', updated);
