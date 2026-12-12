import { copyFileSync, mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const target = resolve(root, 'public/vendor');

mkdirSync(target, { recursive: true });

const assets = [
    ['node_modules/jszip/dist/jszip.min.js', 'jszip.min.js'],
    ['node_modules/epubjs/dist/epub.min.js', 'epub.min.js'],
];

for (const [source, name] of assets) {
    copyFileSync(resolve(root, source), resolve(target, name));
    console.log(`Copied ${source} -> public/vendor/${name}`);
}
