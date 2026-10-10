"""Second build stage: catalogue materials, products/BOM, projects/zones/outputs, MTOs and file manifest.

Usage: python3 -I build_catalogue.py COMPANY_DIR SUPPLY_CHAIN_DIR
Runs after build_imports.py (reads import/06–07 for vendor and material codes). Test data only (doc 09 #26).
"""
import collections
import csv
import glob
import os
import re
import subprocess
import sys
from decimal import Decimal, ROUND_HALF_UP

import openpyxl

base, drive = sys.argv[1], sys.argv[2]
EX, OUT, FILES = (os.path.join(base, d) for d in ("extracted", "import", "files"))
flags = []


def read(path):
    with open(path, newline="", encoding="utf-8") as f:
        return list(csv.DictReader(f))


def write(name, header, rows):
    with open(os.path.join(OUT, name), "w", newline="", encoding="utf-8") as f:
        w = csv.writer(f)
        w.writerow(header)
        w.writerows(rows)
    print(f"{name}: {len(rows)} rows", file=sys.stderr)


def dec(v, default="0"):
    try:
        return Decimal(str(v).strip().replace(",", "") or default)
    except Exception:
        return Decimal(default)


def q3(v):
    return str(v.quantize(Decimal("0.001"), rounding=ROUND_HALF_UP))


def money(v):
    v = dec(v)
    return str(v.quantize(Decimal("0.01"))) if v > 0 else ""


vendors = {r["Vendor name *"]: r["Vendor code"] for r in read(os.path.join(OUT, "06_vendors.csv"))}
V_SHERIF = vendors["Sherif Ali Hassan (El Sherif Aluminium & Accessories)"]
V_ALUMIL, V_VAYRO = vendors["Alumil Misr"], vendors["VAYRO"]
V_CASH = vendors["Cash purchases (unnamed shop)"]
materials = {r["Code / Art No. *"]: r for r in read(os.path.join(OUT, "07_materials.csv"))}
taken = {c.upper() for c in materials}
MAT_HDR = ["Code / Art No. *", "Die no.", "Brand", "Description *", "Category *", "System", "Stock unit *", "Default vendor *",
           "Default vendor item code", "Finish", "Colour", "Width (mm)", "Bar / sheet length (m)", "Thickness (mm)",
           "Weight per metre (kg/m)", "Glass type", "Minimum stock", "Reorder quantity", "Reference last price",
           "Reference price basis", "VAT rate (%)", "Active", "Notes"]


def material(code, name, category, unit, vendor, *, die="", brand="", system="", vendor_code="", finish="", colour="",
             length="", thickness="", weight="", glass="", price="", active="1", notes=""):
    return [code, die, brand, name[:190], category, system, unit, vendor, vendor_code, finish, colour, "", length, thickness,
            weight, glass, "0", "0", money(price), "per_unit" if money(price) else "", "", active, notes[:500]]


# ---------------------------------------------------------------- systems not in a supplier catalogue
write("04b_systems_extra.csv", ["Name *", "Vendor", "Notes"],
      [["Fabrication without profile system", "", "Sheet metal, steel and spacer production (work-order packs FL/GI/BR/LV)"]])

# ---------------------------------------------------------------- Alumil accessory price list → materials
UNIT = {"PCS": "PCS", "PC": "PCS", "MET": "L/M", "M": "L/M", "SET": "SET", "PAIR": "PAIR", "PAA": "PAIR", "KG": "KG",
        "BR": "BAR", "PAC": "PACK"}
store_core = {re.sub(r"\W", "", re.sub(r"(?i)^acc-201-", "", c)).upper(): c for c in materials if c.lower().startswith("acc-201-")}
alumil_rows, alumil_core = [], {}
for r in read(os.path.join(EX, "alumil_accessories_pricelist.csv")):
    code = r["item_code"].strip()
    core = re.sub(r"\W", "", r["alumil_code"].upper().replace("EX-", ""))
    alumil_core.setdefault(core, code)
    if code.upper() in taken or core in store_core:
        continue
    taken.add(code.upper())
    group = (r["commercial_category"] or "").upper()
    category = "Gasket" if "GASKET" in group or "WEATHER" in group else ("Screw/fixing" if "SCREW" in group or "RIVET" in group else "Accessory")
    alumil_rows.append(material(code, r["description"] or code, category, UNIT.get((r["unit"] or "").strip().upper(), "PCS"), V_ALUMIL,
                                brand="Alumil", vendor_code=r["alumil_code"], price=r["net_price_egp"],
                                active="0" if group.startswith("INACTIVE") else "1",
                                notes=f"Alumil price list V11 (07-Jul-2026): list {r['list_price_egp']} EGP, {r['discount_group']}; {r['commercial_group']}"))
