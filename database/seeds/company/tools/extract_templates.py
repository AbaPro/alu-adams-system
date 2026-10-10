"""Extract MTO / work-order tables (covers, output lists, indents, cutting lists, glazing, glass orders) to CSV.

Usage: python3 -I extract_templates.py OUT_DIR WORKBOOK.xlsx...
"""
import sys, os, re, csv, datetime
import openpyxl

out_dir = sys.argv[1]
os.makedirs(out_dir, exist_ok=True)


def s(v):
    if v is None:
        return ""
    if isinstance(v, datetime.datetime):
        return v.date().isoformat()
    if isinstance(v, float):
        v = round(v, 4)
        if v.is_integer():
            v = int(v)
    return re.sub(r"\s+", " ", str(v)).strip()


def norm(t):
    return re.sub(r"[^a-z0-9]", "", t.lower())


TABLES = {
    "cut_profiles": {"need": ["codedie", "cutangle"], "cols": {"sn": ["sn"], "desc": ["alumprofiledesc"], "code": ["codedie"], "dim_mm": ["dimensionmm"], "qty": ["qty"], "angle": ["cutangle"], "ref_wh": ["refwh"], "bar": ["usebarlength"], "remarks": ["remarks"]}},
    "cut_accessories": {"need": ["description", "codedie", "unit"], "cols": {"sn": ["sn"], "desc": ["description"], "code": ["codedie"], "qty": ["qty"], "unit": ["unit"]}},
    "glazing": {"need": ["code", "widthmm", "heightmm"], "cols": {"sn": ["sn"], "code": ["code"], "w": ["widthmm"], "h": ["heightmm"], "qty": ["qty"], "area": ["area"], "ref": ["ref", "note"], "props": ["glassproperties"]}},
    "output_list": {"need": ["itemcode", "itemdescription", "qty"], "notneed": ["unit"], "cols": {"sn": ["sn"], "item_code": ["itemcode"], "item_type": ["itemtype"], "desc": ["itemdescription"], "qty": ["qty"], "w": ["lwm", "lwmm", "wmm"], "h": ["hm", "hmm"], "notes": ["notes"]}},
    "indent": {"need": ["itemcode", "itemdescription", "unit", "qty"], "cols": {"sn": ["sn"], "item_code": ["itemcode"], "item_type": ["itemtype"], "desc": ["itemdescription"], "unit": ["unit"], "qty": ["qty"], "l_mm": ["lwmm", "lwm"], "h_mm": ["hmm"], "notes": ["notes"]}},
    "glass_order": {"need": ["glasstag", "quantity"], "cols": {"sn": ["sn"], "tag": ["glasstag"], "qty": ["quantity"]}},
    "mto_lines": {"need": ["inventoryreference", "description"], "cols": {"sn": ["sn"], "code": ["inventoryreference"], "section": ["sectioncategory"], "desc": ["description"], "qty": ["qty"], "qty_spare": ["qtywithspare"], "unit": ["unit"], "length_mm": ["lengthmm"], "width_mm": ["widthmm"], "kg_m": ["weightkgm"], "total_kg": ["totalwieghtkg", "totalweightkg"], "alloy": ["alloy"], "finish": ["finish"], "drawing": ["drawingreference"], "remarks": ["remarkslocation"]}},
}
writers = {}


def w(name, row):
    if name not in writers:
        f = open(os.path.join(out_dir, name + ".csv"), "w", newline="")
        extra = ["outer_w", "outer_h", "outer_area", "inner_w", "inner_h", "inner_area", "outer_treat", "inner_treat", "remarks", "glass"] if name == "glass_order" else []
        fields = list(row.keys()) if name not in TABLES else ["file", "sheet", "category"] + list(TABLES[name]["cols"]) + extra
        writers[name] = (csv.DictWriter(f, fieldnames=fields, restval="", extrasaction="ignore"), f)
        writers[name][0].writeheader()
    writers[name][0].writerow(row)


def label_value(rows, label_pred):
    for r in rows:
        for i, c in enumerate(r):
            if c and label_pred(c):
                for nxt in r[i + 1:]:
                    if nxt:
                        return nxt
                return ""
    return ""


