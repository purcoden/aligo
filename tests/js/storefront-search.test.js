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
  { name: 'Free Fire', slug: 'ff', kind: 'Game', keywords: ['ff', 'freefire', 'diamond ff', 'top up ff'] },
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
  { name: 'PUBG : New State Mobile', slug: 'pubgns', keywords: ['nc', 'new state mobile'] },
  { name: 'Arena Breakout', slug: 'ab', keywords: ['ab', 'bonds'] },
  { name: 'Garena Undawn', slug: 'undawn', keywords: [] },
  { name: 'Blood Strike', slug: 'bs', keywords: ['bloodstrike'] },
  { name: 'INDOSAT', slug: 'isat', keywords: ['isat', 'matrix', 'pulsa indosat'] },
  { name: 'TRI', slug: 'tri', keywords: ['3', 'three', 'pulsa tri'] },
  { name: 'League of Legends', slug: 'lol', keywords: ['lol', 'riot points'] },
  { name: 'Voucher PSN', slug: 'psn', keywords: ['ps', 'ps5'] },
  { name: 'Ace Racer', slug: 'racer', keywords: [] },
  { name: 'Razer Gold', slug: 'razer', keywords: ['razer', 'zgold'] },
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

// kata pengantar transaksi dibuang; jenis produk dicari; salah ketik 1 huruf
assert.deepEqual(slugs('top up ml'), slugs('ml'));
assert.equal(first('beli token listrik'), 'pln');
assert.equal(first('isi dana'), 'dana');
assert.ok(slugs('game').includes('ff'));
assert.equal(first('telkomsl'), 'tsel');
assert.equal(first('mobile legen'), 'ml-a');

// tebakan salah-ketik tidak menimpa hasil yang benar, dan inisial tidak menyeret produk lain
assert.deepEqual(slugs('garena'), ['undawn']);                 // bukan "Arena Breakout"
assert.ok(!slugs('razer').includes('racer'));
assert.ok(!slugs('vp').includes('psn'));                       // inisial "Voucher PSN" = vp
assert.deepEqual(slugs('tri'), ['tri']);                       // bukan Blood Strike / Indosat (matrix)
assert.equal(first('3'), 'tri');

// alias milik produknya sendiri; frasa alias persis diprioritaskan
assert.equal(first('riot points'), 'lol');
assert.deepEqual(slugs('nc'), ['pubgns']);
assert.ok(!slugs('uc pubg').includes('pubgns') || first('uc pubg') === 'pubg');

console.log('storefront-search: OK');