write("07b_materials_alumil_pricelist.csv", MAT_HDR, alumil_rows)

# ---------------------------------------------------------------- glass price list → materials
GLASS_VENDOR = {"SAINT GOBAIN": "Saint-Gobain", "SPHINX": "Sphinx Glass", "AGC": "AGC", "SILICON SGS": "Silicon SGS",
                "SG": "SG (glass supplier, to confirm)"}
glass_rows = []
for r in read(os.path.join(EX, "glass_prices.csv")):
    d = r["description"].upper()
    gtype = "laminated" if "LAMINAT" in d else ("double" if "DOUBLE" in d else ("reflective" if re.search(r"REFLECT|PARSOL|SOLARLITE|EURO GR|BLUE|GRAY|BLACK", d) else "clear"))
    th = re.match(r"\s*(\d+)\s*MM", d)
    vendor = vendors.get(GLASS_VENDOR.get(r["supplier"].strip().upper(), ""), V_CASH)
    code = f"GLASS-{int(dec(r['sn'])):03d}"
    flags.append(["07c_materials_glass.csv", code, "Generated code for a glass price-list line", r["description"]])
    glass_rows.append(material(code, r["description"].title(), "Glass", "M2", vendor, thickness=th.group(1) if th else "", glass=gtype,
                               price=r["unit_price_egp_per_m2"], notes=f"Glass price list (PRICE FOR GLASS.xlsx), supplier: {r['supplier'] or 'as available'}"))
    taken.add(code)
write("07c_materials_glass.csv", MAT_HDR, glass_rows)

# ---------------------------------------------------------------- catalogue profiles not stocked → materials
SYS = {"SAMBA 40": "Samba 40", "PANORAMA 52": "Panorama 52", "PANORAMA 62": "Panorama 62", "ROCK 60": "Rock 60",
       "JUMBO -SUPER JUMBO 100": "Jumbo / Super Jumbo 100", "TANGO -TANGO PLUS 60": "Tango / Tango Plus 60", "Kito 20": "Kito 20",
       "COMMON": "Common profiles (El Sherif)", "Ramak": "Ramak", "ACACIA 42": "Acacia 42", "ACACIA 50": "Acacia 50",
       "ALTO 70": "Alto 70", "NANO 55": "Nano 55", "SONATA 45": "Sonata 45", "TEMPO 84": "Tempo 84", "TENDU 120": "Tendu 120",
       "VOLTA 40": "Volta 40", "M7": "Alumil M7 (Smartia curtain wall)", "M35": "Alumil M35", "M940": "Alumil M940",
       "M8200": "Alumil M8200 balustrade", "M9000": "Alumil M9000", "M9400": "Alumil M9400 Soft Line", "M14300": "Alumil M14300",
       "M14600": "Alumil M14600", "M15000": "Alumil M15000", "M45000": "Alumil M45000 lift & slide",
       "Lumiere SW50A": "VAYRO Lumière SW50A façade", "Glide SD90S": "VAYRO Glide SD90S sliding door",
       "Horizon SD60S": "VAYRO Horizon SD60S sliding window", "Passage HW50S": "VAYRO Passage HW50S hinged window",
       "Passage HD60S": "VAYRO Passage HD60S hinged door"}
pages = collections.defaultdict(list)
for r in read(os.path.join(EX, "catalogue_pages.csv")):
    pages[(r["supplier"], r["code"].upper())].append(r["file"])
cat_rows, die_material = [], {}
profiles = [("El Sherif", r["system"], r["code"], "", r["weight_kg_m"], f"OCR {r['confidence']}" + (f"; old die {r['old_no']}" if r["old_no"] else ""))
            for r in read(os.path.join(EX, "profiles_elsherif_ocr.csv"))]
