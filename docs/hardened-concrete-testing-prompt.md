<!--
Author: ragul-onemodo
Created: 2026-12-01 07:20:26 Asia/Calcutta (UTC+05:30)
-->

# Full Prompt – RMC Concrete Testing & Hardened Concrete Testing Process

> Copy everything below the line into an AI assistant (or hand it to a developer) to build,
> rebuild or extend the concrete testing module of a Ready-Mixed Concrete (RMC) ERP.
> It describes the complete process implemented in this project (Laravel 11 + Inertia/Vue 3 +
> MySQL). Every numeric limit is a **configurable default** — confirm it against the standard
> editions and project specifications your plants follow before relying on it.

---

## ROLE AND GOAL

You are a senior full-stack engineer building the **quality control (QC) module of an RMC plant
ERP**. Implement the complete concrete testing process — fresh concrete at sampling, cube casting
and custody, curing, hardened concrete testing (compressive and other tests), IS 456 statistical
conformity, non-conformance (NCR/CAPA), reports and alerts — following Indian Standards.

**Ground rules**

1. **Additive only.** Never remove or rename existing tables, columns, routes, permissions or
   behaviour. New tables, nullable columns, new services/pages only. Existing flows keep working.
2. **Multi-plant.** Every record belongs to a plant; a record of another plant returns HTTP 404.
3. **Configurable limits.** All standard limits live in one config file (`config/qc_hardened.php`)
   and are copied into a `criteria_snapshot` on every evaluation, so later config changes never
   rewrite past results.
4. **Audit and traceability.** Every specimen has a unique code and an append-only custody trail;
   every result records who, when and on which calibrated machine.
5. **Idempotent automation.** Re-saving results, re-running jobs or migrations never duplicates
   records (NCRs, alerts, codes, groups).
6. **Accessibility.** Status is never shown by colour alone — always icon + text label.
7. **Tests.** Feature tests for every rule, permission and plant isolation case.

## STANDARDS IN SCOPE

| Code | Use in the module |
| --- | --- |
| IS 4926 | Ready-mixed concrete – production, delivery, QC (check its sampling/acceptance clauses) |
| IS 456 | Sampling frequency (cl 15.2.2), acceptance Table 11, core acceptance (cl 17.4.3), flexural 0.7·√fck (cl 6.2.2), assumed SD (Table 8) |
| IS 1199 | Fresh concrete: sampling, slump, temperature, wet density, air content |
| IS 516 | Hardened concrete: cube/cylinder compressive (Part 1), core (Part 4), NDT (Part 5), flexural |
| IS 5816 | Splitting tensile strength |
| IS 13311 (Parts 1, 2) | Ultrasonic pulse velocity, rebound hammer |
| IS 10262 | Mix proportioning, target mean strength, assumed SD |
| IS 383 / IS 2386 | Aggregates specification / testing |
| IS 9103 | Admixtures |
| IS 12269 | OPC 53 cement |
| EN 12390-8, ASTM C1202 | Water penetration depth, rapid chloride penetration (RCPT) |

Store them in a shared standards master (`mm_qc_standards`, `plant_id` NULL).

## THE PROCESS – STEP BY STEP

```
Dispatch / batch delivered
 → 1 Sample registered (fresh concrete readings + IS 456 sampling check)
 → 2 Cubes cast (unique code + QR label, "cast" event)
 → 3 Demoulded (16–24 h; alert after 48 h)
 → 4 Curing tank (daily water temperature log, 25–29 °C)
 → 5 Site cubes: sent to lab → received (condition recorded)
 → 6 Testing due board (7 / 28 / 56 days, permitted age window)
 → 7 CTM test (calibrated machine, measured size, load, fracture pattern)
 → 8 Set result (valid cubes only, ±15 % rule)
 → 9 IS 456 Table 11 conformity (groups of 4, rolling SD)
 → 10 NCR on failure → in-situ investigation (core / rebound / UPV) → decision
 → 11 Approval, certificate, reports, dashboard, daily alerts
```

### 1. Sampling and fresh concrete (IS 1199)

