#!/bin/bash
# Builds the site and puts the result in FOLDER, a checkout of the hostinger branch.
#   bash publish.sh FOLDER
set -euo pipefail
online=$(realpath "$1")
cd "$(dirname "$0")"

# Photos that are already online do not have to be made again
for kind in photos og; do
  find "$online/assets/img/$kind" -name 'up-*' -exec cp -t "public/assets/img/$kind/" {} +
done
python3 uploads.py
python3 build.py

new=$(mktemp -d)
python3 hostinger.py "$new"
pages=$(find "$new" -name index.html | wc -l)
if [ "$pages" -lt 50 ] || [ ! -s "$new/index.html" ] || [ ! -s "$new/.htaccess" ]; then
  echo "::error::Only $pages pages were built, so nothing is published"
  exit 1
fi
find "$online" -mindepth 1 -maxdepth 1 ! -name .git -exec rm -rf {} +
cp -a "$new/." "$online/"
echo "$pages pages ready"