profiles += [(r["supplier"], r["system"], r["code"], r["name"], r["weight_kg_m"], "catalogue text") for r in read(os.path.join(EX, "profiles_alumil_vayro.csv"))]
profiles += [("Alumil", r["system"], r["code"], r["name"], r["weight_kg_m"], "OCR") for r in read(os.path.join(EX, "profiles_alumil_ocr.csv"))]
for supplier, system, code, name, weight, how in profiles:
    if supplier == "El Sherif":
        mcode, vendor, brand = f"Alu-101-{code}", V_SHERIF, "El Sherif"
    elif supplier == "Alumil":
        mcode, vendor, brand = f"Alu-201-{code}", V_ALUMIL, "Alumil"
    else:
        mcode, vendor, brand = code, V_VAYRO, "VAYRO"
    die_material.setdefault((supplier, code.upper()), mcode)
    if mcode.upper() in taken:
        continue
    taken.add(mcode.upper())
    gasket = code.upper().startswith("GTV") or "gasket" in name.lower()
    sysname = SYS.get(system, "")
    cat_rows.append(material(mcode, f"{sysname or system} — {name or 'profile'} {code}".strip(), "Gasket" if gasket else "Aluminium profile",
                             "L/M" if gasket else "BAR", vendor, die=code, brand=brand, system=sysname, vendor_code=code, weight=weight,
                             notes=f"Supplier catalogue profile, not stocked in 2025 ({how})"))
write("07d_materials_catalogue_profiles.csv", MAT_HDR, cat_rows)

# every material code that now exists, with its stock unit and bar length
all_materials = {}
for name in ("07_materials.csv", "07b_materials_alumil_pricelist.csv", "07c_materials_glass.csv", "07d_materials_catalogue_profiles.csv"):
    for r in read(os.path.join(OUT, name)):
        all_materials[r["Code / Art No. *"]] = r


def _norm(text):
    return re.sub(r"[^a-z0-9\u0600-\u06ff]+", " ", (text or "").lower()).strip()


desc_index = [(m, _norm(r["Description *"])) for m, r in all_materials.items()]


def find_material(code, colour="8040SD", desc=""):
    """Cutting-list code → existing material code (store SKU preferred, then catalogue/price-list item)."""
    c = re.sub(r"\s", "", code).upper()
    if not c:
        return None
    exact = [m for m in all_materials if m.upper() == c or m.upper() == code.strip().upper()]
    if exact:
        return exact[0]
    if re.fullmatch(r"M?\d{4,9}", c):  # profile die (El Sherif 8 digits, Alumil M-codes)
        group = "201" if c.startswith("M") else "101"
        cands = [m for m in all_materials if re.sub(r"\s", "", m).upper().startswith(f"ALU-{group}-{c}".replace("M", "M", 1))
                 or re.sub(r"[\s-]", "", m).upper().startswith(f"ALU{group}{c}")]
        for pref in (f"{colour}-6500", colour, "6500", ""):
            hit = [m for m in cands if pref.replace("-", "") in re.sub(r"[\s-]", "", m).upper()]
            if hit:
                return sorted(hit, key=len)[0]
    core = re.sub(r"\W", "", re.sub(r"(?i)^(acc|alu)-\d{3,4}-", "", code)).upper().replace("EX", "", 1) if code else ""
    for m in all_materials:
        mc = re.sub(r"\W", "", re.sub(r"(?i)^(acc|alu)-\d{3,4}-", "", m)).upper()
        if core and (mc == core or mc == core + "00" or (mc.startswith("EX") and mc[2:].startswith(core))):
            return m
    # Store items often use internal numbers and keep the supplier code in the description ("… 0142100").
    token = _norm(code.split("/")[0])
    if len(token.replace(" ", "")) >= 5:
        hits = [m for m, d in desc_index if re.search(rf"(^| ){re.escape(token)}( |$)", d) or token.replace(" ", "") in d.replace(" ", "")]
        if hits:
            return sorted(hits, key=lambda m: (not m[:1].isdigit(), len(m)))[0]
    want = _norm(desc)
    if len(want) >= 8:
        hits = [m for m, d in desc_index if d == want or (d.startswith(want) and len(d) - len(want) < 6)]
        if hits:
            return sorted(hits, key=len)[0]
    return None