- A sample is created from a dispatch or batch (or manually). Pre-fill grade, mix design,
  customer, site, truck from the dispatch; **quantity represented** defaults to the load
  quantity (`delivered_qty`, else batch size).
- Fields: sample date, sampled by / cast by, sampling point, **cast at** (`plant` | `site` |
  `in_situ`), structure element, slump, **specified slump**, concrete temperature, ambient
  temperature, **wet density (kg/m³)**, **air content (%)**, **air-entrained** flag, mould size,
  test type(s) and test ages (e.g. 7, 15, 28).
- **Fresh concrete checks** (live on the form and in a report); a reading not entered is
  `not_checked`, never `pass`:
  | Reading | Default limit |
  | --- | --- |
  | Slump | specified ± 25 mm (only when a specified slump is entered) |
  | Concrete temperature | ≤ 35 °C |
  | Wet density | 2300–2550 kg/m³ |
  | Air content | ≤ 3 %; air-entrained 4–7 % |
  Overall: `fail` if any fails, `pass` if all pass, `partial` if some unchecked, else `not_checked`.
- **IS 456 cl 15.2.2 sampling frequency.** A *pour* = completed dispatches of the same plant,
  customer, unloading site, grade and calendar day (exclude Draft / Loading / Cancelled).
  Required samples: 1–5 m³ → 1; 6–15 → 2; 16–30 → 3; 31–50 → 4; above 50 → 4 + 1 per
  additional 50 m³ or part. Show *pour m³, loads, required, taken, shortfall* when a dispatch is
  picked (amber when short).
- Each dispatch / batch can be sampled once.

### 2. Cube casting and identity

- When a sample (or an additional test age) is saved, **immediately create the test, its set(s)
  and specimens** for cube tests (3 cubes per set by default; product/grade configuration can
  define sets and age milestones).
- Each specimen gets a unique code `CB-{yymmdd cast}-{test id}-{nominal age}D-{n}`
  (e.g. `CB-261130-1542-28D-3`). Always use the **nominal** age (a set's `age_days` is later
  overwritten by the actual tested age). Never regenerate an existing code.
- Record a `cast` custody event (time = casting date, location = sampling point).
- Print **QR labels** (A4 PDF, 3 per row): QR of the code, code, age, cast date, test due date,
  grade, sample number. Older samples get codes when their labels are first printed.

### 3–5. Demoulding, curing and custody

- Specimen lifecycle (`lifecycle_status`) and allowed transitions — each move writes a
  `mm_qc_specimen_events` row (event, time, location, condition, by, remarks):
  | Event | From | To |
  | --- | --- | --- |
  | demoulded | cast | demoulded (sets `demoulded_at`) |
  | to_curing | demoulded, curing, received | curing (requires an **active curing tank of the plant**) |
  | dispatched | cast, demoulded, curing | in_transit |
  | received | in_transit | received (condition: good / minor_defect / damaged) |
  | damaged | any not tested | damaged (**reason required**, excluded from results) |
  | discarded | any not tested, damaged | discarded (**reason required**, excluded) |
  | tested | set by result entry | tested (once; never manually) |
- Bulk moves are **all-or-nothing**: if any selected specimen is in a wrong state or another
  plant, nothing changes and the error names the blocking codes. Time cannot be in the future or
  before casting. **A tested cube can never be damaged/discarded** (no dropping of low results —
  challenge results through an NCR instead).
- **Curing Board** page: tank cards (last reading, in/out of range, cubes inside / capacity),
  status filters, *demould overdue* flag (> 48 h), scan-or-type cube code to select, bulk action
  bar.
- **Curing Logs** page: record tank water temperature; range per tank (default 25–29 °C);
  out-of-range reading → dashboard alert; per-tank line chart with the allowed band shaded and
  out-of-range points marked, plus a table.

### 6. Lab equipment and calibration

- Equipment master per plant: CTM, flexural machine, rebound hammer, UPV tester, curing tank,
  balance, permeability and RCPT apparatus (code unique per plant, make/model, serial, capacity +
  unit, location, curing-tank temperature range, active flag).
- Calibrations: calibrated on, valid until, agency, certificate no., result (pass / conditional /
  fail), certificate file (private storage, served only to authorised users).
