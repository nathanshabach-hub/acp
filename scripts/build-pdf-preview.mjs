import { copyFileSync, cpSync, mkdirSync } from 'node:fs';

const source = new URL('../node_modules/pdfjs-dist/', import.meta.url);
const target = new URL('../webroot/js/pdfjs/', import.meta.url);
mkdirSync(target, { recursive: true });
for (const name of ['pdf', 'pdf.worker']) {
  copyFileSync(new URL(`build/${name}.min.mjs`, source), new URL(`${name}.min.js`, target));
}
for (const name of ['cmaps', 'standard_fonts', 'wasm']) {
  cpSync(new URL(name, source), new URL(name, target), { recursive: true });
}
copyFileSync(new URL('LICENSE', source), new URL('LICENSE', target));