# ---------------------------------------------------------------- products + BOM from the work-order packs
units = {r["sheet"].lower(): r for r in read(os.path.join(EX, "template_cut_units.csv"))}
outputs = read(os.path.join(EX, "template_output_list.csv"))
glazing = collections.defaultdict(list)
for r in read(os.path.join(EX, "template_glazing.csv")):
    glazing[r["sheet"].lower()].append(r)
june_desc = {o["item_code"].upper(): o["desc"] for o in outputs if o["file"].startswith("WO-June-V002")}
FIN = {"SD 8040": "RAL8040-SD", "SD-8040": "RAL8040-SD"}
products, bom_rows = [], []


def sheet_code(sheet):
    m = re.match(r"(?i)w\s*0?(\d+)", sheet)
    return f"W{int(m.group(1)):02d}" if m else None


for key, u in units.items():
    w = sheet_code(u["sheet"])
    if not w:
        continue
    code = f"JUNE-{w}"
    sysname = {"ROCK 60": "Rock 60", "JUMBO 100": "Jumbo / Super Jumbo 100"}.get(u["system"].upper(), u["system"])
    desc = june_desc.get(w, u["title"]).strip()
    glass = glazing[key][0]["props"] if glazing[key] else ""
    products.append([code, f"{desc.title()} ({sysname})", "window", sysname, FIN.get(u["colour"].strip().upper(), ""), glass[:190],
                     f"SODIC June villa model V002-B-MD type {w}. From work order WO-June-V002-B-MD-AL-01-00 (test data)."])
products += [
    ["MOB-TH-01", "Top hung window T.H 01 (Alumil M7)", "window", "Alumil M7 (Smartia curtain wall)", "", "", "MOBCO building 07 top-hung window. From WO-MOB-B07-T.H-01 (test data)."],
    ["MOB-TH-01A", "Top hung window T.H 01A (Alumil M7)", "window", "Alumil M7 (Smartia curtain wall)", "", "", "MOBCO building 07 top-hung window variant. From WO-MOB-B07-T.H-01 (test data)."],
    ["MOB-FL", "Aluminium flashing sheet 1 mm (shadow box)", "cladding", "Fabrication without profile system", "RAL7016-SD", "", "MOBCO building 09 spandrel shadow-box sheets. From WO-MOB-B09-FL-01 (test data)."],
    ["MOB-GI", "Galvanised iron sheet 1 mm (spandrel)", "other", "Fabrication without profile system", "", "", "MOBCO building 09 spandrel GI sheets. From WO-MOB-B09-GI-01 (test data)."],
    ["MOB-BR", "Steel bracket 8 mm with washers", "other", "Fabrication without profile system", "", "", "MOBCO building 07 steel brackets, epoxy finish. From WO-MOB-B07-BR-01 (test data)."],
    ["KAR-SP", "Glass spacer / adaptor for CW-52 (single and double glass)", "other", "Panorama 52", "", "", "SODIC Karmell B28 CW29 spacers. From WO-SD-KAR-B28-CW29-SP00 (test data)."],
    ["VYE-LV", "Steel louvre parts (T-cleats, sleeves, boxes)", "other", "Fabrication without profile system", "", "", "SODIC VYE louvre sample 06. From WO-SD-VYE4-B1-LV-06-ST (test data)."],
]
write("10_products.csv", ["Product code *", "Product name *", "Category *", "System *", "Default finish", "Default glass", "Description"], products)