- Status: `valid`, `expiring` (≤ 15 days), `expired`, `none`. Daily reminder raises one dashboard
  alert per instrument per day.
- **Testing guard:** if a testing machine is chosen, it must be active, of type CTM, of the
  plant, and hold a passing calibration covering the testing date — otherwise the save is
  refused. Store machine and calibration reference on the set.

### 7. Testing due board and result entry

- **Due board:** pending sets due today, overdue (days overdue) and next 7 days; permitted window
  per age (1 d ±0.5 h, 3 d ±2 h, 7 d ±2 h, 28 d ±12 h, 56 d ±24 h, 90 d ±48 h); cube readiness
  (ready / not at lab / excluded); tests created before cube registration still listed from their
  scheduled date; "Enter results" link.
- **Cube result entry (compressive, IS 516):**
  - Per cube: weight (kg), failure load (kN), fracture pattern, optional **measured L × W × H**.
  - Strength = load × 1000 / area (mm²); area = measured L × W when both given, else nominal
    (150 × 150 = 22 500 mm²). Density = weight / volume. Round inputs to 2 decimals.
  - **Damaged / discarded cubes:** shown greyed with their reason, may be left empty, excluded
    from average and ±15 % check. A valid cube with no reading is rejected.
  - Set result = average of valid cubes. **±15 % rule:** any valid cube deviating more than 15 %
    from the average → set `retest`. Fewer than 2 valid cubes (when some are excluded) → set
    `incomplete`, test `retest`.
  - Pass / fail against the set minimum (e.g. 7 d ≈ 0.65 fck, 28 d ≥ configured minimum).
  - Mark each crushed cube `tested` (one event, with the machine name). Never delete coded cubes.
  - Snapshot: specimens count, excluded count, CTM calibration, average, outlier flag, standard.

### 8. Other hardened tests (generic formula engine + calculators)

Create as installable test-type presets (button "Add hardened test types" + artisan command).
Formulas run in the generic engine; grade-dependent rules and grades run in small calculators.

| Test | Inputs | Result | Acceptance / grading |
| --- | --- | --- | --- |
| Flexural (IS 516, beam 150×150×700, span 600) | b, d, l, a (fracture distance), P | fb = P·min(l, 3a)/(b·d²) | Discard beams with a < 170 mm (150 beam) / 110 mm (100 beam); mean of valid ≥ 0.7·√fck |
| Split tensile (IS 5816, Ø150×300) | l, d, P | fct = 2P/(π·l·d) | Recorded |
| Core (IS 516 Pt 4) | D, L, P per core | L/D factor = min(1, 0.11·L/D + 0.78); f_cube = P/(π d²/4) × factor × 1.25 | Average ≥ 0.85·fck **and** each ≥ 0.75·fck (IS 456 cl 17.4.3) |
| Rebound hammer (IS 13311-2), 10 readings | R per reading, optional correlation slope/intercept | average R; estimated strength = slope × R + intercept | Band: >40 very good, 30–40 good, 20–30 fair, <20 poor, 0 delaminated (informative) |
| UPV (IS 13311-1) | path length (mm), transit time (µs) | V = L/t (km/s) | ≥4.4 excellent, ≥3.75 good, ≥3.0 doubtful, else poor; fails below 3.75 |
| Water permeability (EN 12390-8) | max penetration depth | average depth | ≤ 25 mm (project spec) |
| RCPT (ASTM C1202) | charge passed (C) | average charge | ≤ 2000 C; band ≤100 negligible, ≤1000 very low, ≤2000 low, ≤4000 moderate, else high |

A test-type `test_family` decides routing: only `cube_compressive` uses the cube form.

### 9. IS 456 Table 11 conformity and statistics

- Eligible results: acceptance-age (28 d) sets with status pass/fail, per plant and grade,
  ordered by casting date; cut into consecutive non-overlapping **groups of 4**; last partial
  group `open`.
- Required group mean = max( round_to_0.5(fck + 0.825·SD), fck + margin ); required individual
  = fck − margin. Default margins: M15 → 3 / 3; M20 and above → 4 / 4 (verify against your
  IS 456 edition/amendment). A group conforms when its mean and every result meet the limits.
