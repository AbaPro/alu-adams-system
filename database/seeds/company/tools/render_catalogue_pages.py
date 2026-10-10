"""Render the catalogue page that shows each profile, for attaching to its material.

Usage: python3 -I render_catalogue_pages.py SUPPLY_CHAIN_DIR EXTRACTED_DIR OUT_DIR
Reads profiles_elsherif_ocr.csv, profiles_alumil_vayro.csv and profiles_alumil_ocr.csv; when a row has no page
(VAYRO line tables) the code is searched in the PDF text. One grayscale JPEG per page (~100 dpi) is written to
OUT_DIR and extracted/catalogue_pages.csv maps supplier/system/code → image.
"""
import csv
import glob
import io
import os
import re
import sys
import unicodedata

import fitz
from PIL import Image

root, ex, out_dir = sys.argv[1:4]
os.makedirs(out_dir, exist_ok=True)


def norm(s):
    return unicodedata.normalize("NFKD", s).encode("ascii", "ignore").decode().lower()


pdfs = {norm(os.path.basename(p)): p for p in glob.glob(os.path.join(root, "Cataloge*", "**", "*.pdf"), recursive=True)}


def find_pdf(supplier, system, source=""):
    key = norm(source or system)
    for name, path in pdfs.items():
        stem = name[:-4].replace("_", " ")
        if supplier == "El Sherif" and stem.split(" - 2026")[0].strip() == key.replace("_", " ").strip():
            return path
        if supplier != "El Sherif" and (name == key or stem.strip() == key.replace("_", " ").strip()):
            return path
    return None


rows = []
for r in csv.DictReader(open(os.path.join(ex, "profiles_elsherif_ocr.csv"))):
    rows.append(("El Sherif", r["system"], r["code"], r["page"], ""))
for r in csv.DictReader(open(os.path.join(ex, "profiles_alumil_vayro.csv"))):
    rows.append((r["supplier"], r["system"], r["code"], r["page"], r["source_file"]))
for r in csv.DictReader(open(os.path.join(ex, "profiles_alumil_ocr.csv"))):
    rows.append(("Alumil", r["system"], r["code"], r["page"], ""))

docs, done, out = {}, {}, []
for supplier, system, code, page, source in rows:
    if supplier == "Alumil" and not source:
        source = next((n for n in pdfs if re.match(rf"{system.lower()} ?\.pdf$", n)), "")
    path = find_pdf(supplier, system, source)
    if not path:
        continue
    doc = docs.setdefault(path, fitz.open(path))
    pno = int(page) if str(page).strip().isdigit() else None
    if pno is None:
        pno = next((i + 1 for i, p in enumerate(doc) if p.search_for(code)), None)
    if not pno or pno > len(doc):
        continue
    key = (path, pno)
    if key not in done:
        slug = re.sub(r"[^A-Za-z0-9]+", "-", f"{supplier}-{system}").strip("-")
        name = f"{slug}-p{pno:03d}.jpg"
        pix = doc[pno - 1].get_pixmap(dpi=100, colorspace=fitz.csGRAY)
        img = Image.open(io.BytesIO(pix.tobytes("png")))
        img.thumbnail((1200, 1200))
        img.save(os.path.join(out_dir, name), "JPEG", quality=68, optimize=True)
        done[key] = name
    out.append([supplier, system, code, pno, done[key], os.path.basename(path)])
with open(os.path.join(ex, "catalogue_pages.csv"), "w", newline="") as f:
    csv.writer(f).writerows([["supplier", "system", "code", "page", "file", "catalogue"]] + out)
print(f"{len(out)} profile pages, {len(done)} images", file=sys.stderr)