TH = {o["item_code"].split("T.H")[-1].strip(): o for o in outputs if "T.H" in o["item_code"]}
cut_profiles = read(os.path.join(EX, "template_cut_profiles.csv"))
cut_acc = read(os.path.join(EX, "template_cut_accessories.csv"))
sheets = sorted({(r["file"], r["sheet"]) for r in cut_profiles + cut_acc})
for wb, sheet in sheets:
    if "T.H" in sheet:
        product, o = "MOB-TH-" + sheet.replace("T.H", "").strip(), TH.get(sheet.replace("T.H", "").strip(), {})
        n, width, height, colour = dec(o.get("qty", "0")), dec(o.get("w")), dec(o.get("h")), "7016SD"
    else:
        w = sheet_code(sheet)
        u = units.get(sheet.lower())
        if not w or not u:
            continue
        product, n, width, height, colour = f"JUNE-{w}", dec(u["units"]), dec(u["actual_w"]), dec(u["actual_h"]), "8040SD"
    if n <= 0 or width <= 0 or height <= 0:
        flags.append(["11_product_bom.csv", product, "No unit count or size for BOM", sheet])
        continue
    wm, hm = width / 1000, height / 1000
    agg = collections.OrderedDict()
    for r in [x for x in cut_profiles if x["file"] == wb and x["sheet"] == sheet]:
        m = find_material(r["code"], colour)
        if not m:
            flags.append(["11_product_bom.csv", product, "Cutting-list profile not matched to a material", r["code"]])
            continue
        bar = dec(all_materials[m]["Bar / sheet length (m)"], "6.5") or Decimal("6.5")
        bars = dec(r["qty"]) / n * dec(r["dim_mm"]) / 1000 / bar
        a = agg.setdefault(m, {"bars": Decimal(0), "refs": set(), "angles": set(), "notes": set(), "kind": "profile"})
        a["bars"] += bars
        a["refs"].add((r["ref_wh"] or "").strip().upper()[:1])
        a["angles"].add(r["angle"])
        a["notes"].add(r["desc"] or "")
    for r in [x for x in cut_acc if x["file"] == wb and x["sheet"] == sheet]:
        m = find_material(r["code"], colour, r["desc"])
        if not m:
            flags.append(["11_product_bom.csv", product, "Cutting-list accessory not matched to a material", f"{r['code']} {r['desc']}"])
            continue
        a = agg.setdefault(m, {"bars": Decimal(0), "refs": set(), "angles": set(), "notes": set(), "kind": "accessory", "unit": (r["unit"] or "").upper()})
        a["bars"] += dec(r["qty"]) / n
        a["notes"].add(r["desc"] or "")
    for m, a in agg.items():
        if a["kind"] == "profile":
            refs = a["refs"] - {""}
            basis, size = ("width_m", wm) if refs == {"W"} else (("height_m", hm) if refs == {"H"} else ("perimeter_m", 2 * (wm + hm)))
            coef = a["bars"] / size
        elif a.get("unit") in ("L/M", "LM", "M"):
            basis, coef = "perimeter_m", a["bars"] / (2 * (wm + hm))
        else:
            basis, coef = "fixed", a["bars"]
        if coef < Decimal("0.0005"):
            flags.append(["11_product_bom.csv", product, "Coefficient below 0.001 skipped", m])
            continue
        coef = max(coef, Decimal("0.001"))
        bom_rows.append([product, m, q3(coef), basis, " / ".join(sorted(a["angles"] - {""})),
                         ("; ".join(sorted(a["notes"] - {""})))[:250] + f" (cutting list {sheet}, {n} units at {width}×{height} mm)"])
write("11_product_bom.csv", ["Product code *", "Material *", "Quantity coefficient (stock unit) *", "Quantity basis", "Cut angle / ends", "Notes"], bom_rows)

# ---------------------------------------------------------------- projects (2025 cost centres + MTO lookup history)
proj_rows, by_name = [], {}
n = 0
for c in read(os.path.join(OUT, "cost_centres_2025.csv")):
    if c["kind"] != "project":
        continue
    n += 1
    code = f"T25-{n:02d}"
    by_name[c["canonical_name"]] = code
    client = "SODIC" if c["canonical_name"].startswith("SODIC") else c["canonical_name"]
    proj_rows.append([code, c["canonical_name"], client, "developer" if client == "SODIC" else "contractor", "",
                      f"2025 store issues EGP {c['issued_value_egp_2025']}. Drive names: {c['names_in_drive']}"])
mto_book = openpyxl.load_workbook(os.path.join(drive, "Templets", "MTO 13-3-2021#121 REV1.xlsx"), read_only=True, data_only=True)
lookup = mto_book["Category Lookup"]
for row in lookup.iter_rows(min_row=4, values_only=True):
    name, pm, code = (str(row[i]).strip() if len(row) > i and row[i] else "" for i in (1, 2, 3))
    if not name or name in by_name:
        continue
    code = code or f"HIST-{len(proj_rows) + 1:02d}"
    by_name[name] = code
    proj_rows.append([code, name, name, "developer", pm, "Project from the 2019–2021 MTO lookup list (test data)."])
