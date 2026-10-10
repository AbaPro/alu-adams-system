"""Extract one warehouse workbook (CODE item list + MODLE movement ledger) to CSV.

Usage: python3 -I extract_store.py STORE.xlsm OUT_PREFIX
Writes OUT_PREFIX_items.csv, _movements.csv, _closing.csv and _stats.json.
Closing stock is recomputed from the ledger (the workbook pivots can be stale or filtered).
"""
import collections
import csv
import datetime
import json
import re
import sys
from decimal import Decimal, InvalidOperation

import openpyxl

path, out = sys.argv[1], sys.argv[2]
wb = openpyxl.load_workbook(path, read_only=True, data_only=True)
MOVES = ["Opening Balance", "Purchased", "Switch", "Return", "To Factory", "To Site", "Return To Vendor"]
SIGN = {"Opening Balance": 1, "Purchased": 1, "Switch": 1, "Return": 1, "To Factory": -1, "To Site": -1, "Return To Vendor": -1}
VOID = "لاغي"


def s(v):
    if v is None:
        return ""
    if isinstance(v, datetime.datetime):
        return v.date().isoformat()
    if isinstance(v, float) and v.is_integer():
        v = int(v)
    return re.sub(r"\s+", " ", str(v)).strip()


def d(v):
    if v in (None, "", "-"):
        return Decimal(0)
    try:
        return Decimal(str(v))
    except InvalidOperation:
        return Decimal(0)


def table(ws, must):
    rows = ws.iter_rows(values_only=True)
    for row in rows:
        names = [s(x) for x in row]
        if all(m in names for m in must):
            idx = {}
            for i, n in enumerate(names):
                if n and n not in idx:
                    idx[n] = i
            return idx, rows
    raise SystemExit(f"header {must} not found in {ws.title}")


def strip_label(v, label):
    return re.sub(rf"(?i)^\s*{label}\s*:?\s*", "", v).strip()


stats = {"source": path}
idx, rows = table(wb["CODE"], ["CODE", "Description"])
items, seen = [], set()
for r in rows:
    get = lambda k: s(r[idx[k]]) if k in idx and idx[k] < len(r) else ""
    code = get("CODE")
    if not code or code in seen or code == VOID:
        continue
    seen.add(code)
    items.append({"code": code, "description": get("Description"), "category": get("Category"),
                  "length": strip_label(get("Length"), "length"), "colour": strip_label(get("Color"), "c?olor"),
                  "brand": get("Brand"), "unit": get("UNIT"), "price": get("Price"),
                  "weight": get("wieghte") or get("weight"), "notes": get("ملاحظات") or get("NOTS")})
stats["items"] = len(items)

idx, rows = table(wb["MODLE"], ["S.r", "Purchased", "To Factory"])
bal = collections.OrderedDict()
movements, voids = [], 0
for r in rows:
    get = lambda k: r[idx[k]] if k in idx and idx[k] < len(r) else None
    code = s(get("Technical code"))
    if not code or code == VOID:
        voids += any(s(x) == VOID for x in r)
        continue
    qty = {m: d(get(m)) for m in MOVES}
    kind = next((m for m in MOVES if qty[m] != 0), "")
    signed = sum((SIGN[m] * qty[m] for m in MOVES), Decimal(0))
    price = d(get("Price"))
    movements.append({"row": s(get("S.r")), "date": s(get("Date")), "doc_type": s(get("Document Type")),
                      "doc_no": s(get("Document NO")) or s(get("Document NO.")), "category": s(get("Category")),
                      "code": code, "description": s(get("Description")), "unit": s(get("UNIT")),
                      "movement": kind, "qty": str(sum(qty.values(), Decimal(0))), "signed_qty": str(signed),
                      "price": str(price), "value": s(get("Value")), "supplier": s(get("Supplier")),
                      "to": s(get("TO")), "notes": s(get("NOTS"))})
    b = bal.setdefault(code, {"code": code, "description": s(get("Description")), "category": s(get("Category")),
                             "unit": s(get("UNIT")), **{m: Decimal(0) for m in MOVES},
                             "last_price": Decimal(0), "last_in_price": Decimal(0), "last_supplier": "", "movements": 0})
    for m in MOVES:
        b[m] += qty[m]
    if price > 0:
        b["last_price"] = price
        if qty["Purchased"] > 0 or qty["Opening Balance"] > 0:
            b["last_in_price"] = price
    if qty["Purchased"] > 0 and s(get("Supplier")):
        b["last_supplier"] = s(get("Supplier"))
    b["movements"] += 1

for b in bal.values():
    b["closing"] = sum((SIGN[m] * b[m] for m in MOVES), Decimal(0))

dates = sorted(m["date"] for m in movements if re.match(r"\d{4}-", m["date"]))
stats.update({
    "movements": len(movements), "void_rows": voids, "date_range": [dates[0], dates[-1]] if dates else None,
    "suspicious_dates": sorted({x for x in dates if not x.startswith(("2025", "2026"))}),
    "doc_types": collections.Counter(m["doc_type"] for m in movements).most_common(),
    "documents": {t: len({m["doc_no"] for m in movements if m["doc_type"] == t}) for t in ("IN", "OUT")},
    "movement_totals": {m: str(sum((b[m] for b in bal.values()), Decimal(0))) for m in MOVES},
    "ledger_items": len(bal),
    "closing_positive": sum(1 for b in bal.values() if b["closing"] > 0),
    "closing_zero": sum(1 for b in bal.values() if b["closing"] == 0),
    "closing_negative": sum(1 for b in bal.values() if b["closing"] < 0),
    "closing_value_positive": str(sum((b["closing"] * b["last_price"] for b in bal.values() if b["closing"] > 0), Decimal(0)).quantize(Decimal("0.01"))),
    "ledger_codes_missing_from_item_list": sorted(set(bal) - seen),
    "to": collections.Counter(m["to"] for m in movements if m["to"]).most_common(),
    "suppliers": collections.Counter(m["supplier"] for m in movements if m["supplier"]).most_common(),
    "notes": collections.Counter(m["notes"] for m in movements if m["notes"]).most_common(60),
})


def write(name, rows):
    with open(f"{out}_{name}.csv", "w", newline="") as f:
        w = csv.DictWriter(f, fieldnames=list(rows[0].keys()))
        w.writeheader()
        w.writerows(rows)


write("items", items)
write("movements", movements)
write("closing", [{**{k: (str(v) if isinstance(v, Decimal) else v) for k, v in b.items()}} for b in bal.values()])
with open(f"{out}_stats.json", "w") as f:
    json.dump(stats, f, ensure_ascii=False, indent=1)
print(f"{path}: {len(items)} items, {len(movements)} movements, {len(bal)} ledger items", file=sys.stderr)
