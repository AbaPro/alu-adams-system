"""Build importer-ready CSVs from database/seeds/company/extracted/.

Usage: python3 -I build_imports.py COMPANY_DIR SUPPLY_CHAIN_DIR
Headers match the system's Import data templates (Settings → Import). Every inferred value is listed in
import/_flags.csv so a person can confirm it before the real import (Phase 1.7).
"""
import collections
import csv
import json
import os
import re
import sys
from decimal import Decimal

import openpyxl

base, drive = sys.argv[1], sys.argv[2]
EX, OUT = os.path.join(base, "extracted"), os.path.join(base, "import")
os.makedirs(OUT, exist_ok=True)
flags = []


def flag(file, key, issue, detail=""):
    flags.append({"file": file, "record": key, "issue": issue, "detail": detail})


def read(name):
    with open(os.path.join(EX, name), newline="", encoding="utf-8") as f:
        return list(csv.DictReader(f))


def write(name, header, rows):
    with open(os.path.join(OUT, name), "w", newline="", encoding="utf-8") as f:
        w = csv.writer(f)
        w.writerow(header)
        w.writerows(rows)
    print(f"{name}: {len(rows)} rows", file=sys.stderr)


def dec(v):
    try:
        return Decimal(str(v).strip() or "0")
    except Exception:
        return Decimal(0)


def money(v):
    v = dec(v)
    return f"{v.quantize(Decimal('0.01'))}" if v > 0 else ""