write("12_projects.csv", ["code", "name", "client", "client_type", "project_manager_name", "notes"], proj_rows)

# ---------------------------------------------------------------- zones + output items
ZONES = [
    ("SODIC June (Parcel 1)", "V002-B-MD", "Villa model V002-B-MD — 12 villas (1,4,6,7,8,9,10,11,12,13,14,16)"),
    ("SODIC June (Parcel 1)", "V01-B-RF-MD", "Villa model V01-B-RF-MD — 16 villas"),
    ("MOBCO (Bldg 07 / Bldg 09)", "B07", "Building 07 — typical floor"),
    ("MOBCO (Bldg 07 / Bldg 09)", "B09", "Building 09 — typical floor"),
    ("SODIC Karmell", "B28-CW29", "Building 28 — curtain wall CW29"),
    ("SODIC VYE", "VYE4-B1", "VYE4 block 1 — louvre sample 06"),
]
write("13_project_zones.csv", ["Project code *", "Zone code *", "Zone name *", "Parent zone"],
      [[by_name[p], z, name, ""] for p, z, name in ZONES if p in by_name])
item_rows, seen = [], set()


def add_item(project, zone, product, code, desc, w, h, qty, finish="", glass="", notes=""):
    if project not in by_name:
        return
    w, h, qty = dec(w), dec(h), dec(qty)
    if w <= 0 or h <= 0 or qty <= 0 or qty != qty.to_integral_value():
        flags.append(["14_project_items.csv", code, "Output without usable size/quantity skipped", f"{w}×{h} ×{qty}"])
        return
    key, k = (zone, code), 2
    while key in seen:
        key = (zone, f"{code}-{k}")
        k += 1
    seen.add(key)
    item_rows.append([by_name[project], zone, product, key[1], desc[:190], q3(w), q3(h), int(qty), finish, glass[:190], notes[:250]])


for key, u in units.items():
    w = sheet_code(u["sheet"])
    if w:
        g = glazing[key][0]["props"] if glazing[key] else ""
        add_item("SODIC June (Parcel 1)", "V002-B-MD", f"JUNE-{w}", w, june_desc.get(w, u["title"]), u["actual_w"], u["actual_h"], u["units"],
                 FIN.get(u["colour"].strip().upper(), ""), g, f"Site size {u['site_w']}×{u['site_h']} mm; {u['location']}")
for o in outputs:
    f = o["file"]
    if "T.H" in o["item_code"]:
        add_item("MOBCO (Bldg 07 / Bldg 09)", "B07", "MOB-TH-" + o["item_code"].split("T.H")[-1].strip(), o["item_code"], o["desc"], o["w"], o["h"], o["qty"], notes=o["notes"])
    elif "-FL-" in f:
        add_item("MOBCO (Bldg 07 / Bldg 09)", "B09", "MOB-FL", o["item_code"], o["desc"], o["w"], o["h"], o["qty"], "RAL7016-SD", notes=o["notes"])
    elif "-GI-" in f:
        add_item("MOBCO (Bldg 07 / Bldg 09)", "B09", "MOB-GI", o["item_code"], o["desc"], o["w"], o["h"], o["qty"], notes=o["notes"])
    elif "-BR-" in f:
        add_item("MOBCO (Bldg 07 / Bldg 09)", "B07", "MOB-BR", o["item_code"], f"{o['item_type']} {o['desc']}".strip(), o["w"], o["h"], o["qty"], notes=o["notes"])
    elif "KAR" in f:
        add_item("SODIC Karmell", "B28-CW29", "KAR-SP", re.sub(r"\s+", "", o["item_code"]), f"{o['desc']} {o['item_type']}".strip(), o["h"], "21", o["qty"],
                 notes="Spacer cut length; height is the 21 mm spacer depth")
    elif "LV" in f:
        add_item("SODIC VYE", "VYE4-B1", "VYE-LV", o["item_code"], o["desc"], o["w"], o["h"], o["qty"], notes=o["notes"])
