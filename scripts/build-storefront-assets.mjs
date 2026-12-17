import { readFileSync, writeFileSync, mkdirSync, statSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { transformSync } from 'esbuild';

const __dirname = dirname(fileURLToPath(import.meta.url));
const rootDir = resolve(__dirname, '..');
const srcDir = resolve(rootDir, 'public/assets');
const outDir = resolve(rootDir, 'public/assets/dist');

const TARGET = ['chrome100', 'safari15', 'firefox100'];

const cssInputs = [
    'css/aligo-ui.css',
    'css/storefront.css',
    'css/aligo-loading.css',
];

const jsInputs = [
    'js/main.js',
    'js/aligo-ui.js',
    'js/aligo-loading.js',
    'js/hscroll-hint.js',
];

function readConcat(files, separator) {
    return files
        .map((rel) => {
            const fullPath = resolve(srcDir, rel);
            return readFileSync(fullPath, 'utf8');
        })
        .join(separator);
}

mkdirSync(outDir, { recursive: true });

const cssRaw = readConcat(cssInputs, '\n');
const cssResult = transformSync(cssRaw, {
    loader: 'css',
    minify: true,
    target: TARGET,
});
const cssOutPath = resolve(outDir, 'storefront.min.css');
writeFileSync(cssOutPath, cssResult.code, 'utf8');

const jsRaw = readConcat(jsInputs, '\n;\n');
const jsResult = transformSync(jsRaw, {
    loader: 'js',
    minify: true,
    target: TARGET,
});
const jsOutPath = resolve(outDir, 'storefront.min.js');
writeFileSync(jsOutPath, jsResult.code, 'utf8');

console.log(
    `[storefront-assets] built storefront.min.css (${statSync(cssOutPath).size} B) and storefront.min.js (${statSync(jsOutPath).size} B)`
);
