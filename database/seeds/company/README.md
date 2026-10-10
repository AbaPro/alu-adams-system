# Company data from the Supply Chain Drive

The company's Google Drive folder (`google-drive/Supply Chain/`, received 2026-10-08) shows how the company works.
Its 2025 data is **test data only**: the company starts production from zero (doc 09 #26). This folder turns the
data into files our importers accept, so testers work with real codes, suppliers and volumes.
Plan decisions taken from the Drive are in [docs/11-COMPANY-DATA.md](../../../docs/11-COMPANY-DATA.md).

```
tools/      reproducible extraction (Python 3 + openpyxl + PyMuPDF + poppler; tesseract for --ocr)
extracted/  faithful, normalised copies of the Drive data (no business decisions applied)
import/     importer-ready CSVs built from extracted/ + the mappings in tools/build_imports.py
```

## Rebuild

```bash
database/seeds/company/tools/run_all.sh                 # ~70 s; reuses the committed OCR results
database/seeds/company/tools/run_all.sh "<drive>/Supply Chain" --ocr   # also re-OCR scanned catalogues (~10 min)
```

Python always runs with `-I`, so files inside the Drive folder can't shadow modules.

## Load it for testing

`bin/seed-company.php` sends every file in `import/` through the real importers in dependency order, creates test
clients/projects from the 2025 cost centres (codes `T25-nn`) and posts both stores' opening stock through the normal
second-person approval. It is idempotent and refuses production. Load it into a **separate test database**:
the user-guide screenshots must keep using the fictional demo data.

```bash
docker compose exec -T db sh -c 'mariadb -uroot -proot -e "CREATE DATABASE aluadams_company CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON aluadams_company.* TO \"aluadams\"@\"%\";" && mariadb-dump -uroot -proot --single-transaction aluadams | mariadb -uroot -proot aluadams_company'
docker compose exec -T --user www-data -e DB_NAME=aluadams_company app php bin/seed-company.php   # ~3 min; --no-post, --no-files
docker compose --profile company up -d app-company                                              # browse it at http://localhost:8092
```

Result on 2026-10-09 (`aluadams_company`, cloned from the local database so demo users exist): every file imports with
no row errors — 73 vendors, 35 systems, 6,069 company materials (store, Alumil price list, glass, catalogue profiles),
378 offers, 18 products with 437 BOM lines, 42 projects, 6 zones, 127 output items, two MTOs (10 + 29 lines),
1,486 files and posted opening stock for both stores. A second run imports nothing and reports every row as present.

## Files

| File | Rows | Source → notes |
|------|------|----------------|
| `extracted/store_aluminium_*` | 1,131 items · 4,574 movements | Aluminium store workbook (CODE + MODLE). `_closing` recomputes 31-Dec-2025 stock from the ledger |
| `extracted/store_accessories_*` | 1,613 items · 9,909 movements | Accessories & tools store workbook |
| `extracted/profiles_elsherif_ocr.csv` | 633 | El Sherif/MAC catalogue scans, OCR. `confidence` high = code also in the page's profile table. `old_no` = legacy die name |
| `extracted/profiles_alumil_vayro.csv` | 348 | Alumil + VAYRO catalogue text (code, name, kg/m) |
| `extracted/profiles_alumil_ocr.csv` | 47 | Outlined Alumil catalogues M9400/M940/M15000, OCR |
| `extracted/alumil_accessories_pricelist.csv` | 2,348 | Alumil Misr accessory price list V11, 07-Jul-2026 (list, discount group, net) |
| `extracted/glass_prices.csv` | 39 | Glass types, supplier, EGP/m² |
| `extracted/template_*.csv` | | Work-order packs + MTO: covers, output lists, indents, cutting-list profiles/accessories/glazing, glass orders |
| `import/01…05` | | New units, material categories, finishes, systems, warehouses (lookups import) |
| `import/06_vendors.csv` | 73 | Canonical vendors, codes `V-001…`. Drive spellings are kept in Notes |
| `import/07_materials.csv` | 2,756 | Every store item. Store code = material code (SKU = die × colour × bar length) |
| `import/08_material_suppliers.csv` | 378 | Non-default suppliers' last 2025 purchase price, plus Alumil list net prices |
| `import/09_opening_count_*` | 799 + 1,054 | Test opening stock: 31-Dec-2025 ledger closing (positive balances) |
| `import/09_opening_exceptions_negative_balances.csv` | 399 | Items whose ledger goes negative (left out of the test stock) |
| `import/04b_systems_extra.csv` | 1 | "Fabrication without profile system" for sheet-metal/steel products |
| `import/07b_materials_alumil_pricelist.csv` | 2,315 | Alumil accessory price list items not already in the store (net price, discount group in notes; inactive items inactive) |
| `import/07c_materials_glass.csv` | 39 | Glass price-list types as m² materials (`GLASS-001…`, generated codes), supplier and price |
| `import/07d_materials_catalogue_profiles.csv` | 959 | Catalogue profiles not stocked in 2025 (`Alu-101-<die>`, `Alu-201-<die>`, VAYRO codes) with system and kg/m |
| `import/10_products.csv` | 18 | 11 SODIC June window types (W01–W12), 2 MOBCO top-hung types, flashing sheet, GI sheet, steel bracket, CW-52 spacer, VYE louvre parts |
| `import/11_product_bom.csv` | 437 | BOM per product from the cutting lists: profile bars per metre of width/height/perimeter, accessories per piece, gaskets per metre of perimeter |
| `import/12_projects.csv` | 42 | 29 projects from 2025 cost centres (`T25-nn`) + 13 projects from the 2019–2021 MTO lookup with their company codes and managers |
| `import/13_project_zones.csv`, `14_project_items.csv` | 6 / 127 | Zones (June villa model V002-B-MD, MOBCO B07/B09, Karmell B28-CW29, VYE4-B1) and their output items with sizes and quantities |
| `import/15_mto_lines_defense_house.csv` | 39 | MTO 37/2019/121 (allocation, 10 lines) and its material balance (29 lines) as two draft MTOs |
| `import/16_files.csv` | 1,486 | Attachments: 23 shop drawings on products, 1,415 catalogue pages on materials, 39 catalogue PDFs on suppliers, 9 workbooks on projects |
| `files/` | ~160 MB | `drawings/` (EMF elevations → PNG), `catalogue/` (one page image per profile page), `catalogue_pdf/` (catalogues over 20 MB split; git-ignored) |
| `import/cost_centres_2025.csv` | 71 | Every 2025 "TO" name mapped to a canonical project / private client / department / sample / vendor return |
| `import/_flags.csv`, `_flags_catalogue.csv` | | Every inferred value (assumed units, default vendors, generated codes, unmatched cutting-list items…) |

## Mapping rules (in `tools/build_imports.py`)

- **Default vendor** = the supplier of the item's last 2025 purchase. If there is none, it follows the brand group:
  `Alu-101`/`Acc-101` → Sherif Ali Hassan (El Sherif), `201`/`210` → Alumil. Otherwise it falls back to "Cash
  purchases" and is flagged.
- **System** comes from the El Sherif die prefix (`1045` Sonata 45, `1061` Rock 60, `2100` Jumbo 100, `2084` Tempo 84,
  `3052`/`3062` Panorama 52/62, `2060` Tango 60, `5025/5027/5028/5900` Kito 20, `900x` Common). If there is no die
  prefix, the description prefix decides (`SH-45`, `RC-60`, `J-10`, `CW-52`, `M-9400`, `M-14600`, `CW-M6`…).
- **Weight per metre** comes from the catalogues by die (El Sherif OCR, Alumil text/OCR).
- **Finish** comes from the store colour: `7024SD` → `RAL7024-SD`, `MF` → mill finish, `Anodized`. The meaning of the SD/SDF/A suffixes is unconfirmed.
- **Category**: store category, with accessories split into Gasket / Screw-fixing by description keywords.
- **Unit**: store unit. If there is none (accessories have none), the Alumil list or cutting-list unit is used, otherwise `PCS` (`L/M` for gaskets), flagged.
- **Cost**: item list price, else last purchase price, as the reference price per stock unit.
- Codes longer than 80 characters (full glass/ACP descriptions) get `ALU-L001…` codes; the original text becomes the description.
