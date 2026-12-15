#!/usr/bin/env bash
# Print the plugin version, and fail if the three places that hold it disagree:
# the "Version:" header, the COINVOY_VERSION constant and "Stable tag:" in readme.txt.
set -euo pipefail
cd "$(dirname "$0")/.."
header=$(grep -m1 -E '^[[:space:]]*\*[[:space:]]*Version:' coinvoy-checkout.php | awk '{print $NF}' | tr -d '\r')
constant=$(grep -m1 "'COINVOY_VERSION'" coinvoy-checkout.php | grep -oE "[0-9]+\.[0-9]+\.[0-9]+")
stable=$(grep -m1 -E '^Stable tag:' readme.txt | awk '{print $NF}' | tr -d '\r')
if [ "$header" != "$constant" ] || [ "$header" != "$stable" ]; then
  echo "Version mismatch: header $header, COINVOY_VERSION $constant, readme Stable tag $stable" >&2
  exit 1
fi
echo "$header"
