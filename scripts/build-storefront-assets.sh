#!/usr/bin/env bash
# Bundle + minify aset inti storefront -> public/assets/dist/.
# Delegasi ke scripts/build-storefront-assets.mjs agar konsisten antara
# `npm run build` (Windows/Linux) dan skrip deploy shell.
set -euo pipefail

cd "$(dirname "$0")/.."
node scripts/build-storefront-assets.mjs
ls -la public/assets/dist
