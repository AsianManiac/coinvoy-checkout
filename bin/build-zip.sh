#!/usr/bin/env bash
# Build dist/coinvoy-checkout.zip from the committed files (top folder: coinvoy-checkout/).
# Development files are left out through "export-ignore" in .gitattributes.
#   bash bin/build-zip.sh            # from HEAD
#   bash bin/build-zip.sh v1.1.0     # from a tag
set -euo pipefail
cd "$(dirname "$0")/.."
ref="${1:-HEAD}"
mkdir -p dist
rm -f dist/coinvoy-checkout.zip
git archive --format=zip --prefix=coinvoy-checkout/ -o dist/coinvoy-checkout.zip "$ref"
echo "Built dist/coinvoy-checkout.zip from $ref ($(du -k dist/coinvoy-checkout.zip | cut -f1) KB)"
