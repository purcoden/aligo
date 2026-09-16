/**
 * Spec test untuk aturan `zoneReadyForCheck()` di
 * public/assets/js/purchase-panel.js (fungsi checkId()).
 *
 * Repo ini tidak punya test runner JS (tidak ada Jest/Vitest/Mocha di
 * package.json) — dijalankan langsung lewat Node, tanpa dependency
 * tambahan: `node tests/js/zone-check-gate.test.js`.
 *
 * Fungsi asli terjebak di closure IIFE dan terikat DOM/fetch, jadi di sini
 * logikanya DIDUPLIKASI persis (bukan di-import) supaya bisa diuji tanpa
 * DOM. Kalau baris ini dan implementasi asli
 * (purchase-panel.js:716-720, fungsi zoneReadyForCheck) menyimpang, test
 * ini TIDAK akan menangkapnya — jadi setiap perubahan aturan di sana wajib
 * disalin ulang ke sini.
 */
import assert from 'node:assert/strict';

/** Duplikat persis purchase-panel.js:716-720. */
function zoneReadyForCheck(hasZoneField, zoneOptionsLength, zoneNumeric, zoneValue) {
  if (!hasZoneField || zoneOptionsLength || zoneNumeric === false) return true;

  return zoneValue.trim().length >= 4;
}

const cases = [
  {
    name: 'Zone ID Mobile Legends: 3 digit belum boleh cek (bug report: "192")',
    args: [true, 0, true, '192'],
    expected: false,
  },
  {
    name: 'Zone ID Mobile Legends: 5 digit utuh boleh cek',
    args: [true, 0, true, '19257'],
    expected: true,
  },
  {
    name: 'Zone ID Mobile Legends: tepat 4 digit (batas bawah) boleh cek',
    args: [true, 0, true, '1234'],
    expected: true,
  },
  {
    name: 'Zone ID: 1 digit belum boleh cek',
    args: [true, 0, true, '1'],
    expected: false,
  },
  {
    name: 'Zone ID: string kosong belum boleh cek',
    args: [true, 0, true, ''],
    expected: false,
  },
  {
    name: 'Zone ID: whitespace saja dianggap belum diisi',
    args: [true, 0, true, '   '],
    expected: false,
  },
  {
    name: 'Server bertipe teks bebas (zoneNumeric=false) tidak pernah digate, walau pendek',
    args: [true, 0, false, 'TW'],
    expected: true,
  },
  {
    name: 'Server dari dropdown/listbox (zoneOptions terisi) tidak pernah digate',
    args: [true, 3, true, '1'],
    expected: true,
  },
  {
    name: 'Produk tanpa field Zone sama sekali tidak pernah digate',
    args: [false, 0, true, ''],
    expected: true,
  },
];

let failed = 0;

for (const { name, args, expected } of cases) {
  const actual = zoneReadyForCheck(...args);
  try {
    assert.equal(actual, expected, name);
    console.log(`  OK   ${name}`);
  } catch (err) {
    failed++;
    console.error(`  FAIL ${name} — expected ${expected}, got ${actual}`);
  }
}

if (failed > 0) {
  console.error(`\n${failed} test gagal.`);
  process.exit(1);
}

console.log(`\nSemua ${cases.length} test lolos.`);