# ---------------------------------------------------------------- vendors
# canonical name: (category, aliases as written in the Drive files)
VENDORS = {
    "Sherif Ali Hassan (El Sherif Aluminium & Accessories)": ("Aluminium", ["Sherif Ali Hassan", "El Sherif"]),
    "Alumil Misr": ("Aluminium", ["Alumil", "ALUMIL"]),
    "DPG": ("Aluminium", ["DPG"]),
    "Delmar": ("Aluminium", ["DELMAR", "Delmar"]),
    "Delmar Paints": ("Services", ["Delmar Paints"]),
    "Hydro Metal Industries": ("Aluminium", ["Hydro Metal Industries"]),
    "Egypt UAE": ("Aluminium", ["Egypt UAE"]),
    "Arab Mechanical Engineering Company": ("Steel", ["Arab Mechanical Engineering Company"]),
    "ALU KING": ("Aluminium", ["ALU KING"]),
    "ALU MISR": ("Aluminium", ["ALU MISR"]),
    "Ultra Metal": ("Aluminium", ["ULTRA METAL"]),
    "Futal": ("Aluminium", ["Futal"]),
    "Techno Bond": ("Aluminium", ["Techno Bond", "Technobond"]),
    "Khan for International Trade (Alcobond)": ("Aluminium", ["Khan for International Trade - Alcobond", "Alcobond"]),
    "Roya for Aluminium Trade": ("Aluminium", ["Roya for aluminium trade company", "رؤية", "مرتجع شركة رؤية"]),
    "Egypt's Minerals": ("Steel", ["Egypt's minerals"]),
    "Cash purchases (unnamed shop)": ("Accessories", ["Cash Vendor", "CASH", "نقدي"]),
    "El Ameer": ("Accessories", ["ELAMEER", "ELAMMER"]),
    "Middle East Company": ("Accessories", ["شركه الشرق الاوسط"]),
    "Kayan Commercial Supplies": ("Accessories", ["kayan Commercial Supplies"]),
    "Nashaat Fekry": ("Accessories", ["NSH’T FEKRY"]),
    "Al Nour Company": ("Accessories", ["شركه النور", "شركة النور"]),
    "Yassin Trading and Supplies": ("Accessories", ["Yassin Trading and Supplies"]),
    "El Desouky Trading Est.": ("Accessories", ["مؤسسه الدسوقي للتجاره"]),
    "Cairo Machinery": ("Accessories", ["Cairo Machinery"]),
    "ETACO": ("Accessories", ["ETACO"]),
    "ITACO": ("Accessories", ["ITACO"]),
    "Y Double M (YMM for Trade)": ("Accessories", ["Y Double M", "YMM For trade"]),
    "El Islamia Plast": ("Accessories", ["الاسلامية بلاست", "الإسلامية بلاست"]),
    "Falcon (Falcon Silent)": ("Accessories", ["FALCON", "Falcon Silent", "فالكون سيلنت"]),
    "Hi Fixing": ("Accessories", ["Hi Fixing"]),
    "Top Fixing": ("Accessories", ["TOP FIXING"]),
    "El Hasan": ("Accessories", ["EL-hasan", "EL-HASAN"]),
    "Alpha Tech": ("Accessories", ["الفا تك"]),
    "ACT": ("Accessories", ["ACT"]),
    "Egyptian Supplies Est.": ("Accessories", ["الموسسه المصريه", "المؤسسه المصريه للتوريدات"]),
    "F-S": ("Accessories", ["F-S"]),
    "Elements": ("Accessories", ["ELEMENTS"]),
    "Arab Trading Company": ("Accessories", ["الشركة العربية للتجارة"]),
    "Synergy": ("Accessories", ["synergy"]),
    "Misr Nails Company": ("Accessories", ["شركه مصر للمسامير", "شركة مصر للمسامير", "مصر للمسامير"]),
    "Al Rowan Est.": ("Accessories", ["موسسه الروان"]),
    "Lab Toby": ("Accessories", ["لاب توبي"]),
    "Swedex": ("Accessories", ["سويدكس"]),
    "Office Kit": ("Accessories", ["اوفيس كيت"]),
    "Al Haramain Adhesives Est.": ("Accessories", ["مؤسسه الحرمين", "الحرمين للادوات اللاصقه"]),
    "Rockal": ("Accessories", ["ROCKAL"]),
    "El Fagala Supplies": ("Accessories", ["الفجاله للتوريدات"]),
    "El Sheikh Showroom": ("Accessories", ["معرض الشيخ"]),
    "Trust Supplies": ("Accessories", ["تراست للتوريدات"]),
    "United Electric": ("Accessories", ["يونايتيد اليكتريك"]),
    "El Sewedy": ("Accessories", ["السويدي"]),
    "Egyptian Life Decor": ("Accessories", ["الحياة المصرية للديكور"]),
    "Hanotex Rubber": ("Accessories", ["هانوتكس للكاوتشك"]),
    "Furniture Office Supplies": ("Accessories", ["فورنتشر للاثاث المكتبى"]),
    "Mega": ("Accessories", ["MEGA"]),
    "Calminti": ("Accessories", ["كالمينتي"]),
    "Future": ("Accessories", ["FUTURE"]),
    "Geko": ("Accessories", ["GEKO"]),
    "Petco": ("Accessories", ["PETCO"]),
    "Al Mona Company": ("Accessories", ["شركة المني"]),
    "Taiba Import & Trade": ("Accessories", ["طيبه للاستيراد والتجاره"]),
    "Engineering Est.": ("Accessories", ["المؤسسة الهندسية"]),
    "Al Baraka Est.": ("Accessories", ["مؤسسة البركة"]),
    "Al Tawheed Trading Est.": ("Accessories", ["مؤسسة التوحيد للتجارة"]),
    "Al Fath Est.": ("Accessories", ["مؤسسة الفتح"]),
    "Abu Zaabal external processing": ("Services", ["تشغيل خارجي ابو زعبل"]),
    "Saint-Gobain": ("Glass", ["SAINT GOBAIN"]),
    "Sphinx Glass": ("Glass", ["SPHINX"]),
    "AGC": ("Glass", ["AGC"]),
    "Silicon SGS": ("Glass", ["SILICON SGS"]),
    "SG (glass supplier, to confirm)": ("Glass", ["SG"]),
    "VAYRO": ("Aluminium", ["VAYRO"]),
}
VENDOR_ALIAS = {}
for canon, (_, aliases) in VENDORS.items():
    for a in aliases:
        VENDOR_ALIAS[a.strip().lower()] = canon
vcode = {canon: f"V-{i:03d}" for i, canon in enumerate(VENDORS, 1)}