for path in sys.argv[2:]:
    fname = os.path.basename(path)
    wb = openpyxl.load_workbook(path, data_only=True)
    for ws in wb.worksheets:
        rows = [[s(c) for c in r] for r in ws.iter_rows(values_only=True)]
        flat = " ".join(" ".join(r) for r in rows[:12])
        base = {"file": fname, "sheet": ws.title}
        # Cutting-list unit header
        code = label_value(rows[:12], lambda c: c.upper().startswith("CODE:"))
        if code:
            units = label_value(rows[:12], lambda c: c.upper().startswith("QUANTITY OF UNITS"))
            system = next((c for r in rows[:14] for c in r if c.upper().startswith("SYSTEM")), "")
            actual = next((r for r in rows[:16] if any(c.lower().startswith("actual frame") for c in r)), [])
            site = next((r for r in rows[:16] if any(c.lower().startswith("sizes as per site") for c in r)), [])
            nums = lambda r: [c for c in r if re.fullmatch(r"\d+(\.\d+)?", c)]
            title = next((c for r in rows[5:9] for c in r if c and c.isupper() and len(c) > 8 and not c.endswith(":")), "")
            w("cut_units", {**base, "code": code, "title": title, "units": units, "system": system.replace("SYSTEM-", "").replace("SYSTEM", "").strip(" -:"),
                            "colour": label_value(rows[:12], lambda c: c.lower().startswith("aluminum color")),
                            "site_w": (nums(site) + ["", ""])[0], "site_h": (nums(site) + ["", ""])[1],
                            "actual_w": (nums(actual) + ["", ""])[0], "actual_h": (nums(actual) + ["", ""])[1],
                            "project": label_value(rows[:6], lambda c: c.lower().startswith("project name")),
                            "location": label_value(rows[:8], lambda c: c.lower().startswith("location ref"))})
        # Work order cover
        if any(c.startswith("Processing Route") for r in rows[:20] for c in r):
            ticks = {}
            for r in rows:
                for i, c in enumerate(r):
                    if c.upper() == "X" and i + 1 < len(r):
                        lab = next((x for x in r[i + 1:] if x), "")
                        ticks.setdefault("ticked", []).append(lab)
            w("wo_covers", {**base,
                            "wo_no": label_value(rows[:8], lambda c: c.startswith("W.O#") or c.startswith("WO#")),
                            "date": label_value(rows[:8], lambda c: c == "Date:"),
                            "project": label_value(rows[:8], lambda c: c.startswith("Project Name")),
                            "pm": label_value(rows[:8], lambda c: c.startswith("Project Manager")),
                            "revision": label_value(rows[:8], lambda c: c.startswith("Revision")),
                            "pages": label_value(rows[:8], lambda c: c.startswith("Total No. of Pages")),
                            "location": " ".join(x for x in next((r for r in rows[:9] if any(c.startswith("Location Ref") for c in r)), [])[1:] if x),
                            "attention": label_value(rows[:10], lambda c: c.startswith("Attention")),
                            "allocation": label_value(rows[:14], lambda c: c.startswith("Allocation Ref")),
                            "total_qty": label_value(rows[:14], lambda c: c.startswith("Total Quantity")),
                            "total_area": label_value(rows[:14], lambda c: c.startswith("Total Area")),
                            "ticked": " | ".join(ticks.get("ticked", [])),
                            "prepared": label_value(rows, lambda c: c.startswith("Issued / Prepared") or c.startswith("Issued/Prepared")),
                            "notes": " ".join(c for r in rows for c in r if c.lower().startswith(("notes", "note", "refer"))) })
        # Tables
        i = 0
        while i < len(rows):
            hdr = rows[i]
            keys = [norm(c) for c in hdr]
            hit = None
            for tname, td in TABLES.items():
                if all(any(k.startswith(n) for k in keys) for n in td["need"]) and not any(any(k.startswith(n) for k in keys) for n in td.get("notneed", [])):
                    hit = (tname, td)
                    break
            if not hit:
                i += 1
                continue
            tname, td = hit
            colmap = {}
            for canon, pats in td["cols"].items():
                for ci, k in enumerate(keys):
                    if k and any(k.startswith(p) for p in pats) and ci not in colmap.values():
                        colmap[canon] = ci
                        break
            category = ""
            blank = 0
            j = i + 1
            while j < len(rows) and blank < 4:
                r = rows[j]
                txt = " ".join(c for c in r if c)
                if not txt:
                    blank += 1; j += 1; continue
                blank = 0
                rk = [norm(c) for c in r]
                if any(all(any(k.startswith(n) for k in rk) for n in t["need"]) for t in TABLES.values()):
                    break
                if re.match(r"(item category|section)", txt.lower()):
                    category = txt.split(":", 1)[-1].strip(); j += 1; continue
                if txt.lower().startswith(("cutted pieces", "accessories", "glazing", "fly screen", "notes", "total")) and tname not in ("output_list",):
                    if txt.lower().startswith("fly screen"):
                        category = "Fly Screen"; j += 1; continue
                    if tname == "cut_profiles" and txt.lower().startswith("cutted"):
                        break
                    if tname != "glazing":
                        break
                rec = {**base, "category": category}
                for canon, ci in colmap.items():
                    rec[canon] = r[ci] if ci < len(r) else ""
                if tname == "glass_order":
                    # remaining numeric columns: outer w,h,area, inner w,h,area, treatments, notes
                    ci = colmap.get("qty", 2)
                    rest = r[ci + 1:ci + 12]
                    for n, v in zip(["outer_w", "outer_h", "outer_area", "inner_w", "inner_h", "inner_area", "outer_treat", "inner_treat", "remarks"], rest):
                        rec[n] = v
                    rec["glass"] = label_value(rows[:8], lambda c: c.startswith("Glass Description"))
                if any(rec.get(k) for k in ("code", "item_code", "desc", "tag")):
                    w(tname, rec)
                j += 1
            i = j
    print(fname, file=sys.stderr)
for wr, f in writers.values():
    f.close()
