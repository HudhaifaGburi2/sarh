#!/usr/bin/env bash
# Trims the three Arabic web fonts to what Arabic text needs: the Arabic block, joiners
# and direction marks, with every OpenType layout feature kept (shaping, marks, kerning)
# and the hinting kept (Linux and Windows draw with it). Space and no-break space stay in
# for like-for-like checks; on the site those come from the Latin face (unicode-range).
# Run from the repository root after replacing a font. Needs fonttools and brotli
# (pip install fonttools brotli). Idempotent. Reasons: docs/adr/0007.
set -euo pipefail
UNICODES="U+0020,U+00A0,U+0600-06FF,U+200C-200F,U+2010-2011,U+25CC"
for font in ibm-plex-sans-arabic-arabic-400-normal ibm-plex-sans-arabic-arabic-600-normal noto-kufi-arabic-arabic-800-normal; do
  file="resources/fonts/${font}.woff2"
  before=$(stat -c %s "$file")
  python3 -m fontTools.subset "$file" --unicodes="$UNICODES" --layout-features='*' \
    --flavor=woff2 --output-file="$file.tmp" 2>/dev/null
  mv "$file.tmp" "$file"
  echo "$file: $before -> $(stat -c %s "$file") bytes"
done
