#!/usr/bin/env bash
# Rebuild database/seeds/company/{extracted,import} from the company Google Drive export.
# Usage: database/seeds/company/tools/run_all.sh [path/to/google-drive/Supply Chain] [--ocr]
# Needs python3 with openpyxl + PyMuPDF + Pillow, poppler, qpdf and LibreOffice (EMF drawings); --ocr also needs tesseract.
# Runs Python with -I so files inside the Drive folder can never shadow modules.
set -euo pipefail
TOOLS="$(cd "$(dirname "$0")" && pwd)"
BASE="$(dirname "$TOOLS")"
SRC="${1:-$(cd "$BASE/../../.." && pwd)/google-drive/Supply Chain}"
EX="$BASE/extracted"
mkdir -p "$EX" "$BASE/import"

python3 -I "$TOOLS/extract_store.py" "$SRC/مخزن الألمونيوم بعد التحسين 31-12.xlsm" "$EX/store_aluminium"
python3 -I "$TOOLS/extract_store.py" "$SRC/مخزن الاكسسوار بعد التحسين31-12.xlsm" "$EX/store_accessories"
python3 -I "$TOOLS/extract_prices.py" "$SRC" "$EX"
python3 -I "$TOOLS/catalogue_weights.py" "$SRC" "$EX/profiles_alumil_vayro.csv"

WORK="$(mktemp -d)"
find "$SRC/Templets" -name "*.xlsx" ! -name "*(1).xlsx" -print0 | xargs -0 python3 -I "$TOOLS/extract_templates.py" "$WORK"
for f in "$WORK"/*.csv; do cp "$f" "$EX/template_$(basename "$f")"; done

if [[ "${2:-}" == "--ocr" ]]; then
  "$TOOLS/ocr_catalogues.sh" "$SRC" "$WORK/ocr" "$EX"
fi
python3 -I "$TOOLS/extract_drawings.py" "$SRC/Templets" "$WORK/drawings" "$BASE/files/drawings" "$EX/product_drawings.csv"
python3 -I "$TOOLS/render_catalogue_pages.py" "$SRC" "$EX" "$BASE/files/catalogue"
rm -rf "$WORK"
python3 -I "$TOOLS/build_imports.py" "$BASE" "$SRC"
python3 -I "$TOOLS/build_catalogue.py" "$BASE" "$SRC"   # products/BOM, catalogue materials, projects, MTOs, files