- SD: grade's assumed SD (≤M15 3.5, M20–M25 4.0, ≥M30 5.0) until 30 results, then the sample SD
  of the latest 30 (daily snapshot per plant/grade/age).
- Rebuild the plant + grade deterministically after every result save (after commit), test
  deletion, and sample edits changing grade or casting date. Set `conformity_status`
  pass / fail / pending / not_applicable on each set. Artisan command to back-fill.
- **Conformity page:** KPI header (grades, results, % conforming, non-conforming), grade cards
  (verdict, results, mean, SD, progress to next group), acceptance-limits panel explaining the
  formula with numbers, progress to established SD (x/30), group-mean bar chart with required
  line, expandable group cards with per-result chips.

### 10. Non-conformance (NCR / CAPA)

- Raised automatically (after commit), **once per source ever**:
  | Source | Trigger | Severity |
  | --- | --- | --- |
  | test_set | set fails | major at 28 d, minor earlier |
  | specimen_variation | set retest / incomplete | minor |
  | conformity_group | Table 11 group fails | critical |
  | overdue | set pending > 2 days past due (look back ≤ 30 days, daily job) | minor |
  | manual | raised by a user | chosen |
- Number `NCR-YYMMDD-0001` per plant and day. Dashboard alert on open and close.
- Detail page: evidence (cube set with each cube, excluded reasons; or the group's 4 results),
  root cause / corrective / preventive action, **in-situ investigation sample** (`sample_origin =
  in_situ`, linked to the NCR, tests chosen with core / rebound / UPV listed first; NCR →
  `investigating`), closure decision: accepted / accepted with concession / rejected / remove and
  replace. Major/critical need root cause + corrective action; open investigation tests block
  closure; closed NCRs are read-only.

### 11. Certificates, reports, dashboard, alerts

- **Certificate / worksheet PDF:** valid cubes only in the table and average; excluded cubes
  listed with reasons; cube codes under marks; testing machine + calibration; IS 456 conformity
  status; grade fck.
- **Reports** (date range + grade filters, Excel export): fresh concrete checks, cube register,
  due & overdue, strength trend (monthly 7-day vs 28-day per grade with chart, % of fck), IS 456
  conformity groups, NCR register, curing log, equipment calibration status.
- **Quality dashboard tiles:** due today / overdue, open NCRs, 28-day pass rate (90 days), cubes
  not demoulded, tanks out of range / not logged today, instruments needing calibration, SD per
  grade.
- **Scheduled jobs** (Asia/Kolkata): calibration reminders 07:30, overdue NCRs 07:45, daily
  digest 08:00 (one dashboard alert per plant when something needs attention).

## DATA MODEL

Existing (reuse): `mm_qc_samples` → `mm_qc_tests` → `mm_qc_test_sets` → `mm_qc_test_specimens`;
`mm_qc_test_types`, `mm_qc_test_parameters`, `mm_qc_product_grade_configs`,
`mm_qc_config_age_milestones`, `mm_qc_standards`, `mm_concrete_grades`.

New tables (InnoDB, audit columns, soft deletes where noted):

| Table | Key columns |
| --- | --- |
| `mm_qc_lab_equipments` | plant_id, code, name, equipment_type, make_model, serial_no, capacity, capacity_unit, target_temp_min_c, target_temp_max_c, location, is_active |
| `mm_qc_equipment_calibrations` | equipment_id, calibrated_on, valid_until, agency, certificate_no, certificate_path, result |
| `mm_qc_curing_logs` | plant_id, equipment_id, logged_at, water_temp_c, within_range, logged_by |
| `mm_qc_specimen_events` | specimen_id, event, event_at, location, condition, performed_by, remarks (append-only) |
| `mm_qc_grade_statistics` | plant_id, concrete_grade_id, age_days, result_count, mean_mpa, sd_mpa, sd_source, period_from/to, computed_at |
| `mm_qc_conformity_groups` | plant_id, concrete_grade_id, age_days, group_no (unique per plant/grade/age), fck, sd_used, sd_source, required_mean, required_min_individual, actual_mean, actual_min, status, criteria_snapshot |
| `mm_qc_conformity_group_items` | conformity_group_id, qc_test_set_id (unique), sequence_no, sample_strength_mpa, individual_ok |
| `mm_qc_non_conformances` | plant_id, ncr_no (unique per plant), source_type, qc_test_id, qc_test_set_id, conformity_group_id, customer_id, dispatch_id, concrete_grade_id, severity, description, root_cause, corrective_action, preventive_action, investigation_method, decision, status, raised_by, closed_by, closed_at, closure_remarks |

New nullable columns:

- `mm_concrete_grades`: characteristic_strength_mpa (fck, back-filled from "M25"), assumed_sd_mpa.
- `mm_qc_samples`: mix_design_id, non_conformance_id, sample_origin, pour_quantity_m3,
  structure_element, cast_by_personnel_id, specified_slump_mm, fresh_density_kg_m3,
  air_content_pct, air_entrained.
- `mm_qc_test_types`: test_family (cube_compressive, cylinder_compressive, flexural,
  split_tensile, core, rebound, upv, water_permeability, rcpt).
- `mm_qc_test_sets`: ctm_equipment_id, ctm_calibration_ref, conformity_status.
- `mm_qc_test_specimens`: specimen_code (unique), lifecycle_status, demoulded_at, curing_tank_id,
  received_at, received_condition, measured_length/width/height_mm, failure_pattern, photo_path,
  tested_by, tested_at, excluded_from_result, exclusion_reason.

## PERMISSIONS AND MENUS

| Permission | Grants | Initially copied from |
| --- | --- | --- |
| QC_EQUIPMENT.VIEW/CREATE/UPDATE/DELETE | equipment & calibrations | QC_CONFIG.* |
| QC_CURING.VIEW/CREATE/UPDATE | curing board, logs, specimen moves | QC_SAMPLE.* |
| QC_CONFORMITY.VIEW | conformity page | QC_TEST.VIEW |
| QC_NCR.VIEW/CREATE/UPDATE/CLOSE | NCR register, CAPA, investigation, closure | QC_TEST.VIEW/CREATE/UPDATE/APPROVE |

Reused: QC_TEST.VIEW (due board), QC_TEST.UPDATE (results), QC_SAMPLE.VIEW (sampling check,
labels), QC_REPORT.VIEW/EXPORT (reports), QC_CONFIG.CREATE (install test types). System admin
roles get everything. Quality Control menu entries: Testing Due Board, Lab Equipment, Curing
Board, Curing Logs, IS 456 Conformity, Non-conformance (NCR), Hardened Concrete Reports.

## IMPLEMENTATION ORDER

0. Schema + models + config  →  1. Equipment & calibration  →  2. Sampling, fresh checks &
casting  →  3. Curing & custody  →  4. Due board & CTM entry  →  5. Conformity & SD  →
6. NCR / CAPA  →  7. Other hardened tests  →  8. Certificates, reports, dashboard, alerts  →
9. Permissions, menus, docs. Each phase ships with migrations (guarded, reversible, rolling back
only its own permissions/menus), tests and permissions.

## PITFALLS TO HANDLE

- Input title-casing middleware must not touch enums/units/free-text CAPA fields
  (e.g. `pass`, `plant`, `kN`, root cause) — exempt or normalise them.
- Never treat pre-filled default readings or empty fields as measured / passing.
- Use the nominal age, not the actual tested age, in codes and grouping.
- Formula engine functions may only accept plain numbers — pre-compute expressions as helper
  parameters.
- Run conformity/NCR updates after the database transaction commits; avoid duplicate listeners.
- SQL scripts must be idempotent and collation-independent (compare with BINARY), and register
  the equivalent migrations.
- Frontend builds replace `public/build`; do not reload during a build.

## ACCEPTANCE CRITERIA

- Every rule above has a passing feature test, including plant isolation (404), permissions
  (403), idempotency (no duplicate NCRs, alerts, codes, groups), excluded-cube averaging, Table 11
  arithmetic for M15 and M20+, SD switch at 30 results, core / flexural / UPV acceptance.
- Existing QC tests show no new failures; all new pages compile and render.
- A deployment SQL file reproduces the schema and data of the migrations and is safe to re-run.
