"""Profile code + weight (kg/m) from supplier catalogue PDFs that contain text.

Usage: python3 -I catalogue_weights.py SUPPLY_CHAIN_DIR OUT.csv

Alumil: each "Weight NNN gr/m" is paired with the nearest profile code above it in the same column.
VAYRO: table lines "No  Name  Code  [Area]  Weight"; Lumière uses Code/Name/Weight cards.
Scanned catalogues (El Sherif/MAC, Alumil M9400/M940/M15000) are handled by ocr_mac.sh.
"""
import csv
import os
import re
import subprocess
import sys
import unicodedata

import fitz

root, out_path = sys.argv[1], sys.argv[2]
NUM = re.compile(r"^\d{1,5}([.,]\d+)?$")
ALUMIL_CODE = re.compile(r"^[MΜ]?\d{4,6}[A-Z]?$")
LUMIERE_CODE = re.compile(r"^SW50A\d{5}$")
VAYRO_LINE = re.compile(
    r"(?:(\d{1,3})\s+)?([A-Za-z][A-Za-z_ .\-/]{1,30}?)?\s*\b([A-Z]{2,3}\d{2}[A-Z]?\d{5}|GTV\d{5})\b\s+(?:(\d+[.,]\d)\s+)?(\d+[.,]\d{3})"
)


def ascii_name(s):
    return unicodedata.normalize("NFKD", s).encode("ascii", "ignore").decode()


def card_weights(path, code_re, trigger, value_side, grams):
    """Pair weight values with the nearest code above them (same column)."""
    rows = []
    doc = fitz.open(path)
    for pno, page in enumerate(doc, 1):
        words = page.get_text("words")
        codes = [w for w in words if code_re.match(w[4].replace("Μ", "M"))]
        for w in words:
            if w[4] not in trigger:
                continue
            if value_side == "right":
                same = [x for x in words if abs(x[1] - w[1]) < 3 and x[0] > w[2] and x[0] - w[2] < 160 and NUM.match(x[4])]
                pick = min(same, key=lambda x: x[0]) if same else None
            else:
                same = [x for x in words if abs(x[1] - w[1]) < 3 and x[2] <= w[0] + 1 and w[0] - x[2] < 40 and NUM.match(x[4])]
                pick = max(same, key=lambda x: x[0]) if same else None
            if not pick:
                continue
            val = float(pick[4].replace(",", "."))
            unit = " ".join(x[4] for x in words if abs(x[1] - w[1]) < 3 and x[0] >= w[0])
            kg = val / 1000 if grams and ("gr" in unit or val > 50) else val
            cx = (w[0] + w[2]) / 2
            cands = [c for c in codes if c[3] <= w[1] + 2 and w[1] - c[3] < 420 and abs((c[0] + c[2]) / 2 - cx) < 170]
            if not cands:
                continue
            c = min(cands, key=lambda c: (w[1] - c[3]) + abs((c[0] + c[2]) / 2 - cx) * 0.5)
            below = [x for x in words if 0 < x[1] - c[3] + 1 < 14 and abs(x[0] - c[0]) < 120 and x is not c]
            name = " ".join(x[4] for x in sorted(below, key=lambda x: x[0]))[:120]
            if name.lower().startswith("area"):
                name = ""
            rows.append((pno, c[4].replace("Μ", "M"), name, f"{kg:.3f}"))
    return rows


out = csv.writer(open(out_path, "w", newline=""))
out.writerow(["supplier", "system", "source_file", "page", "code", "name", "area_mm2", "weight_kg_m", "method"])
seen = set()


def emit(supplier, system, src, page, code, name, area, kg, method):
    key = (supplier, system, code)
    if key in seen:
        return
    seen.add(key)
    out.writerow([supplier, system, src, page, code, name, area, kg, method])


alumil_dir = os.path.join(root, "Cataloge for system supplier-ALUMIL")
for f in sorted(os.listdir(alumil_dir)):
    if not f.lower().endswith(".pdf"):
        continue
    system = re.sub(r"\s*(\(1\)|Catalouge|EG)\s*", " ", f[:-4]).strip()
    path = os.path.join(alumil_dir, f)
    rows = card_weights(path, ALUMIL_CODE, ("Weight",), "right", True)
    rows += card_weights(path, ALUMIL_CODE, ("gr/m",), "left", True)
    for pno, code, name, kg in rows:
        emit("Alumil", system, f, pno, code, name, "", kg, "pdf-text")

vayro_dir = os.path.join(root, "Cataloge for system supplier-VAYRO")
for dirpath, _, files in os.walk(vayro_dir):
    for f in sorted(files):
        if not f.lower().endswith(".pdf"):
            continue
        path = os.path.join(dirpath, f)
        name_ascii = ascii_name(f[:-4])
        system = name_ascii.replace("_", " ").replace("LUMIERE", "Lumiere").replace("SD60s", "SD60S")
        if "SW50A" in name_ascii:
            for pno, code, name, kg in card_weights(path, LUMIERE_CODE, ("Weight",), "right", False):
                emit("VAYRO", system, ascii_name(f), pno, code, name, "", kg, "pdf-text")
            continue
        # line-based tables are cleaner with poppler's layout mode
        text =subprocess.run(["pdftotext", "-layout", path, "-"], capture_output=True, text=True).stdout
        for line in text.splitlines():
            for m in VAYRO_LINE.finditer(line):
                _, name, code, area, kg = m.groups()
                emit("VAYRO", system, ascii_name(f), "", code, (name or "").strip(), (area or "").replace(",", "."), kg.replace(",", "."), "pdf-text")
print(f"{len(seen)} profile weights", file=sys.stderr)
