#!/usr/bin/env bash
# Subset the IranSharp woff2 files to the glyph ranges the storefront needs:
# Latin (0020-007E, 00A0-00FF), Persian (0600-06FF), ZWSP-like marks
# (200B-200F) and Arabic diacritics (FE70-FEFF).
#
# Prerequisites (one time): python3 with fontTools and brotli
#   python3 -m pip install --quiet fonttools brotli
#
# Usage: tools/subset-iransharp.sh [source-dir]
#   source-dir defaults to the extracted ZIP under /tmp/opencode.
set -euo pipefail

SRC="${1:-/data/user/0/ai.antigem/files/usr/tmp/opencode/iransharp/IRANSharp/WebFonts/fonts/woff2}"
OUT="$(cd "$(dirname "$0")" && pwd)/../wp-content/themes/bamero/assets/fonts"
UNICODE_SET="U+0020-007E,U+00A0-00FF,U+0600-06FF,U+200B-200F,U+FE70-FEFF"

for weight in regular light bold; do
	src="$SRC/iransharp_${weight}_web.woff2"
	dst="$OUT/IranSharp-$(python3 -c "print({'regular':'Regular','light':'Light','bold':'Bold'}['$weight'])").woff2"
	python3 -m fontTools.subset "$src" \
		--output-file="$dst" \
		--unicodes="$UNICODE_SET" \
		--layout-features="*" \
		--flavor=woff2
	echo "wrote $dst"
done
