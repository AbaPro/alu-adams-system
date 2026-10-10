"""Parse OCR text of outlined Alumil catalogues: 'M 9589  SASH' lines followed by 'W = 1733 gr/m'.

Usage: python3 -I parse_alumil_ocr.py TXT_DIR OUT.csv
Two-column pages put two codes on one line and two weights on the next; they pair in order.
"""
import csv
import os
import re
import sys

src, out = sys.argv[1], sys.argv[2]
CODE = re.compile(r"\b([MT])\s?(\d{2,5})\b\s*([A-Z][A-Z .&/-]{2,40})?")
WEIGHT = re.compile(r"W\s*[=:-]?\s*(\d{2,5}(?:[.,]\d+)?)\s*g", re.I)
rows = {}
for fn in sorted(os.listdir(src)):
    m = re.match(r"(M\d+)-(\d+)\.png\.txt$", fn)
    if not m:
        continue
    system, page = m.group(1), int(m.group(2))
    lines = [l.strip() for l in open(os.path.join(src, fn), encoding="utf-8", errors="ignore")]
    for i, line in enumerate(lines):
        codes = [c for c in CODE.finditer(line) if c.group(1) == "M" and len(c.group(2)) >= 4 or c.group(1) == "T"]
        if not codes:
            continue
        for nxt in lines[i + 1:i + 3]:
            weights = WEIGHT.findall(nxt)
            if not weights and "Weight (gr/m)" in " ".join(lines[:8]):
                # index table: "M 9421 70,00 | M 9508 18,95" then "1365 67,80 | 272 26,50"
                weights = [t for t in nxt.split() if re.fullmatch(r"\d{2,4}", t)]
            if weights and len(weights) == len(codes):
                for c, w in zip(codes, weights):
                    code = f"{c.group(1)}{c.group(2)}"
                    kg = float(w.replace(",", ".")) / 1000
                    if 0.01 <= kg <= 30 and (system, code) not in rows:
                        rows[(system, code)] = [system, page, code, (c.group(3) or "").strip(), f"{kg:.3f}"]
                break
with open(out, "w", newline="") as f:
    w = csv.writer(f)
    w.writerow(["system", "page", "code", "name", "weight_kg_m", "confidence"])
    for r in rows.values():
        w.writerow(r + ["ocr"])
print(f"{len(rows)} Alumil OCR weights", file=sys.stderr)
