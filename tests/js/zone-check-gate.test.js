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
 * DOM. Kalau implementasi asli (purchase-panel.js:728-734, fungsi
 * zoneReadyForCheck) menyimpang, test ini TIDAK akan menangkapnya — jadi
 * setiap perubahan aturan di sana wajib disalin ulang ke sini.
 *
 * PENTING: ambang batas panjang zone (`zoneMinLength`) SENGAJA datang dari
 * parameter (mewakili `detail.zoneMinLength` dari server — lihat
 * App\Support\DataTujuanField::spec() & config/vipayment.php), BUKAN angka
 * tetap — supaya test ini tidak diam-diam mengasumsikan semua game
 * numeric-zone punya panjang minimum yang sama dengan Mobile Legends.
 */
import assert from 'node:assert/strict';

/** Duplikat persis purchase-panel.js:728-734. */
function zoneReadyForCheck(hasZoneField, zoneOptionsLength, zoneNumeric, zoneMinLength, zoneValue) {
  if (!hasZoneField || zoneOptionsLength || zoneNumeric === false) return true;

  const minLength = zoneMinLength > 0 ? zoneMinLength : 1;

  return zoneValue.trim().length >= minLength;
}

const cases = [
  // --- Mobile Legends (game_id_zone, zoneMinLength = 4 dari config/vipayment.php) ---
  {
    name: 'Mobile Legends: 3 digit belum boleh cek (bug report: "192")',
    args: [true, 0, true, 4, '192'],
    expected: false,
  },
  {
    name: 'Mobile Legends: 5 digit utuh boleh cek',
    args: [true, 0, true, 4, '19257'],
    expected: true,
  },
  {
    name: 'Mobile Legends: tepat 4 digit (batas bawah) boleh cek',
    args: [true, 0, true, 4, '1234'],
    expected: true,
  },

  // --- Numeric zone TANPA zoneMinLength eksplisit (game baru/preset belum dituning) ---
  // Default 1 (praktis tanpa gate) — TIDAK boleh mewarisi ambang 4 milik ML.
  {
    name: 'Zone numerik tanpa zoneMinLength (undefined): 1 digit tetap boleh cek — tidak ikut aturan ML',
    args: [true, 0, true, undefined, '1'],
    expected: true,
  },
  {
    name: 'Zone numerik dengan zoneMinLength = 0 dari server: diperlakukan sama seperti tanpa gate (fallback ke 1)',
    args: [true, 0, true, 0, '5'],
    expected: true,
  },
  {
    name: 'Zone numerik dengan zoneMinLength kustom lebih rendah (mis. game lain, 2 digit)',
    args: [true, 0, true, 2, '1'],
    expected: false,
  },
  {
    name: 'Zone numerik dengan zoneMinLength kustom lebih rendah: 2 digit lolos',
    args: [true, 0, true, 2, '12'],
    expected: true,
  },

  // --- Kasus umum (tidak spesifik game) ---
  {
    name: 'Zone: string kosong belum boleh cek',
    args: [true, 0, true, 4, ''],
    expected: false,
  },
  {
    name: 'Zone: whitespace saja dianggap belum diisi',
    args: [true, 0, true, 4, '   '],
    expected: false,
  },
  {
    name: 'Server bertipe teks bebas (zoneNumeric=false, mis. "ASIA-3"/nama profil) tidak pernah digate walau pendek',
    args: [true, 0, false, 4, 'TW'],
    expected: true,
  },
  {
    name: 'Server dari dropdown/listbox (zoneOptions terisi, mis. Genshin/Honkai) tidak pernah digate',
    args: [true, 3, true, 4, '1'],
    expected: true,
  },
  {
    name: 'Produk tanpa field Zone sama sekali (mis. game_id, email, phone, customer_id) tidak pernah digate',
    args: [false, 0, true, 4, ''],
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
