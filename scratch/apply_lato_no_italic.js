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
    } else if (/\.(html|css|js)$/i.test(entry.name)) {
      if (entry.name.toLowerCase().includes('backup')) continue;
      results.push(full);
    }
  }
  return results;
}

const files = walk(rootDir);
let htmlUpdated = 0;
let cssUpdated = 0;
let jsUpdated = 0;

for (const file of files) {
  let content = fs.readFileSync(file, 'utf8');
  const orig = content;
  const ext = path.extname(file).toLowerCase();

  if (ext === '.html') {
    // Update Google Fonts links
    content = content.replace(
      /href="https:\/\/fonts\.googleapis\.com\/css2\?[^"]+"/g,
      (match) => {
        if (path.basename(file) === 'launch.html') {
          return 'href="https://fonts.googleapis.com/css2?family=Lato:wght@300;400;700;900&family=Noto+Sans+Tamil:wght@600;700&display=swap"';
        }
        return 'href="https://fonts.googleapis.com/css2?family=Lato:wght@300;400;700;900&display=swap"';
      }
    );
  }

  if (ext === '.css' || ext === '.html' || ext === '.js') {
    // Replace font names with Lato
    content = content
      .replace(/["']Plus Jakarta Sans["']\s*,\s*["']Poppins["']/g, "'Lato'")
      .replace(/["']Plus Jakarta Sans["']\s*,\s*["']Inter["']/g, "'Lato'")
      .replace(/["']Plus Jakarta Sans["']/g, "'Lato'")
      .replace(/["']Cormorant Garamond["']/g, "'Lato'")
      .replace(/["']Poppins["']/g, "'Lato'")
      .replace(/["']Pacifico["']/g, "'Lato'")
      .replace(/["']Inter["']/g, "'Lato'")
      .replace(/\bGeorgia\s*,\s*serif\b/g, "sans-serif")
      // Remove duplicate 'Lato', 'Lato'
      .replace(/'Lato'\s*,\s*'Lato'/g, "'Lato'")
      // Replace font-style: italic -> font-style: normal
      .replace(/font-style\s*:\s*italic/gi, 'font-style: normal')
      // Remove italic from font: shorthand declarations (e.g. `font: italic 500 19px/...` -> `font: 500 19px/...`)
      .replace(/(\bfont\s*:\s*)italic\s+/gi, '$1')
      .replace(/(\bfont\s*:\s*(?:[0-9]+\s+))italic\s+/gi, '$1');
  }

  // Add global font-style: normal !important in css/styles.css right after button, input, select, textarea
  if (file.replace(/\\/g, '/').endsWith('/css/styles.css')) {
    const marker = 'font-family: inherit;\r\n}';
    const markerLf = 'font-family: inherit;\n}';
    if (!content.includes('/* Enforce Lato & no italic globally */')) {
      const nl = content.includes('\r\n') ? '\r\n' : '\n';
      const addition =
        nl + nl +
        '/* Enforce Lato & no italic globally */' + nl +
        '*, *::before, *::after {' + nl +
        '  font-style: normal !important;' + nl +
        '}';
      if (content.includes(marker)) {
        content = content.replace(marker, marker + addition);
      } else if (content.includes(markerLf)) {
        content = content.replace(markerLf, markerLf + addition);
      }
    }
  }

  if (content !== orig) {
    fs.writeFileSync(file, content, 'utf8');
    if (ext === '.html') htmlUpdated++;
    else if (ext === '.css') cssUpdated++;
    else if (ext === '.js') jsUpdated++;
    console.log('Updated:', path.relative(rootDir, file));
  }
}

console.log(`Done! HTML: ${htmlUpdated}, CSS: ${cssUpdated}, JS: ${jsUpdated}`);