write("14_project_items.csv", ["Project code *", "Zone code", "Product code *", "Output item code *", "Description *", "Width (mm) *",
                               "Height (mm) *", "Quantity (whole pieces) *", "Finish code", "Glass specification", "Notes"], item_rows)

# ---------------------------------------------------------------- MTOs from the 2021 template (Defense House)
SECTION = {"AL-PROFILE": "ALU", "ACCESSORIES": "ACC", "GASKET & BRUSH": "GASKET", "FASTENERS / FIXINGS": "FASTENER"}
UNIT_AR = {"عود": "BAR", "عدد": "PCS", "م/ط": "L/M", "nos.": "PCS", "no.": "PCS"}
mto_rows = []
for r in read(os.path.join(EX, "template_mto_lines.csv")):
    sheet = r["sheet"].strip()
    which = "allocation" if sheet.startswith("MTO Template") else "balance"
    section = SECTION.get((r["category"] or "").upper(), "ALU")
    if which == "allocation":
        qty, unit_raw, length_raw, kg_m, alloy, drawing = r["qty"], r["unit"], r["length_mm"], r["kg_m"], r["alloy"], r["drawing"]
    else:  # balance sheet values sit one column right of their headers
        qty, unit_raw, length_raw, kg_m, alloy, drawing = r["length_mm"], r["width_mm"], r["kg_m"], "", r["drawing"], ""
    unit = UNIT_AR.get((unit_raw or "").strip(), (unit_raw or "PCS").strip().upper()[:30] or "PCS")
    qty = dec(qty)
    if qty <= 0:
        continue
    length = dec(length_raw) if re.fullmatch(r"\d+(\.\d+)?", (length_raw or "").strip()) else Decimal(0)
    mto_rows.append([which, section, "", r["desc"] or r["code"], r["code"], unit, q3(qty), r["finish"], alloy, drawing,
                     q3(length / 1000) if length > 0 else "", kg_m, r["remarks"]])
write("15_mto_lines_defense_house.csv", ["mto", "Section", "Material (optional)", "Description", "Art / code reference", "Quantity unit",
                                         "Required quantity", "Finish", "Alloy", "Drawing reference", "Length (m)", "Weight per metre (kg/m)", "Remarks"], mto_rows)

# ---------------------------------------------------------------- file manifest (entity, key, category, path, note)
files = []
for r in read(os.path.join(EX, "product_drawings.csv")):
    files.append(["product", r["product_code"], "drawing", f"files/drawings/{r['file']}", f"Shop drawing from {r['workbook']} sheet {r['sheet']}"])
attached = set()
for (supplier, code), imgs in pages.items():
    m = die_material.get((supplier, code))
    targets = [m] if m else []
    group = {"El Sherif": "101", "Alumil": "201"}.get(supplier)
    if group:  # store SKUs of the same die get the page too
        targets += [c for c in materials if re.sub(r"[\s-]", "", c).upper().startswith(f"ALU{group}{code}".replace("-", ""))]
    for t in targets:
        if t and t in all_materials and (t, imgs[0]) not in attached:
            attached.add((t, imgs[0]))
            files.append(["material", t, "drawing", f"files/catalogue/{imgs[0]}", f"{supplier} catalogue page for {code}"])
