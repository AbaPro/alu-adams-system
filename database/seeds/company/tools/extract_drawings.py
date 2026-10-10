"""Extract the shop drawings embedded in the work-order packs.

Usage: python3 -I extract_drawings.py TEMPLETS_DIR WORK_DIR OUT_IMG_DIR OUT_CSV
The elevations/sketches are EMF (vector) pictures anchored below each sheet's header; openpyxl drops EMF, so the
xlsx package is read directly (sheet → drawing → picture → media). EMF is converted to PNG with LibreOffice;
PNG/JPEG sketches are copied. Header pictures (logo/icons, anchored in the first rows) are skipped.
"""
import csv
import glob
import os
import posixpath
import re
import shutil
import subprocess
import sys
import zipfile

import fitz

src, work, out_dir, out_csv = sys.argv[1:5]
os.makedirs(work, exist_ok=True)
os.makedirs(out_dir, exist_ok=True)
SOFFICE = os.environ.get("SOFFICE", "/Applications/LibreOffice.app/Contents/MacOS/soffice")
HEADER_ROWS = 6


def rels(z, path):
    rp = posixpath.join(posixpath.dirname(path), "_rels", posixpath.basename(path) + ".rels")
    if rp not in z.namelist():
        return {}
    xml = z.read(rp).decode("utf-8", "ignore")
    out = {}
    for tag in re.findall(r"<Relationship\b[^>]*>", xml):
        rid = re.search(r'Id="([^"]+)"', tag)
        target = re.search(r'Target="([^"]+)"', tag)
        if rid and target:
            out[rid.group(1)] = posixpath.normpath(posixpath.join(posixpath.dirname(path), target.group(1)))
    return out


def pictures(path):
    """Yield (sheet name, from_row, media path) for every picture in the workbook."""
    z = zipfile.ZipFile(path)
    wb = z.read("xl/workbook.xml").decode("utf-8", "ignore")
    wb_rels = rels(z, "xl/workbook.xml")
    for name, rid in re.findall(r'<sheet\b[^>]*name="([^"]+)"[^>]*r:id="([^"]+)"', wb):
        sheet = wb_rels.get(rid)
        for drawing in [t for t in rels(z, sheet).values() if "/drawings/" in t]:
            d_rels = rels(z, drawing)
            xml = z.read(drawing).decode("utf-8", "ignore")
            for _, body in re.findall(r"<xdr:(twoCellAnchor|oneCellAnchor)\b[^>]*>(.*?)</xdr:\1>", xml, re.S):
                row = re.search(r"<xdr:from>.*?<xdr:row>(\d+)</xdr:row>", body, re.S)
                for embed in re.findall(r'r:embed="([^"]+)"', body):
                    if embed in d_rels:
                        yield name, int(row.group(1)) if row else 0, d_rels[embed], z


def code_for(workbook, sheet):
    b = os.path.basename(workbook)
    if b.startswith("WO-June-V002"):
        m = re.match(r"(?i)w\s*0?(\d+)", sheet)
        return f"JUNE-W{int(m.group(1)):02d}" if m else None
    if "T.H" in b:
        return "MOB-TH-" + sheet.replace("T.H", "").replace(" ", "")
    for key, code in (("-FL-", "MOB-FL"), ("-GI-", "MOB-GI"), ("-BR-", "MOB-BR"), ("KAR", "KAR-SP"), ("LV", "VYE-LV")):
        if key in b:
            return code
    return None


rows, seen = [], set()
files = sorted(glob.glob(os.path.join(src, "*.xlsx")) + [f for f in glob.glob(os.path.join(src, "More..", "*.xlsx")) if "(1)" not in f])
for wbpath in files:
    for sheet, row, media, z in pictures(wbpath):
        code = code_for(wbpath, sheet)
        ext = os.path.splitext(media)[1].lower()
        if not code or row < HEADER_ROWS or ext not in (".emf", ".wmf", ".png", ".jpeg", ".jpg"):
            continue
        key = (code, media)
        if key in seen:
            continue
        seen.add(key)
        n = sum(1 for r in rows if r[0] == code) + 1
        base = f"{code}-{n}"
        raw = os.path.join(work, base + ext)
        with open(raw, "wb") as f:
            f.write(z.read(media))
        target = os.path.join(out_dir, base + (".png" if ext in (".emf", ".wmf") else ext))
        if ext in (".emf", ".wmf"):
            # Vector route: EMF -> PDF, crop to the drawn content, render at print resolution.
            subprocess.run([SOFFICE, "--headless", f"-env:UserInstallation=file://{work}/lo-profile", "--convert-to", "pdf",
                            "--outdir", work, raw], check=True, capture_output=True)
            page = fitz.open(os.path.join(work, base + ".pdf"))[0]
            boxes = [d["rect"] for d in page.get_drawings()] + [fitz.Rect(b[:4]) for b in page.get_text("blocks")]
            boxes = [r for r in boxes if r.width < page.rect.width * 0.98 or r.height < page.rect.height * 0.98]
            clip = fitz.Rect(boxes[0])
            for r in boxes[1:]:
                clip |= r
            clip = (clip + (-6, -6, 6, 6)) & page.rect
            dpi = max(150, min(450, int(1400 / max(clip.width, clip.height) * 72)))
            page.get_pixmap(clip=clip, dpi=dpi).save(target)
        else:
            shutil.copyfile(raw, target)
        rows.append([code, os.path.basename(wbpath), sheet, row, os.path.basename(target), os.path.basename(media)])
with open(out_csv, "w", newline="") as f:
    csv.writer(f).writerows([["product_code", "workbook", "sheet", "anchor_row", "file", "source_media"]] + rows)
print(f"{len(rows)} drawings", file=sys.stderr)
