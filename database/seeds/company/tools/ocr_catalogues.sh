#!/usr/bin/env bash
# OCR the scanned / outlined supplier catalogues (needs poppler + tesseract).
# Usage: tools/ocr_catalogues.sh "<google-drive>/Supply Chain" <work-dir> <extracted-dir>
#   El Sherif (MAC): page scans are embedded JPEGs -> pdfimages, tesseract TSV -> parse_mac_ocr.py
#   Alumil M9400/M940/M15000: vector outlines -> render 300 dpi, tesseract text -> parse_alumil_ocr.py
set -euo pipefail
SRC="$1"; WORK="$2"; OUT="$3"
TOOLS="$(cd "$(dirname "$0")" && pwd)"
mkdir -p "$WORK/mac/img" "$WORK/mac/tsv" "$WORK/alumil/img" "$WORK/alumil/txt"

MAC="$SRC/Cataloge for system supplier-Sherif Ali Hassan - MAC"
for f in "$MAC"/*.pdf; do
  n=$(basename "$f" | sed 's/ - 2026.*//; s/[ ]\{1,\}/_/g; s/_$//')
  pdfimages -j -p "$f" "$WORK/mac/img/$n"
done
(cd "$WORK/mac/img" && ls | xargs -P 8 -I{} sh -c 'tesseract "{}" "../tsv/{}" --psm 11 tsv >/dev/null 2>&1')
python3 -I "$TOOLS/parse_mac_ocr.py" "$WORK/mac/tsv" "$OUT/profiles_elsherif_ocr.csv"

ALU="$SRC/Cataloge for system supplier-ALUMIL"
for sys in M9400 M940 M15000; do
  f=$(ls "$ALU" | grep -E "^${sys} ?\.pdf$")
  pages=$(pdfinfo "$ALU/$f" | awk '/^Pages/{print $2}')
  seq 1 "$pages" | xargs -P 8 -I{} pdftoppm -r 300 -gray -png -f {} -l {} "$ALU/$f" "$WORK/alumil/img/$sys"
done
(cd "$WORK/alumil/img" && ls | xargs -P 8 -I{} sh -c 'tesseract "{}" "../txt/{}" --psm 6 >/dev/null 2>&1')
python3 -I "$TOOLS/parse_alumil_ocr.py" "$WORK/alumil/txt" "$OUT/profiles_alumil_ocr.csv"