os.makedirs(os.path.join(FILES, "catalogue_pdf"), exist_ok=True)
for path in sorted(glob.glob(os.path.join(drive, "Cataloge*", "**", "*.pdf"), recursive=True)):
    vendor = V_SHERIF if "Sherif" in path else (V_ALUMIL if "ALUMIL" in path else V_VAYRO)
    parts = [path]
    if os.path.getsize(path) > 19 * 1024 * 1024:
        pages_n = int(re.search(r"Pages:\s+(\d+)", subprocess.run(["pdfinfo", path], capture_output=True, text=True).stdout).group(1))
        chunks = int(os.path.getsize(path) // (18 * 1024 * 1024)) + 1
        per = -(-pages_n // chunks)
        stem = re.sub(r"[^A-Za-z0-9]+", "-", os.path.basename(path)[:-4]).strip("-")
        parts = []
        for i in range(chunks):
            target = os.path.join(FILES, "catalogue_pdf", f"{stem}-part{i + 1}.pdf")
            if not os.path.exists(target):
                subprocess.run(["qpdf", path, "--pages", ".", f"{i * per + 1}-{min(pages_n, (i + 1) * per)}", "--", target], check=True)
            if os.path.getsize(target) <= 20 * 1024 * 1024:
                parts.append(target)
            else:
                flags.append(["16_files.csv", os.path.basename(target), "Catalogue part still above 20 MB; not attached", ""])
    for p in parts:
        files.append(["vendor", vendor, "document", os.path.relpath(p, base) if p.startswith(base) else p, f"Supplier catalogue {os.path.basename(path)}"])
for r in [("vendor", V_ALUMIL, "document", os.path.join(drive, "Cataloge for system supplier-ALUMIL", "20-Alumil MISR_ACC_Pricelist_07072026_V11_For Sales - Copy.xlsx"), "Alumil accessory price list V11"),
          ("project", by_name.get("SODIC June (Parcel 1)"), "document", os.path.join(drive, "Templets", "WO-June-V002-B-MD-AL- 01 -00.xlsx"), "Work order pack WO-June-V002-B-MD-AL-01-00"),
          ("project", by_name.get("SODIC June (Parcel 1)"), "document", os.path.join(drive, "Templets", "More..", "WO-SD-June-V01-B-RF-MD -GL 1 -00.xlsx"), "Glass work order WO-SD-June-V01-B-RF-MD-GL-01-00"),
          ("project", by_name.get("MOBCO (Bldg 07 / Bldg 09)"), "document", os.path.join(drive, "Templets", "More..", "WO-MOB-B09-FL-01-Rev.01.xlsx"), "Work order WO-MOB-B09-FL-01"),
          ("project", by_name.get("MOBCO (Bldg 07 / Bldg 09)"), "document", os.path.join(drive, "Templets", "More..", "WO-MOB-B09-GI-01-Rev.00.xlsx"), "Work order WO-MOB-B09-GI-01"),
          ("project", by_name.get("MOBCO (Bldg 07 / Bldg 09)"), "document", os.path.join(drive, "Templets", "More..", "WO-MOB-B07-T.H-01-Rev.01.xlsx"), "Work order WO-MOB-B07-T.H-01"),
          ("project", by_name.get("MOBCO (Bldg 07 / Bldg 09)"), "document", os.path.join(drive, "Templets", "More..", "WO-MOB-B07-BR-01-Rev.02.xlsx"), "Work order WO-MOB-B07-BR-01"),
          ("project", by_name.get("SODIC Karmell"), "document", os.path.join(drive, "Templets", "More..", "WO-SD- KAR-B28 CW29-SP00.xlsx"), "Work order WO-SD-KAR-B28-CW29-SP00"),
          ("project", by_name.get("SODIC VYE"), "document", os.path.join(drive, "Templets", "More..", "WO-SD-VYE4-B1- LV -06-ST-Rev 01.xlsx"), "Work order WO-SD-VYE4-B1-LV-06-ST"),
          ("project", by_name.get("Defense House"), "document", os.path.join(drive, "Templets", "MTO 13-3-2021#121 REV1.xlsx"), "MTO 37/2019/121 rev 1 (2021)")]:
    if r[1] and os.path.exists(r[3]):
        files.append(list(r))
repo = os.path.abspath(os.path.join(base, "..", "..", ".."))
for row in files:  # company-folder paths stay relative; Drive paths become "@repo/…" (the seeder runs in Docker)
    full = os.path.abspath(row[3] if os.path.isabs(row[3]) else os.path.join(base, row[3]))
    row[3] = os.path.relpath(full, base) if full.startswith(os.path.abspath(base)) else "@repo/" + os.path.relpath(full, repo)
write("16_files.csv", ["entity", "key", "category", "path", "note"], files)
with open(os.path.join(OUT, "_flags_catalogue.csv"), "w", newline="", encoding="utf-8") as f:
    csv.writer(f).writerows([["file", "record", "issue", "detail"]] + flags)
print(f"flags: {collections.Counter(x[2] for x in flags)}", file=sys.stderr)
