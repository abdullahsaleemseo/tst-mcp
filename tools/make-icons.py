#!/usr/bin/env python3
"""Build the TST MCP admin icons from one main logo file.

Usage:
    python3 tools/make-icons.py path/to/tst-mcp-logo.png

Writes, with the same filenames the plugin already loads:
    rankorbit-mcp/assets/img/icon-sm.png  96x96  (admin header logo, plugin info)
    rankorbit-mcp/assets/img/icon-xs.png  32x32  (WordPress admin menu icon)

The logo is fitted inside a transparent square without stretching. A square
logo with a transparent background gives the best result.
"""
import sys
from pathlib import Path

from PIL import Image

IMG_DIR = Path(__file__).resolve().parent.parent / "rankorbit-mcp" / "assets" / "img"
SIZES = {"icon-sm.png": 96, "icon-xs.png": 32}


def fit(src: Image.Image, size: int) -> Image.Image:
    logo = src.copy()
    logo.thumbnail((size, size), Image.LANCZOS)
    canvas = Image.new("RGBA", (size, size), (0, 0, 0, 0))
    canvas.paste(logo, ((size - logo.width) // 2, (size - logo.height) // 2), logo)
    return canvas


def main() -> int:
    if len(sys.argv) != 2:
        print(__doc__)
        return 1
    src = Image.open(sys.argv[1]).convert("RGBA")
    for name, size in SIZES.items():
        out = IMG_DIR / name
        fit(src, size).save(out, optimize=True)
        print(f"wrote {out} ({size}x{size})")
    return 0


if __name__ == "__main__":
    sys.exit(main())
