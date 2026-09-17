/**
 * Spec test untuk penjaga klik-ganda pada toggleActive() di
 * resources/views/services/index.blade.php (dipakai bersama untuk layanan
 * Game/Prepaid/Social — satu view, satu handler).
 *
 * Repo ini tidak punya test runner JS (tidak ada Jest/Vitest/Mocha di
 * package.json) — dijalankan langsung lewat Node, tanpa dependency
 * tambahan: `node tests/js/service-toggle-guard.test.js`.
 *
 * toggleActive() aslinya terikat DOM (jQuery, $.ajax) dan tertanam di Blade,
 * jadi di sini logika penjaganya (Set `pendingServiceToggles`) DIDUPLIKASI
 * persis sebagai fungsi murni supaya bisa diuji tanpa DOM. Kalau
 * implementasi asli menyimpang, test ini TIDAK akan menangkapnya — setiap
 * perubahan aturan di sana wajib disalin ulang ke sini.
 */
import assert from 'node:assert/strict';

/**
 * Duplikat persis logika penjaga di toggleActive():
 *   if (pendingServiceToggles.has(id)) return;   // klik diabaikan
 *   pendingServiceToggles.add(id);                // lanjut kirim request
 *   ... $.ajax(...).always -> pendingServiceToggles.delete(id)
 *
 * @param {Set<number>} pending
 * @param {number} id
 * @returns {boolean} true = request boleh dikirim, false = diabaikan (masih pending)
 */
function shouldSendToggleRequest(pending, id) {
  if (pending.has(id)) {
    return false;
  }

  pending.add(id);
  return true;
}

function test_first_click_for_an_id_is_allowed_and_marks_it_pending() {
  const pending = new Set();

  assert.equal(shouldSendToggleRequest(pending, 42), true);
  assert.equal(pending.has(42), true);
}

function test_second_click_while_still_pending_is_ignored_no_duplicate_request() {
  const pending = new Set([42]);

  assert.equal(shouldSendToggleRequest(pending, 42), false);
  // Set tidak berubah — tidak ada request kedua yang "dicatat" akan dikirim.
  assert.equal(pending.size, 1);
}

function test_a_different_id_is_never_blocked_by_an_unrelated_pending_id() {
  const pending = new Set([42]);

  assert.equal(shouldSendToggleRequest(pending, 43), true);
  assert.equal(pending.has(42), true);
  assert.equal(pending.has(43), true);
}

function test_id_can_be_toggled_again_once_the_previous_request_completes() {
  const pending = new Set([42]);

  // Simulasikan $.ajax(...).complete() -> pendingServiceToggles.delete(id).
  pending.delete(42);

  assert.equal(shouldSendToggleRequest(pending, 42), true);
}

test_first_click_for_an_id_is_allowed_and_marks_it_pending();
test_second_click_while_still_pending_is_ignored_no_duplicate_request();
test_a_different_id_is_never_blocked_by_an_unrelated_pending_id();
test_id_can_be_toggled_again_once_the_previous_request_completes();

console.log('service-toggle-guard.test.js: semua assertion lulus');