# ---------------------------------------------------------------- cost centres
CC = {
    "SODIC June (Parcel 1)": ("project", ["SODIC JUNE PRCEL 1", "JUNE", "SODIC JUNE"]),
    "SODIC VYE": ("project", ["SODIC VYE", "VYE"]),
    "SODIC VYE – NEO": ("project", ["SODIC VYE -NEO", "NEO VYE"]),
    "SODIC VYE – NOVA": ("project", ["NOVA VYE"]),
    "SODIC Karmell": ("project", ["SODIC KARMELL", "karmell", "KARMLL", "karmel", "SODIC KARMELLE"]),
    "MOBCO (Bldg 07 / Bldg 09)": ("project", ["MOBCO", "mobco", "Mobco-Bldg 09", "Mobco-Bldg 07", "Mobco-B07"]),
    "El Soadaa": ("project", ["ELSOADAA", "AL- SOADA", "مشروع السعدا"]),
    "Monorail": ("project", ["MONORAIL", "MONORIL"]),
    "R5": ("project", ["R-5", "R5"]),
    "Toshka": ("project", ["TOSHKA"]),
    "MUST University": ("project", ["MUST", "MUST UNIVERSITY"]),
    "Hart Work": ("project", ["HART WORK"]),
    "Old City": ("project", ["OLD CITY", "OLDCILS"]),
    "Kafr El Sheikh Mosque": ("project", ["Kafr El Sheikh Mosque"]),
    "HSR": ("project", ["HSR"]),
    "Soul": ("project", ["SOUL"]),
    "Ahmed Ali – Bulaq": ("project", ["Ahmed Ali - Bulaq"]),
    "Mohamed Salah – Zakat Foundation": ("project", ["Mohamed Salah - Zakat Foundation"]),
    "Dawlia 21": ("project", ["DAWLIA 21"]),
    "Senate (Majlis El Shoyoukh)": ("project", ["مجلس الشيوخ"]),
    "High-speed train": ("project", ["القطار السريع"]),
    "Mountain View": ("project", ["Mountain View"]),
    "Next Bank": ("project", ["NEXT BANK"]),
    "United Bank": ("project", ["United Bank"]),
    "Giza Plateau": ("project", ["GIZA PLATEAU"]),
    "Azalia": ("project", ["AZALIA"]),
    "VW showroom": ("project", ["VW SHAW ROOM"]),
    "Egypt UAE (project)": ("project", ["Egypt UAE"]),
    "Delmar (project)": ("project", ["Delmar", "DELMAR"]),
    "Mohamed Moawad": ("private", ["MOHAMED MOAWD", "MOHAMED MOAWAD"]),
    "Ehab Tantawi": ("private", ["ايهاب طنطاوي", "Ehab Tantawi"]),
    "Mustafa Haroun": ("private", ["Mustafa Haroun", "MOSTAFA HARON"]),
    "Yasser Haroun": ("private", ["Mr. Yasser Haroun", "Mr.YASSER HARON"]),
    "Yasmin Haroun": ("private", ["Yasmin Haroun", "M/ YASMEEN", "MR.YASSMIN"]),
    "Khaled Rasmy": ("private", ["KHALED RASMY", "خالد رسمي"]),
    "Kamal Rasmy villa": ("private", ["فيلا كمال رسمي"]),
    "Khaled Dagwy villa": ("private", ["فيلا خالد دجوي"]),
    "Mohamed Khattab villa": ("private", ["فيلا م /محمد خطاب"]),
    "Noha villa": ("private", ["فيلا نهي"]),
    "Dr. Seham El-Gendy": ("private", ["DR.Seham EL-Gendy"]),
    "Soha El-Gendy": ("private", ["SOHA ELGENDY"]),
    "Mr. Mamdouh": ("private", ["Mr. Mamdouh"]),
    "Mr. Wagdy villa": ("private", ["MR.Wagdy", "مرتجع فيلا وجدي"]),
    "Mahmoud El Haram": ("private", ["Mahmoud Elharm"]),
    "Amr Desouky": ("private", ["AMR DSOKY"]),
    "Tariq Hamed": ("private", ["Tariq Hamed"]),
    "Ghada Adel": ("private", ["GHADA ADEL"]),
    "Dr. Sayed": ("private", ["DR. SAYD"]),
    "Ahmed Fawzy": ("private", ["احمد فوزي"]),
    "Meetal": ("private", ["MEETAL"]),
    "Mahmoud": ("private", ["MAHMOUD"]),
    "Factory (production)": ("internal", ["Factory", "foctory", "Factory "]),
    "Management / offices": ("internal", ["Management", "MAnagement"]),
    "Installations department": ("internal", ["إدارة التركيبات"]),
    "Quality control": ("internal", ["Q . C"]),
    "Surveying": ("internal", ["SURVEYING"]),
    "Company materials truck": ("internal", ["سياره نقل خامات الشركه"]),
    "Hotel (to confirm)": ("internal", ["الفندق"]),
    "Tamer Gad (staff issue)": ("internal", ["TAMER GAD"]),
    "Mock-up": ("sample", ["mockup"]),
    "Wizarix showroom sample": ("sample", ["معرض ويزريكس"]),
    "Showroom sample": ("sample", ["عينه للمعرض"]),
    "Shepherd sample": ("sample", ["عينه شيبرد"]),
    "Abu Zaabal external processing": ("processing", ["تشغيل خارجي ابو زعبل"]),
    "Return to Sherif Ali Hassan": ("vendor_return", ["Sherif Ali Hassan"]),
    "Return to Alumil": ("vendor_return", ["ALUMIL"]),
    "Return to El Ameer": ("vendor_return", ["ELAMMER"]),
    "Return to Roya": ("vendor_return", ["مرتجع شركة رؤية"]),
    "Return to Yassin Trading": ("vendor_return", ["Yassin Trading and Supplies"]),
    "Return to Egypt's Minerals": ("vendor_return", ["Egypt's minerals"]),
    "Accessory sales (October)": ("sales", ["مبيعات اكسسوار أكتوبر"]),
}
CC_ALIAS = {}
for canon, (_, aliases) in CC.items():
    for a in aliases:
        CC_ALIAS.setdefault(a.strip().lower(), canon)

