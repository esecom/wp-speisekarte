#!/usr/bin/env bash
# Builds the release folder dist/esecom-speisekarte and dist/esecom-speisekarte.zip
# (for WordPress.org SVN and manual installation).
set -euo pipefail
cd "$(dirname "$0")/.."

composer install --no-interaction --quiet   # runs Strauss: vendor-prefixed/ incl. mPDF data and fonts

rm -rf dist
mkdir -p dist/esecom-speisekarte
rsync -a --exclude-from=.distignore ./ dist/esecom-speisekarte/

( cd dist && zip -rq esecom-speisekarte.zip esecom-speisekarte )
echo "dist/esecom-speisekarte.zip: $(du -h dist/esecom-speisekarte.zip | cut -f1)"
