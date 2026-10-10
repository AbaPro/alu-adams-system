"""Supplier price lists to CSV. Usage: python3 -I extract_prices.py SUPPLY_CHAIN_DIR EXTRACTED_DIR"""
import csv
import os
import sys

import openpyxl

root, out = sys.argv[1], sys.argv[2]


def rows_after_header(path, first_header):
    ws = openpyxl.load_workbook(path, read_only=True, data_only=True).worksheets[0]
    rows = list(ws.iter_rows(values_only=True))
    hi = next(i for i, r in enumerate(rows) if r and first_header in [str(x).strip() if x else "" for x in r])
    head = [str(x).strip() if x else "" for x in rows[hi]]
    return [dict(zip(head, r)) for r in rows[hi + 1:] if r and any(r)]


glass = rows_after_header(os.path.join(root, "PRICE FOR GLASS.xlsx"), "DESCRIPTION")
with open(os.path.join(out, "glass_prices.csv"), "w", newline="") as f:
    w = csv.writer(f)
    w.writerow(["sn", "description", "supplier", "unit_price_egp_per_m2"])
    for g in glass:
        if g.get("DESCRIPTION"):
            w.writerow([g.get("S.N"), str(g["DESCRIPTION"]).strip(), (g.get("SUPPLIER") or "").strip(), g.get("UNIT PRICE")])

alumil = rows_after_header(os.path.join(root, "Cataloge for system supplier-ALUMIL",
                                        "20-Alumil MISR_ACC_Pricelist_07072026_V11_For Sales - Copy.xlsx"), "Item Code")
with open(os.path.join(out, "alumil_accessories_pricelist.csv"), "w", newline="") as f:
    w = csv.writer(f)
    w.writerow(["item_code", "alumil_code", "description", "unit", "commercial_category", "commercial_group",
                "list_price_egp", "discount_group", "net_price_egp", "price_list_date"])
    for a in alumil:
        if a.get("Item Code"):
            net = a.get("Final Price")
            w.writerow([a["Item Code"], a.get("Alumil Code"), a.get("Item Description"), (a.get("1st Unit of Measurement") or "").strip(),
                        a.get("Commercial Category"), a.get("Commercial Group"), a.get("Nominal price per EGP"),
                        a.get("Discount categories"), round(float(net), 4) if net not in (None, "") else "", "2026-07-07"])
print(f"glass {len(glass)}, alumil {len(alumil)}", file=sys.stderr)