stats_alu = json.load(open(os.path.join(EX, "store_aluminium_stats.json")))
stats_acc = json.load(open(os.path.join(EX, "store_accessories_stats.json")))
cc_rows = collections.defaultdict(lambda: {"aliases": collections.Counter(), "moves": 0})
for st, store in ((stats_alu, "aluminium"), (stats_acc, "accessories")):
    for name, n in st["to"]:
        canon = CC_ALIAS.get(name.strip().lower())
        key = canon or f"? {name}"
        cc_rows[key]["aliases"][f"{name} ({store})"] += n
        cc_rows[key]["moves"] += n
issue_value = collections.Counter()
for store in ("aluminium", "accessories"):
    for m in read(f"store_{store}_movements.csv"):
        if m["to"] and m["movement"] in ("To Factory", "To Site"):
            canon = CC_ALIAS.get(m["to"].strip().lower()) or f"? {m['to']}"
            issue_value[canon] += dec(m["qty"]) * dec(m["price"])
write("cost_centres_2025.csv", ["canonical_name", "kind", "issue_lines_2025", "issued_value_egp_2025", "names_in_drive"],
      sorted(([k, CC.get(k, ("unclassified",))[0], v["moves"], money(issue_value[k]) or "0.00",
               "; ".join(f"{a}×{n}" for a, n in v["aliases"].most_common())] for k, v in cc_rows.items()),
             key=lambda r: -float(r[3])))

# ---------------------------------------------------------------- lookups
write("01_units_new.csv", ["Code *", "Name *", "Decimal places *"],
      [["PAIR", "Pair", 0], ["M3", "Cubic metre", 3], ["PACK", "Pack / bag", 0]])
write("02_material_categories_new.csv", ["Name *", "Parent category"],
      [["Cladding (ACP)", ""], ["Stainless steel", ""], ["Tools & consumables", ""]])

RAL_NAMES = {"1013": "Oyster white", "7001": "Silver grey", "7003": "Moss grey", "7015": "Slate grey", "7016": "Anthracite grey",
             "7024": "Graphite grey", "8019": "Grey brown", "9001": "Cream", "9005": "Jet black", "9006": "White aluminium",
             "9007": "Grey aluminium", "9010": "Pure white", "9011": "Graphite black", "9016": "Traffic white"}


def finish_of(raw):
    """Normalise a store colour text to a finish code. Returns (code, name, type) or None."""
    t = re.sub(r"(?i)^\s*c?o?l?o?r\s*:?\s*", "", raw or "").strip()
    if not t or t.upper() in ("0", ": WITHOUT COST", "FALSE") or t.lower().startswith("length"):
        return None
    u = t.upper().replace(" ", "").replace("RAL", "")
    if u in ("MF", "MILL", "MILLFINISH"):
        return ("MF", "Mill finish", "mill")
    if "ANOD" in u:
        return ("ANODIZED", "Anodized", "anodize")
    m = re.fullmatch(r"(?:SD)?(\d{4})(SDF|SD|A|MATTE)?(?:SD)?", u)
    if m:
        n, suf = m.group(1), m.group(2) or ("SD" if u.startswith("SD") else "")
        if n == "1000" and suf == "A":
            return ("1000A", "Alumil colour 1000A", "powder")
        code = f"RAL{n}" + (f"-{suf}" if suf else "")
        name = f"RAL {n} {RAL_NAMES.get(n, '')}".strip() + {"SD": " (SD finish)", "SDF": " (SDF finish)", "A": " (A finish)", "MATTE": " matte"}.get(suf, "")
        return (code, name, "powder")
    m = re.fullmatch(r"(?:N0|NO)[.-]?(\d+)", u)
    if m:
        return (f"NO-{m.group(1)}", f"Colour No. {m.group(1)} (to confirm)", "powder")
    return (re.sub(r"[^A-Z0-9-]", "", u)[:30] or None, t, "powder") if re.sub(r"[^A-Z0-9-]", "", u) else None


