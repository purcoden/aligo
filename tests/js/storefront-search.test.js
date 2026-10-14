/**
 * Menguji searchGames() ASLI dari public/assets/js/main.js (dimuat apa adanya
 * lewat node:vm dengan DOM palsu minimal — tidak diduplikasi).
 * Jalankan: node tests/js/storefront-search.test.js
 */
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const code = fs.readFileSync(new URL('../../public/assets/js/main.js', import.meta.url), 'utf8');
const sandbox = { document: { addEventListener() {} }, console, fetch() {} };
sandbox.window = sandbox;
vm.runInNewContext(code, sandbox);
const search = sandbox.window.searchGames;

const items = [
  { name: 'Mobile Legends A', slug: 'ml-a', keywords: ['ml', 'mlbb', 'diamond ml', 'mobile legend', 'top up ml'] },
  { name: 'Mobile Legends B', slug: 'ml-b', keywords: ['ml', 'mlbb', 'diamond ml', 'mobile legend', 'top up ml'] },
  { name: 'Free Fire', slug: 'ff', keywords: ['ff', 'freefire', 'diamond ff', 'top up ff'] },
  { name: 'Free Fire Max', slug: 'ffmax', keywords: ['ff', 'ff max', 'ffmax', 'freefire max'] },
  { name: 'PUBG Mobile', slug: 'pubg', keywords: ['pubgm', 'uc pubg', 'unknown cash'] },
  { name: 'Valorant', slug: 'valo', keywords: ['valo', 'vp', 'valoran', 'valorant points', 'riot'] },
  { name: 'Voucher Valorant', slug: 'vv', keywords: ['valo', 'vp', 'valoran', 'valorant points', 'riot'] },
  { name: 'Genshin Impact', slug: 'gi', keywords: ['gi', 'gensin', 'genesis crystal', 'welkin'] },
  { name: 'Token PLN', slug: 'pln', keywords: ['pln', 'token listrik', 'listrik', 'token'] },
  { name: 'DANA', slug: 'dana', keywords: ['saldo dana', 'e wallet', 'dompet digital'] },
  { name: 'OVO', slug: 'ovo', keywords: ['saldo ovo', 'e wallet', 'dompet digital'] },
  { name: 'ShopeePay', slug: 'spay', keywords: ['shopee pay', 'e wallet'] },
  { name: 'Telkomsel', slug: 'tsel', keywords: ['tsel', 'simpati', 'pulsa telkomsel', 'kuota telkomsel'] },
  { name: 'By.U', slug: 'byu', keywords: ['byu', 'by u', 'kuota by u'] },
  { name: 'Roblox', slug: 'rbx', keywords: ['robux', 'roblok'] },
  { name: 'Call of Duty Mobile', slug: 'cod', keywords: ['codm', 'cod mobile', 'cp'] },
];
const slugs = (q) => Array.from(search(q, items), (i) => i.slug);
const first = (q) => slugs(q)[0];

// singkatan & nama populer
assert.deepEqual(slugs('ml'), ['ml-a', 'ml-b']);
assert.equal(first('mlbb'), 'ml-a');
assert.equal(first('ff'), 'ff');           // nama persis/alias terkuat dulu
assert.ok(slugs('ff').includes('ffmax'));
assert.equal(first('ff max'), 'ffmax');
assert.equal(first('pubgm'), 'pubg');
assert.equal(first('uc'), 'pubg');         // "uc pubg" -> kata utuh "uc"
assert.equal(first('codm'), 'cod');
assert.equal(first('cp'), 'cod');
assert.equal(first('welkin'), 'gi');
assert.equal(first('genesis crystal'), 'gi');
assert.equal(first('robux'), 'rbx');

// intent transaksi + variasi tulis + typo
assert.equal(first('top up ml'), 'ml-a');
assert.ok(!slugs('top up ml').includes('ff'));
assert.equal(first('diamond ff'), 'ff');
assert.equal(first('freefire'), 'ff');
assert.equal(first('free-fire'), 'ff');
assert.equal(first('mobilelegends'), 'ml-a');
assert.equal(first('valoran'), 'valo');
assert.equal(first('gensin'), 'gi');
assert.equal(first('roblok'), 'rbx');
assert.equal(first('tsel'), 'tsel');
assert.equal(first('by.u'), 'byu');
assert.equal(first('byu'), 'byu');
assert.equal(first('shopee pay'), 'spay');

// PPOB
assert.equal(first('token listrik'), 'pln');
assert.equal(first('listrik'), 'pln');
assert.deepEqual(slugs('saldo dana'), ['dana']);
assert.deepEqual(slugs('e wallet').sort(), ['dana', 'ovo', 'spay']);
assert.equal(first('kuota telkomsel'), 'tsel');
assert.equal(first('pulsa telkomsel'), 'tsel');

// kata 1-2 huruf tidak menyeret substring acak, dan tanpa hasil ngawur
assert.deepEqual(slugs('x'), []);
assert.ok(!slugs('vp').includes('ml-a'));
assert.deepEqual(slugs('zzzzqqq'), []);
assert.deepEqual(slugs('   '), []);

// kompatibilitas: item tanpa keywords (cache lama) tetap berfungsi, dan inisial lama
assert.deepEqual(Array.from(search("mobile", [{ name: "Mobile Legends", slug: "m" }]), (i) => i.slug), ["m"]);
assert.equal(search('ml', [{ name: 'Mobile Legends', slug: 'm' }])[0].slug, 'm');
assert.equal(search('a', items, 3).length <= 3, true);

console.log('storefront-search: OK');
