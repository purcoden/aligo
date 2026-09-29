#!/usr/bin/env bash
# Bundle + minify aset inti storefront -> public/assets/dist/.
# Layout otomatis memakai dist bila ada (fallback ke berkas sumber saat dev).
# Jalankan ulang setiap kali aligo-ui.css / storefront.css / aligo-loading.css /
# main.js / aligo-ui.js / aligo-loading.js / hscroll-hint.js berubah.
set -euo pipefail

cd "$(dirname "$0")/.."
SRC=public/assets
OUT=public/assets/dist
ESBUILD="npx --yes esbuild@0.25"
TARGET=chrome100,safari15,firefox100

mkdir -p "$OUT"

# Urutan = urutan <link> lama. Font memakai URL absolut (/assets/fonts/...), jadi aman dipindah folder.
cat "$SRC/css/aligo-ui.css" "$SRC/css/storefront.css" "$SRC/css/aligo-loading.css" \
  | $ESBUILD --loader=css --minify --target=$TARGET > "$OUT/storefront.min.css"

# Urutan = urutan <script> lama (main.js dulu). hscroll-hint.js masuk bundle
# bersama supaya window.AgHscroll tersedia di SEMUA halaman storefront yang
# memakai layout ini, bukan cuma yang kebetulan menambahkan <script> sendiri
# (lihat storefront.css .ag-hscroll--pricefilter: /produk/{category} rusak
# karena hscroll-hint.js dulu cuma dimuat lewat home.blade.php).
{ cat "$SRC/js/main.js"; echo ";"; cat "$SRC/js/aligo-ui.js"; echo ";"; cat "$SRC/js/aligo-loading.js"; echo ";"; cat "$SRC/js/hscroll-hint.js"; } \
  | $ESBUILD --loader=js --minify --target=$TARGET > "$OUT/storefront.min.js"

ls -la "$OUT"