alu_items = read("store_aluminium_items.csv")
acc_items = read("store_accessories_items.csv")
finishes = {}
for it in alu_items:
    f = finish_of(it["colour"])
    if f:
        finishes.setdefault(f[0], f)
        if "to confirm" in f[1] or f[0].endswith(("-SD", "-SDF", "-A")):
            pass
write("03_finishes.csv", ["Code *", "Name *", "Type *"], sorted([[c, n, t] for c, n, t in finishes.values()]))
flag("03_finishes.csv", "SD / SDF / A suffixes", "Meaning of colour suffixes unknown (texture? supplier series?)", "e.g. 7024SD vs 7024SDF vs 7024")

SYSTEMS = [  # name, vendor, die prefixes (El Sherif 8-digit dies) or description prefixes
    ("Acacia 42", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", [], []),
    ("Acacia 50", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", [], []),
    ("Alto 70", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", [], []),
    ("Common profiles (El Sherif)", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", ["9001", "9002", "9003", "9005", "9008"], ["SH-80"]),
    ("Jumbo / Super Jumbo 100", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", ["2100"], ["J-10"]),
    ("Kito 20", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", ["5025", "5027", "5028", "5900"], ["K-20", "KI-22", "AC-FLY"]),
    ("Nano 55", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", [], []),
    ("Panorama 52", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", ["3052"], ["CW-52"]),
    ("Panorama 62", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", ["3062"], ["CW-62"]),
    ("Ramak", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", [], []),
    ("Rock 60", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", ["1061"], ["RC-60"]),
    ("Samba 40", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", ["1040"], []),
    ("Sonata 45", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", ["1045", "8045"], ["SH-45"]),
    ("Tango / Tango Plus 60", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", ["2060"], ["TG-60"]),
    ("Tempo 84", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", ["2084"], ["TE-"]),
    ("Tendu 120", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", [], []),
    ("Volta 40", "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", [], []),
    ("Alumil M7 (Smartia curtain wall)", "Alumil Misr", [], ["M7", "M-7"]),
    ("Alumil M6 curtain wall", "Alumil Misr", [], ["CW-M6"]),
    ("Alumil M35", "Alumil Misr", [], []),
    ("Alumil M940", "Alumil Misr", [], []),
    ("Alumil M8200 balustrade", "Alumil Misr", [], []),
    ("Alumil M9000", "Alumil Misr", [], ["M-900 ", "M900"]),
    ("Alumil M9400 Soft Line", "Alumil Misr", [], ["M-9400", "M9400"]),
    ("Alumil M14300", "Alumil Misr", [], ["M-14300"]),
    ("Alumil M14600", "Alumil Misr", [], ["M-14600", "M14600"]),
    ("Alumil M15000", "Alumil Misr", [], []),
    ("Alumil M45000 lift & slide", "Alumil Misr", [], ["M-45000"]),
    ("Alumil Smartia P100/P200", "Alumil Misr", [], ["SMARTIA-P100"]),
    ("VAYRO Lumière SW50A façade", "VAYRO", [], []),
    ("VAYRO Glide SD90S sliding door", "VAYRO", [], []),
    ("VAYRO Horizon SD60S sliding window", "VAYRO", [], []),
    ("VAYRO Passage HW50S hinged window", "VAYRO", [], []),
    ("VAYRO Passage HD60S hinged door", "VAYRO", [], []),
]
write("04_systems.csv", ["Name *", "Vendor", "Notes"],
      [[n, vcode[v], "From supplier catalogue in Drive (2026)"] for n, v, _, _ in SYSTEMS])
write("05_warehouses.csv", ["Name *", "Location", "Manager", "Factory store"],
      [["Factory – aluminium store", "Factory", "", "1"], ["Factory – accessories & tools store", "Factory", "", "1"]])
flag("05_warehouses.csv", "both", "Two store ledgers exist in the Drive; confirm they are two physical stores, their location and storekeeper", "")

# ---------------------------------------------------------------- materials
def die_of(code):
    m = re.match(r"(?i)^alu-(\d{3})-\s*(.+?)(?:\s+-\s+.*)?$", code)
    if not m:
        return None, None
    return m.group(1), re.sub(r"\s+", "", m.group(2)).upper().replace("M-", "M")


def system_of(group, die, desc):
    d = (desc or "").upper()
    for name, _, dies, prefixes in SYSTEMS:
        if group == "101" and die and any(die.startswith(p) for p in dies):
            return name
    for name, _, _, prefixes in SYSTEMS:
        if any(d.startswith(p.upper()) for p in prefixes):
            return name
    return ""


weights = {}
for r in read("profiles_elsherif_ocr.csv"):
    weights.setdefault(("101", r["code"]), (r["weight_kg_m"], f"El Sherif catalogue {r['system']} p.{r['page']} (OCR, {r['confidence']})"))
for r in read("profiles_alumil_vayro.csv") + [dict(x, supplier="Alumil", source_file=x["system"], method="ocr") for x in read("profiles_alumil_ocr.csv")]:
    if r["supplier"] == "Alumil":
        weights.setdefault(("201", r["code"].upper()), (r["weight_kg_m"], f"Alumil {r['source_file']} p.{r['page']} ({r['method']})"))

closing = {r["code"]: r for r in read("store_aluminium_closing.csv") + read("store_accessories_closing.csv")}
BRAND_VENDOR = {"101": "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", "201": "Alumil Misr", "210": "Alumil Misr"}
BRAND_NAME = {"El Sherif": "Sherif Ali Hassan (El Sherif Aluminium & Accessories)", "Alumil": "Alumil Misr"}

alumil_list = {}
for r in read("alumil_accessories_pricelist.csv") if os.path.exists(os.path.join(EX, "alumil_accessories_pricelist.csv")) else []:
    alumil_list[re.sub(r"\W", "", r["alumil_code"].upper().replace("EX-", ""))] = r
cut_units = {}
for r in read("template_cut_accessories.csv"):
    cut_units.setdefault(re.sub(r"\s", "", r["code"]).upper(), r["unit"].upper())
UNIT = {"BAR": "BAR", "M2": "M2", "SHEET": "SHEET", "K.G": "KG", "KG": "KG", "M3": "M3", "PCS": "PCS", "PC": "PCS", "SET": "SET",
        "PAIR": "PAIR", "PAA": "PAIR", "MET": "L/M", "M": "L/M", "L/M": "L/M", "LM": "L/M", "PAC": "PACK", "BR": "BAR"}
CATEGORY = {"Aluminium": "Aluminium profile", "GLASS": "Glass", "Cladding": "Cladding (ACP)", "STEEL": "Iron/steel",
            "STAL STEEL": "Stainless steel", "Tools": "Tools & consumables", "Local": "Accessory", "Accessories": "Accessory"}
GASKET = re.compile(r"(?i)gasket|weather ?strip|wool ?pile|brush|epdm|كاوتش|فورش|جوان|^GT ?\d|backer rod")
FIXING = re.compile(r"(?i)screw|rivet|fisher|anchor|bolt|nut|washer|مسمار|مسامير|صامولة|فيشر|برشام|^acc-801")

mat_rows, sup_rows, open_rows, open_ex = [], [], {"aluminium": [], "accessories": []}, []
CODE_MAP, _long = {}, collections.Counter()


def mcode(raw, store="aluminium"):
    """Store codes longer than the 80-character material code limit get a generated code (flagged)."""
    raw = raw.strip()
    if len(raw) <= 80:
        return raw
    if raw not in CODE_MAP:
        prefix = "ALU" if store == "aluminium" else "ACC"
        _long[prefix] += 1
        CODE_MAP[raw] = f"{prefix}-L{_long[prefix]:03d}"
        flag("07_materials.csv", CODE_MAP[raw], "Store code longer than 80 characters; generated code, original kept as description", raw)
    return CODE_MAP[raw]


for store, items in (("aluminium", alu_items), ("accessories", acc_items)):
    known = {i["code"] for i in items}
    extra = [{"code": c, "description": closing[c]["description"], "category": closing[c]["category"], "length": "", "colour": "",
              "brand": "", "unit": closing[c]["unit"], "price": "", "notes": "missing from CODE list; found in ledger"}
             for c in (stats_alu if store == "aluminium" else stats_acc)["ledger_codes_missing_from_item_list"] if c in closing and c not in known]
    for it in items + extra:
        raw_code = it["code"].strip()
        code = mcode(raw_code, store)
        desc = (raw_code if code != raw_code else (it["description"] or code))[:190]
        cat = CATEGORY.get(it["category"], "Accessory" if store == "accessories" else "Aluminium profile")
        if cat == "Accessory" and GASKET.search(desc + " " + code):
            cat = "Gasket"
        elif cat == "Accessory" and FIXING.search(desc + " " + code):
            cat = "Screw/fixing"
        group, die = die_of(code) if store == "aluminium" else (None, None)
        m = re.match(r"(?i)^acc-(\d{3,4})-\s*(.+)$", code)
        if m:
            group, die = m.group(1), m.group(2).strip()
        system = system_of(group, die, desc) if store == "aluminium" else ""
        # unit
        raw_unit = (it["unit"] or "").strip().upper()
        unit = UNIT.get(raw_unit)
        if not unit:
            key = re.sub(r"\W", "", (die or code).upper().replace("EX-", ""))
            if key in alumil_list:
                unit = UNIT.get(alumil_list[key]["unit"].strip().upper())
            if not unit and re.sub(r"\s", "", code).upper() in cut_units:
                unit = UNIT.get(cut_units[re.sub(r"\s", "", code).upper()])
            if not unit:
                unit = "L/M" if cat == "Gasket" else "PCS"
                flag("07_materials.csv", code, "Stock unit assumed", unit)
        # length / finish
        length = ""
        lm = re.search(r"(\d{3,5})", it["length"] or "")
        if lm and store == "aluminium" and 1000 <= int(lm.group(1)) <= 9000:
            length = str(Decimal(lm.group(1)) / 1000)
        if not length:
            lm = re.search(r"-\s*(\d{4})\s*(?:-T6)?\s*$", code)
            if lm and store == "aluminium":
                length = str(Decimal(lm.group(1)) / 1000)
        fin = finish_of(it["colour"]) if store == "aluminium" else None
        # vendor
        cl = closing.get(raw_code, {})
        last_sup = VENDOR_ALIAS.get((cl.get("last_supplier") or "").strip().lower())
        vendor = last_sup or BRAND_VENDOR.get(group or "") or BRAND_NAME.get(it["brand"])
        if not vendor:
            vendor = "Cash purchases (unnamed shop)"
            flag("07_materials.csv", code, "Default vendor unknown; set to cash purchases", f"brand={it['brand']}")
        # weight
        wkey = ("101", die) if group == "101" else (("201", die.replace("M", "M", 1)) if group in ("201", "210") and die else None)
        weight = ""
        if wkey and wkey in weights:
            weight = weights[wkey][0]
        elif wkey and group in ("201", "210") and die and ("201", die.split("-")[0]) in weights:
            weight = weights[("201", die.split("-")[0])][0]
        price = dec(it["price"]) if dec(it["price"]) > 0 else dec(cl.get("last_in_price") or cl.get("last_price") or 0)
        moved = int(cl.get("movements") or 0) > 0
        brand = it["brand"].strip()
        brand = "" if brand.lower() in ("", "false", "0") or re.match(r"(?i)^(alu|acc)-", brand) or len(brand) > 80 else ("Local" if brand.lower() == "local" else brand)
        notes = "; ".join(x for x in [f"Store: {store}", it.get("notes") or ""] if x)[:500]
        mat_rows.append([code, die or "", brand, desc, cat, system, unit, vcode[vendor], die or "", fin[0] if fin else "",
                         (re.sub(r"(?i)^\s*c?o?l?o?r\s*:\s*", "", it["colour"] or "").strip()[:100] if fin else "") if store == "aluminium" else "", "", length, "", weight, "", "0", "0",
                         money(price), "per_unit" if price > 0 else "", "", "1" if (moved or price > 0) else "0", notes])
        # opening stock count sheet (expected qty from the 2025 ledger; physical count decides)
        if cl:
            q = dec(cl["closing"])
            if q > 0:
                q3 = q.quantize(Decimal("0.001"))
                if q3 != q:
                    flag("09_opening_count", code, "Quantity rounded to 3 decimals", f"{q} -> {q3}")
                if q3 <= 0:
                    continue
                q = q3
                open_rows[store].append(["<opening record no.>", code, f"{q.normalize():f}", money(price), "Expected from 2025 store ledger; replace with physical count"])
            elif q < 0:
                open_ex.append([store, code, desc, f"{q.normalize():f}", cl["Opening Balance"], cl["Purchased"], cl["To Factory"], cl["To Site"], cl["Return To Vendor"]])

# supplier offers from purchases
last = {}
for store in ("aluminium", "accessories"):
    for mv in read(f"store_{store}_movements.csv"):
        if mv["movement"] != "Purchased" or not mv["supplier"]:
            continue
        canon = VENDOR_ALIAS.get(mv["supplier"].strip().lower())
        if not canon:
            continue
        if dec(mv["price"]) > 0:
            last[(mcode(mv["code"], store), canon)] = (mv["price"], mv["date"])
default_vendor = {r[0]: r[7] for r in mat_rows}
offers = {}
for (code, canon), (price, date) in sorted(last.items()):
    offers[(code, vcode[canon])] = [code, vcode[canon], "", money(price), "per_unit", date, ""]
for key, r in alumil_list.items():
    for code in default_vendor:
        if code.lower().startswith("acc-201-") and re.sub(r"\W", "", code[8:].upper()) == key:
            prev = offers.get((code, vcode["Alumil Misr"]))
            if not prev or prev[5] <= "2026-07-07":
                offers[(code, vcode["Alumil Misr"])] = [code, vcode["Alumil Misr"], r["alumil_code"], money(r["net_price_egp"]), "per_unit", "2026-07-07", ""]
# The materials import already links the default vendor; its price is the material's reference price.
sup_rows = [o for (code, v), o in sorted(offers.items()) if default_vendor.get(code) != v]

HDR = ["Code / Art No. *", "Die no.", "Brand", "Description *", "Category *", "System", "Stock unit *", "Default vendor *",
       "Default vendor item code", "Finish", "Colour", "Width (mm)", "Bar / sheet length (m)", "Thickness (mm)",
       "Weight per metre (kg/m)", "Glass type", "Minimum stock", "Reorder quantity", "Reference last price",
       "Reference price basis", "VAT rate (%)", "Active", "Notes"]
write("07_materials.csv", HDR, mat_rows)
write("08_material_suppliers.csv", ["Material code *", "Vendor *", "Vendor item code", "Supplier last price",
                                    "Supplier price basis", "Price date", "Lead time (days)"], sup_rows)
OH = ["Opening count record number *", "Material code *", "Counted quantity (stock unit) *", "Cost per stock unit (optional)", "Line notes"]
write("09_opening_count_aluminium_store.csv", OH, open_rows["aluminium"])
write("09_opening_count_accessories_store.csv", OH, open_rows["accessories"])
write("09_opening_exceptions_negative_balances.csv", ["store", "code", "description", "computed_closing", "opening_2025", "purchased",
                                                      "to_factory", "to_site", "return_to_vendor"], open_ex)

# vendors (after materials so we know who is used)
used = collections.Counter(r[7] for r in mat_rows)
vrows = []
for canon, (cat, aliases) in VENDORS.items():
    vrows.append([vcode[canon], canon, cat, "", "", "", "", "", "", "", "", "0", "", "", f"Drive names: {', '.join(aliases)}", "0"])
    flag("06_vendors.csv", canon, "Commercial register / tax card / payment terms not in Drive", "optional until supplier approval")
write("06_vendors.csv", ["Vendor code", "Vendor name *", "Category *", "Commercial register no. *", "Tax card no. *",
                         "VAT registration no.", "Address", "City", "Phone", "Email", "Website", "Payment terms (days)",
                         "Credit limit", "Rating (1–5)", "Notes", "Approved supplier?"], vrows)
write("_flags.csv", ["file", "record", "issue", "detail"], [[f["file"], f["record"], f["issue"], f["detail"]] for f in flags])

summary = {
    "materials": len(mat_rows), "materials_with_weight": sum(1 for r in mat_rows if r[14]),
    "materials_with_system": sum(1 for r in mat_rows if r[5]), "materials_with_finish": sum(1 for r in mat_rows if r[9]),
    "materials_with_brand": sum(1 for r in mat_rows if r[2]),
    "supplier_offers": len(sup_rows), "vendors": len(vrows), "finishes": len(finishes), "systems": len(SYSTEMS),
    "opening_lines": {k: len(v) for k, v in open_rows.items()}, "opening_negative": len(open_ex),
    "cost_centres": len(cc_rows), "cost_centres_unclassified": sum(1 for k in cc_rows if k.startswith("? ")),
    "flags": collections.Counter(f["issue"] for f in flags),
}
json.dump(summary, open(os.path.join(OUT, "_summary.json"), "w"), indent=1, ensure_ascii=False, default=str)
print(json.dumps(summary, ensure_ascii=False, default=str), file=sys.stderr)
