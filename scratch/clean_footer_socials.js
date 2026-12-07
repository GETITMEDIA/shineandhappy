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
      results.push(full);
    }
  }
  return results;
}

const cleanIconsBlock = `<div class="nx-footer__socials">
            <a href="https://www.facebook.com/happyshine2025" target="_blank" rel="noopener noreferrer" class="nx-social-pill" aria-label="Facebook" title="Facebook">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>
            </a>
            <a href="https://instagram.com/happyshine2025" target="_blank" rel="noopener noreferrer" class="nx-social-pill" aria-label="Instagram @happyshine2025" title="Instagram">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>
            </a>
            <a href="https://wa.me/919487281913" target="_blank" rel="noopener noreferrer" class="nx-social-pill" aria-label="WhatsApp" title="WhatsApp">
              <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.39-1.48-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.6-.92-2.2-.24-.58-.49-.5-.67-.5h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.07c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.22 1.36.19 1.87.12.57-.09 1.76-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35zM12.05 21.5h-.01a9.4 9.4 0 0 1-4.8-1.31l-.34-.2-3.57.93.96-3.48-.23-.36a9.4 9.4 0 0 1-1.44-5.02c0-5.2 4.24-9.44 9.45-9.44a9.4 9.4 0 0 1 6.68 2.77 9.38 9.38 0 0 1 2.76 6.68c0 5.21-4.24 9.44-9.46 9.44zm8.04-17.48A11.3 11.3 0 0 0 12.05.7C5.79.7.69 5.8.69 12.06c0 2 .52 3.96 1.52 5.68L.6 23.3l5.7-1.5a11.3 11.3 0 0 0 5.74 1.47h.01c6.26 0 11.36-5.1 11.36-11.36 0-3.03-1.18-5.89-3.32-8.03z"/></svg>
            </a>
            <a href="mailto:shineandhappy05@gmail.com" class="nx-social-pill" aria-label="Email shineandhappy05@gmail.com" title="Email">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
            </a>
          </div>`;

let updated = 0;
for (const file of walk(rootDir)) {
  let content = fs.readFileSync(file, 'utf8');
  if (!content.includes('nx-footer')) continue;
  const orig = content;

  // 1. Replace .nx-footer__socials with icon-only links
  content = content.replace(/<div class="nx-footer__socials">[\s\S]*?<\/div>/, cleanIconsBlock);

  // 2. Remove duplicate Instagram and Facebook items from Customer Support column
  content = content.replace(
    /\s*<li class="nx-footer__support-item">\s*<svg[\s\S]*?<span class="nx-footer__support-label">Instagram<\/span>[\s\S]*?<\/li>/g,
    ''
  );
  content = content.replace(
    /\s*<li class="nx-footer__support-item">\s*<svg[\s\S]*?<span class="nx-footer__support-label">Facebook<\/span>[\s\S]*?<\/li>/g,
    ''
  );

  if (content !== orig) {
    fs.writeFileSync(file, content, 'utf8');
    updated++;
  }
}

console.log('Cleaned footer socials in HTML files:', updated);
