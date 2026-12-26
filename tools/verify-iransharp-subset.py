#!/usr/bin/env python3
"""Verify the bundled IranSharp woff2 files retain every glyph the source
ZIP has inside the required storefront ranges: Latin (0020-007E,
00A0-00FF), digits (0030-0039), Persian (0600-06FF) and Arabic
diacritics (FE70-FEFF).

Run: python3 tools/verify-iransharp-subset.py
"""
import sys
from pathlib import Path

from fontTools.ttLib import TTFont

REQUIRED_RANGES = (
    (0x0020, 0x007E),
    (0x00A0, 0x00FF),
    (0x0030, 0x0039),
    (0x0600, 0x06FF),
    (0xFE70, 0xFEFF),
)

SOURCE_DIR = Path('/data/user/0/ai.antigem/files/usr/tmp/opencode/iransharp/IRANSharp/WebFonts/fonts/woff2')
FONT_DIR = Path(__file__).resolve().parent.parent / 'wp-content/themes/bamero/assets/fonts'

failed = False
WEIGHT_NAMES = {'regular': 'Regular', 'light': 'Light', 'bold': 'Bold'}
for src in sorted(SOURCE_DIR.glob('iransharp_*_web.woff2')):
    weight = src.name.split('_')[1]
    sub = FONT_DIR / f'IranSharp-{WEIGHT_NAMES[weight]}.woff2'
    if not sub.exists():
        print(f'FAIL {sub.name}: missing')
        failed = True
        continue
    original = set(TTFont(str(src)).getBestCmap())
    bundled = set(TTFont(str(sub)).getBestCmap())
    required = {cp for cp in original if any(lo <= cp <= hi for lo, hi in REQUIRED_RANGES)}
    missing = required - bundled
    status = 'PASS' if not missing else 'FAIL'
    print(f'{status} {sub.name}: glyphs={len(bundled)} required_glyphs={len(required)} missing={len(missing)}')
    if missing:
        failed = True
        print(f'  missing: {[hex(c) for c in sorted(missing)[:20]]}')

sys.exit(1 if failed else 0)
