import { readFileSync, writeFileSync, mkdirSync, statSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { transformSync } from 'esbuild';

const __dirname = dirname(fileURLToPath(import.meta.url));
const rootDir = resolve(__dirname, '..');
const publicDir = resolve(rootDir, 'public');
const outDir = resolve(publicDir, 'assets/dist');

const TARGET = ['chrome100', 'safari15', 'firefox100'];

const cssBundles = [
    {
        out: 'storefront.min.css',
        inputs: [
            'assets/css/aligo-ui.css',
            'assets/css/storefront.css',
            'assets/css/aligo-loading.css',
        ],
    },
    {
        out: 'tgz-theme.min.css',
        inputs: [
            'css/topupgamez-home.css',
            'css/tgz-mobile-nav.css',
            'css/favor-topup-theme.css',
            'css/floating-whatsapp.css',
        ],
    },
    {
        out: 'home.min.css',
        inputs: [
            'assets/css/home-base.css',
            'assets/css/aligo-loading.css',
            'css/topupgamez-home.css',
            'css/tgz-mobile-nav.css',
            'css/favor-topup-theme.css',
            'css/floating-whatsapp.css',
        ],
    },
];

const jsInputs = [
    'assets/js/main.js',
    'assets/js/aligo-ui.js',
    'assets/js/aligo-loading.js',
    'assets/js/hscroll-hint.js',
];

function readConcat(files, separator) {
    return files
        .map((rel) => readFileSync(resolve(publicDir, rel), 'utf8'))
        .join(separator);
}

mkdirSync(outDir, { recursive: true });

const builtLogs = [];

for (const bundle of cssBundles) {
    const raw = readConcat(bundle.inputs, '\n');
    const result = transformSync(raw, {
        loader: 'css',
        minify: true,
        target: TARGET,
    });
    const outPath = resolve(outDir, bundle.out);
    writeFileSync(outPath, result.code, 'utf8');
    builtLogs.push(`${bundle.out} (${statSync(outPath).size} B)`);
}

const jsRaw = readConcat(jsInputs, '\n;\n');
const jsResult = transformSync(jsRaw, {
    loader: 'js',
    minify: true,
    target: TARGET,
});
const jsOutPath = resolve(outDir, 'storefront.min.js');
writeFileSync(jsOutPath, jsResult.code, 'utf8');
builtLogs.push(`storefront.min.js (${statSync(jsOutPath).size} B)`);

console.log(`[storefront-assets] built ${builtLogs.join(', ')}`);
