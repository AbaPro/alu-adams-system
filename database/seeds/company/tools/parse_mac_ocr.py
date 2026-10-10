"""Parse tesseract TSVs of El Sherif (MAC) catalogues. python3 -I mac_ocr.py TSV_DIR OUT.csv"""
import sys, os, re, csv, collections

tsv_dir, out = sys.argv[1], sys.argv[2]
ONE = {"1": "1", "!": "1", "I": "1", "l": "1", "|": "1", "i": "1"}


def fix(t):
    return t.replace("O", "0").replace("o", "0").replace("S", "5").replace("l", "1").replace("I", "1")


def words(path):
    ws = []
    for i, line in enumerate(open(path, encoding="utf-8", errors="ignore")):
        p = line.rstrip("\n").split("\t")
        if i == 0 or len(p) < 12 or not p[11].strip():
            continue
        x, y, w, h = map(int, p[6:10])
        ws.append({"x": x, "y": y, "w": w, "h": h, "t": p[11].strip(), "conf": float(p[10]), "line": (p[2], p[3], p[4])})
    return ws


rows = []
for fn in sorted(os.listdir(tsv_dir)):
    m = re.match(r"(.+)-(\d+)-\d+\.jpg\.tsv$", fn)
    if not m:
        continue
    system, page = m.group(1).replace("_", " ").strip(), int(m.group(2))
    ws = words(os.path.join(tsv_dir, fn))
    ws.sort(key=lambda w: (w["y"], w["x"]))
    # code groups: d ddd dddd on one line
    groups = []
    for i, a in enumerate(ws):
        if a["t"] not in ONE and not re.fullmatch(r"[1-9]", a["t"]):
            continue
        near = [b for b in ws if b is not a and abs(b["y"] - a["y"]) < 25 and 0 < b["x"] - (a["x"] + a["w"]) < 60]
        if not near:
            continue
        b = min(near, key=lambda b: b["x"])
        if not re.fullmatch(r"\d{3}", fix(b["t"])):
            continue
        near2 = [c for c in ws if abs(c["y"] - b["y"]) < 25 and 0 < c["x"] - (b["x"] + b["w"]) < 60]
        if not near2:
            continue
        c = min(near2, key=lambda c: c["x"])
        cd = re.sub(r"[^0-9]", "", fix(c["t"]))
        if not re.fullmatch(r"\d{4,5}", cd):
            continue
        first = ONE.get(a["t"], a["t"])
        code = first + fix(b["t"]) + cd[:4]
        groups.append({"code": code, "x": a["x"], "y": a["y"], "x2": c["x"] + c["w"], "y2": max(a["y"] + a["h"], c["y"] + c["h"]), "exact": len(cd) == 4})
    counts = collections.Counter(g["code"] for g in groups)
    # weights
    for i, wd in enumerate(ws):
        t = wd["t"]
        if not re.fullmatch(r"[0Oo1-9]?[.,]?\d{2,3}", t):
            continue
        nxt = [k for k in ws if abs(k["y"] - wd["y"]) < 25 and 0 < k["x"] - (wd["x"] + wd["w"]) < 40]
        if not nxt or not min(nxt, key=lambda k: k["x"])["t"].lower().startswith(("kg", "ke", "k9", "kq")):
            continue
        v = fix(t).replace(",", ".")
        if "." not in v:
            v = v[0] + "." + v[1:] if len(v) == 4 else ("0." + v if len(v) == 3 else v)
        try:
            kg = float(v)
        except ValueError:
            continue
        if not 0.01 <= kg <= 30:
            continue
        cx = wd["x"] + wd["w"] / 2
        cands = [g for g in groups if 0 <= wd["y"] - g["y2"] < 140 and abs((g["x"] + g["x2"]) / 2 - cx) < 260]
        if not cands:
            continue
        g = min(cands, key=lambda g: (wd["y"] - g["y2"]) + abs((g["x"] + g["x2"]) / 2 - cx) * 0.3)
        rows.append({"system": system, "page": page, "code": g["code"], "weight_kg_m": f"{kg:.3f}",
                     "confidence": "high" if g["exact"] and counts[g["code"]] >= 2 else ("medium" if g["exact"] else "low"),
                     "raw_weight": t})
    # old numbers: line containing 'Old'
    old_line = [w for w in ws if w["t"].lower().startswith("old")]
    if old_line:
        oy = old_line[0]["y"]
        tbl = [g for g in groups if 0 < oy - g["y"] < 90]
        toks = [w for w in ws if abs(w["y"] - oy) < 25 and w["x"] > old_line[0]["x"] + 40]
        for g in tbl:
            cx = (g["x"] + g["x2"]) / 2
            seg = [w["t"] for w in toks if abs(w["x"] + w["w"] / 2 - cx) < 110]
            if seg:
                rows.append({"system": system, "page": page, "code": g["code"], "old_no": " ".join(seg), "confidence": "old-no"})
# merge
best = {}
old = {}
for r in rows:
    if r.get("old_no"):
        old.setdefault((r["system"], r["code"]), r["old_no"])
        continue
    k = (r["system"], r["code"])
    rank = {"high": 0, "medium": 1, "low": 2}[r["confidence"]]
    if k not in best or rank < best[k][0]:
        best[k] = (rank, r)
with open(out, "w", newline="") as f:
    wr = csv.writer(f)
    wr.writerow(["system", "page", "code", "store_code_hint", "weight_kg_m", "old_no", "confidence"])
    for (sysn, code), (_, r) in sorted(best.items()):
        wr.writerow([sysn, r["page"], code, f"Alu-101-{code}", r["weight_kg_m"], old.get((sysn, code), ""), r["confidence"]])
print(len(best), collections.Counter(r[1]["confidence"] for r in best.values()), "old numbers:", len(old))
