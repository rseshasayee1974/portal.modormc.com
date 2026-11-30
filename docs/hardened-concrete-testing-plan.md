<!--
Author: ragul-onemodo
Created: 2026-11-30 07:38:44 Asia/Calcutta (UTC+05:30)
-->

# Hardened Concrete Testing – Implementation Plan & ER Diagram

## 1. Goal and ground rules

Add a complete **hardened concrete testing process** to the Quality module. It covers
everything from casting the cubes at the plant or site through to IS 456 acceptance,
non-conformance handling and certificates.

**Nothing existing is removed or renamed.** Everything below is **additive**:

- new tables (`mm_qc_*`),
- new nullable columns on existing tables,
- new services, controllers, routes, pages and permissions.

The current flow keeps working unchanged. That flow is `QcSample → QcTest →
QcTestSet → QcTestSpecimen`, driven by `QcSetExecutionService` and
`ConcreteCubeCalculator`. The legacy `mm_concrete_quality_tests` inventory module also
stays. The new process builds on the existing tables. It does not run alongside them as
a second system.

### What already exists (reuse)

| Existing piece | Used for in the new process |
| --- | --- |
| `mm_qc_samples` (batch / dispatch / customer / slump / temp / specimen_size / curing_tank_id) | One **sampling event** (one pour sample) |
| `mm_qc_tests` (age_days, target/min strength, approval, config_id, configuration_snapshot) | One **test per age** (7 / 15 / 28 / 56 d) |
| `mm_qc_test_sets` (age milestone, casting/testing date, average_strength, status, signatures) | One **set of specimens** tested at one age |
| `mm_qc_test_specimens` (weight_kg, load_kn, area, density, strength, failure_type) | Each **cube / cylinder / beam / core** |
| `mm_qc_product_grade_configs` + `mm_qc_config_age_milestones` | Specimens per set, ages, target % per grade |
| `mm_qc_test_types` / `mm_qc_test_parameters` / `FormulaEngine` | Test catalog and formulas for the extra hardened tests |
| `QcSetExecutionService`, `ConcreteCubeCalculator`, `CubeReportDataService`, `QCReportController` | Cube result entry, calculations and the PDF certificate |

### Gaps this plan fills

1. Grade master has no numeric **fck** or **assumed standard deviation**.
2. There is no **specimen identity or lifecycle** (cast → demould → curing → lab → tested), and no chain of custody.
3. There is no **curing tank temperature log** (27 ± 2 °C).
4. There is no **lab equipment / CTM calibration** check before testing.
5. There is no **testing due board** (due today / overdue / upcoming).
6. There is no **IS 456 Table 11 conformity** check (groups of 4 results) and no rolling **standard deviation** per grade.
7. There is no **NCR / CAPA** workflow when cubes fail (core test, NDT, concession, rejection).
8. Other hardened tests are missing: **flexural, split tensile, core, rebound hammer, UPV, water permeability, RCPT**.
9. There are no due or failure **notifications** and no hardened-testing **reports**.

---

## 2. Step-by-step business process

```mermaid
flowchart TD
    A[Dispatch / Batch delivered] --> B[1. Sample registered<br/>IS 456 cl 15.2.2 frequency check]
    B --> C[2. Specimens cast<br/>codes + QR labels generated]
    C --> D[3. Demoulded after 24 h ± 0.5 h]
    D --> E[4. Moved to curing tank<br/>daily water temperature log]
    E --> F{Site-cast?}
    F -- yes --> G[5. Transported and received at lab<br/>condition check]
    F -- no --> H
    G --> H[6. Due board: 7 / 28 / 56 day tests]
    H --> I[7. CTM test<br/>equipment calibration gate,<br/>measured dims, load, failure pattern]
    I --> J[8. Set evaluation<br/>avg of 3, ±15% rule]
    J --> K[9. IS 456 Table 11 conformity<br/>group of 4 + rolling SD]
    K --> L{Pass?}
    L -- yes --> M[10. QA approval and certificate]
    L -- no --> N[11. NCR raised automatically]
    N --> O[Investigation: core / rebound / UPV<br/>linked in-situ sample]
    O --> P[Decision: accept / concession / reject<br/>CAPA, NCR closed]
    P --> M
    M --> Q[12. Reports, dashboard, notifications]
```

| # | Step | Who | System action |
| --- | --- | --- | --- |
| 1 | **Register sample** from a dispatch or batch | Plant QC / site technician | Pre-fills grade, mix design, customer, site and truck. Shows required vs. taken samples for that site, grade and day using IS 456 cl 15.2.2: 1–5 m³ → 1, 6–15 → 2, 16–30 → 3, 31–50 → 4, then +1 for each additional 50 m³. |
| 2 | **Cast specimens** | Technician | Creates the sets for each configured age (existing behaviour). Each specimen gets a unique `specimen_code` such as `CB-PLT1-261130-0007-28D-2`. Prints QR labels. Logs a `cast` event. |
| 3 | **Demould** (20–24 h) | Technician | Bulk "demould" action: `demoulded_at` is set and a `demoulded` event is logged. An alert fires if a specimen is not demoulded after 48 h. |
| 4 | **Curing** | Technician | Specimens are assigned to a curing tank. The tank's water temperature is logged at least daily. Out-of-range readings raise a dashboard alert. |
| 5 | **Lab receipt** (site cubes) | Lab | Scan or select specimens and mark them `in_transit` → `received` with their condition (good, damaged or honeycombed). Damaged specimens are excluded from evaluation and the reason is recorded. |
| 6 | **Due board** | Lab | Lists sets with `scheduled_testing_date` today, overdue (red) and upcoming 7 days. The allowed IS 516 age window is shown for each age (for example 28 d ± 12 h). |
| 7 | **Test on the CTM** | Lab technician | Testing is blocked if the selected CTM has no valid calibration. The technician enters measured L/W/H (optional), weight, peak load, failure pattern (satisfactory / unsatisfactory types) and an optional photo. The existing calculator computes density and strength. |
| 8 | **Set evaluation** | System | Existing logic: average of the set, and the ±15 % outlier rule leading to `retest`. Additionally, the result is compared with `target_percentage × fck` for early ages. |
| 9 | **Conformity** (28 d only) | System | Each completed 28-day set result for a plant and grade is placed into a non-overlapping **group of 4** consecutive results. The system checks the Table 11 mean and individual limits and refreshes the rolling SD from the last 30 results. |
| 10 | **Approval and certificate** | QA in-charge | Existing approve flow and cube PDF. Adds conformity status, equipment and calibration number, and specimen codes. |
| 11 | **NCR / CAPA** | QA | An NCR is raised automatically on a set fail, group fail, specimen variation or overdue test. The investigation can create a linked **in-situ sample** (core, rebound, UPV). The closing decision is `accepted`, `accepted_with_concession`, `rejected` or `remove_and_replace`. |
| 12 | **Reports and alerts** | All | Cube register, due/overdue list, strength trend per grade, Table 11 compliance, NCR register, curing log and equipment calibration list. Daily reminders go through the existing email / WhatsApp / web notifications. |

---

## 3. ER diagram

Existing tables are shown with their key columns only. Tables marked **NEW** are created
by this feature. Columns with a `+` prefix in their comment are **new nullable columns**
added to an existing table.

```mermaid
erDiagram
    %% ---------- existing core ----------
    mm_plants ||--o{ mm_qc_samples : collects
    mm_concrete_grades ||--o{ mm_qc_samples : "grade of"
    mm_mix_designs ||--o{ mm_qc_samples : "mix of"
    mm_batches ||--o{ mm_qc_samples : "sampled from"
    mm_dispatches ||--o{ mm_qc_samples : "sampled from"
    mm_patrons ||--o{ mm_qc_samples : customer
    mm_qc_test_types ||--o{ mm_qc_tests : instantiates
    mm_qc_product_grade_configs ||--o{ mm_qc_tests : "config of"
    mm_qc_product_grade_configs ||--o{ mm_qc_config_age_milestones : ages
    mm_qc_samples ||--o{ mm_qc_tests : contains
    mm_qc_tests ||--o{ mm_qc_test_sets : "has sets"
    mm_qc_config_age_milestones ||--o{ mm_qc_test_sets : "age rule"
    mm_qc_test_sets ||--o{ mm_qc_test_specimens : "has specimens"

    %% ---------- new ----------
    mm_plants ||--o{ mm_qc_lab_equipments : owns
    mm_qc_lab_equipments ||--o{ mm_qc_equipment_calibrations : "calibrated by"
    mm_qc_lab_equipments ||--o{ mm_qc_curing_logs : "tank readings"
    mm_qc_lab_equipments ||--o{ mm_qc_test_sets : "CTM used"
    mm_qc_lab_equipments ||--o{ mm_qc_test_specimens : "cured in"
    mm_qc_test_specimens ||--o{ mm_qc_specimen_events : "custody trail"
    mm_concrete_grades ||--o{ mm_qc_grade_statistics : "rolling SD"
    mm_concrete_grades ||--o{ mm_qc_conformity_groups : evaluated
    mm_qc_conformity_groups ||--|{ mm_qc_conformity_group_items : "4 results"
    mm_qc_test_sets ||--o| mm_qc_conformity_group_items : "result in"
    mm_qc_tests ||--o{ mm_qc_non_conformances : raises
    mm_qc_test_sets ||--o{ mm_qc_non_conformances : raises
    mm_qc_conformity_groups ||--o{ mm_qc_non_conformances : raises
    mm_qc_non_conformances ||--o{ mm_qc_samples : "investigation sample"

    mm_concrete_grades {
        bigint id PK
        string name "M25"
        decimal characteristic_strength_mpa "+ fck"
        decimal assumed_sd_mpa "+ IS 456 Table 8 / IS 10262"
    }
    mm_qc_samples {
        bigint id PK
        bigint plant_id FK
        bigint concrete_grade_id FK
        bigint batch_id FK
        bigint dispatch_id FK
        bigint customer_id FK
        string sample_no
        string sample_origin "+ plant | site | in_situ"
        bigint mix_design_id FK "+"
        decimal pour_quantity_m3 "+"
        string structure_element "+ e.g. Slab L3 grid B-C"
        bigint cast_by_personnel_id FK "+"
        bigint non_conformance_id FK "+ investigation link"
    }
    mm_qc_test_types {
        bigint id PK
        string code
        string test_family "+ cube_compressive | cylinder_compressive | flexural | split_tensile | core | rebound | upv | water_permeability | rcpt"
    }
    mm_qc_tests {
        bigint id PK
        bigint sample_id FK
        bigint test_type_id FK
        bigint config_id FK
        int age_days
        string overall_status
        string approval_status
    }
    mm_qc_test_sets {
        bigint id PK
        bigint qc_test_id FK
        int age_days
        datetime casting_date
        date scheduled_testing_date
        datetime testing_date
        decimal average_strength
        string status
        bigint ctm_equipment_id FK "+"
        string ctm_calibration_ref "+ snapshot"
        string conformity_status "+ pending | pass | fail | not_applicable"
    }
    mm_qc_test_specimens {
        bigint id PK
        bigint qc_test_set_id FK
        bigint qc_test_id FK
        decimal weight_kg
        decimal load_kn
        decimal strength_mpa
        string failure_type
        string specimen_code "+ unique, QR"
        string lifecycle_status "+ cast | demoulded | curing | in_transit | received | tested | damaged | discarded"
        datetime demoulded_at "+"
        bigint curing_tank_id FK "+ lab equipment"
        datetime received_at "+"
        string received_condition "+"
        decimal measured_length_mm "+"
        decimal measured_width_mm "+"
        decimal measured_height_mm "+"
        string failure_pattern "+ IS 516 satisfactory / unsatisfactory"
        string photo_path "+"
        bigint tested_by FK "+"
        datetime tested_at "+"
        boolean excluded_from_result "+"
        string exclusion_reason "+"
    }

    mm_qc_lab_equipments {
        bigint id PK "NEW"
        bigint plant_id FK
        string code
        string name
        string equipment_type "CTM | FLEXURE | REBOUND_HAMMER | UPV | CURING_TANK | BALANCE | PERMEABILITY | RCPT"
        string make_model
        string serial_no
        decimal capacity
        string capacity_unit
        decimal target_temp_min_c "curing tank"
        decimal target_temp_max_c "curing tank"
        boolean is_active
        audit_columns audit
    }
    mm_qc_equipment_calibrations {
        bigint id PK "NEW"
        bigint equipment_id FK
        date calibrated_on
        date valid_until
        string agency "NABL lab"
        string certificate_no
        string certificate_path
        string result "pass | fail | conditional"
        text remarks
        audit_columns audit
    }
    mm_qc_curing_logs {
        bigint id PK "NEW"
        bigint plant_id FK
        bigint equipment_id FK
        datetime logged_at
        decimal water_temp_c
        boolean within_range
        bigint logged_by FK
        text remarks
        audit_columns audit
    }
    mm_qc_specimen_events {
        bigint id PK "NEW"
        bigint specimen_id FK
        string event "cast | demoulded | to_curing | dispatched | received | tested | damaged | discarded"
        datetime event_at
        string location
        string condition
        bigint performed_by FK
        text remarks
        timestamp created_at
    }
    mm_qc_grade_statistics {
        bigint id PK "NEW"
        bigint plant_id FK
        bigint concrete_grade_id FK
        int age_days
        int result_count
        decimal mean_mpa
        decimal sd_mpa
        string sd_source "assumed | established"
        date period_from
        date period_to
        datetime computed_at
    }
    mm_qc_conformity_groups {
        bigint id PK "NEW"
        bigint plant_id FK
        bigint concrete_grade_id FK
        int group_no
        decimal fck_mpa
        decimal sd_used_mpa
        string sd_source
        decimal required_mean_mpa
        decimal required_min_individual_mpa
        decimal actual_mean_mpa
        decimal actual_min_individual_mpa
        string status "open | pass | fail"
        json criteria_snapshot
        datetime evaluated_at
        audit_columns audit
    }
    mm_qc_conformity_group_items {
        bigint id PK "NEW"
        bigint conformity_group_id FK
        bigint qc_test_set_id FK "unique"
        int sequence_no "1-4"
        decimal sample_strength_mpa
        boolean individual_ok
    }
    mm_qc_non_conformances {
        bigint id PK "NEW"
        bigint plant_id FK
        string ncr_no "NCR-YYMMDD-0001"
        string source_type "test_set | conformity_group | specimen_variation | overdue | manual"
        bigint qc_test_id FK
        bigint qc_test_set_id FK
        bigint conformity_group_id FK
        bigint customer_id FK
        bigint dispatch_id FK
        bigint concrete_grade_id FK
        string severity "minor | major | critical"
        text description
        text root_cause
        text corrective_action
        text preventive_action
        string investigation_method "none | core | rebound | upv | load_test"
        string decision "accepted | accepted_with_concession | rejected | remove_and_replace"
        string status "open | investigating | closed"
        bigint raised_by FK
        bigint closed_by FK
        datetime closed_at
        audit_columns audit
    }
```

### Table 11 and the related rules (configurable)

Store these values in `criteria_snapshot` and seed them from config
(`config/qc_hardened.php`). Do **not** hard-code them. **Check the defaults against the
IS 456 edition and amendments your plants follow** before go-live.

| Rule | Default seed |
| --- | --- |
| Sample result | Average of 3 specimens. Any specimen differing from the average by more than ±15 % makes the set **retest/invalid** (already implemented). |
| Group | Non-overlapping consecutive groups of 4 sample results, for each plant and grade, at 28 days. |
| M15 | Group mean ≥ max(fck + 0.825·SD, fck + 3). Individual ≥ fck − 3 N/mm². |
| M20 and above | Group mean ≥ max(fck + 0.825·SD, fck + 4). Individual ≥ fck − 4 N/mm². |
| SD | Use the **assumed** SD (grade master; for example 3.5 for M10–M15, 4.0 for M20–M25 and 5.0 for M30+) until 30 results exist. After that, use the **established** SD from `mm_qc_grade_statistics`. |
| Early age | 7-day result ≥ milestone `target_percentage` × fck (existing milestone config). This is reported only and never drives acceptance. |
| Core (IS 456 cl 17.4.3) | Average of cores ≥ 0.85·fck, and each core ≥ 0.75·fck (cube-equivalent after the L/D correction). |

---

## 4. Implementation phases (step by step)

Each phase can be released on its own. It ships with its migrations, tests and
permissions.

### Phase 0 – Schema and masters ✅ done (2026-11-30)

> Migrations `2026_11_30_074500` … `2026_11_30_074620`, models in `app/Models/QC/` and
> `config/qc_hardened.php` are in place. Every new table sets `engine('InnoDB')` explicitly,
> because a MySQL server whose default engine is MyISAM (as on the local WAMP setup) cannot
> hold the foreign keys to the existing InnoDB QC tables.

1. Migrations (additive and guarded with `Schema::hasColumn`, following the existing QC migration style):
   - `add_fck_to_concrete_grades`: `characteristic_strength_mpa` and `assumed_sd_mpa`, backfilled by parsing `M25` → 25.
   - `add_hardened_fields_to_qc_samples`, `..._to_qc_test_types` (`test_family`), `..._to_qc_test_sets` and `..._to_qc_test_specimens`.
   - `create_qc_lab_equipments_table`, `create_qc_equipment_calibrations_table`, `create_qc_curing_logs_table`, `create_qc_specimen_events_table`, `create_qc_grade_statistics_table`, `create_qc_conformity_groups_tables` and `create_qc_non_conformances_table`.
2. Models in `app/Models/QC/`: `QcLabEquipment`, `QcEquipmentCalibration`, `QcCuringLog`, `QcSpecimenEvent`, `QcGradeStatistic`, `QcConformityGroup`, `QcConformityGroupItem` and `QcNonConformance`. Add relations and `$fillable` entries to the existing `QcSample`, `QcTestSet`, `QcTestSpecimen` and `ConcreteGrade` models. Existing behaviour stays as it is.
3. `config/qc_hardened.php`: Table 11 limits, sampling frequency bands, demould window, curing range, age tolerance windows and UPV grading bands.
4. Backfill `test_family = cube_compressive` for test types that `ConcreteCubeCalculator::supports()` already matches. Keep that regex as a fallback.

### Phase 1 – Lab equipment and calibration ✅ done (2026-11-30)

> `QCLabEquipmentController` and pages at **Quality → Lab Equipment**
> (`quality/configuration/lab-equipment`); `EquipmentCalibrationGuard` is enforced in
> `QcSetExecutionService` whenever a set carries `ctm_equipment_id`; permissions
> `QC_EQUIPMENT.*` and the menu are installed by `InstallHardenedQcAccess` (grants copied from
> `QC_CONFIG.*`); `qc:calibration-reminders` runs daily at 07:30 IST and raises dashboard
> alerts. Calibration certificates are stored on the private `local` disk and served through
> an authorised route. Tests: `tests/Feature/QC/QCLabEquipmentTest.php`.

1. `QCLabEquipmentController` (CRUD, calibration upload) → `Pages/Quality/Configuration/LabEquipment/*.vue`.
2. `EquipmentCalibrationGuard::assertUsable($equipment, $date)`, called from the execution service. It is enforced only when `ctm_equipment_id` is supplied, so existing tests keep working.
3. Add calibration expiry to the existing reminder pattern (like `SendMachineDocumentExpiryReminders`).

### Phase 2 – Sampling and casting ✅ done (2026-11-30)

> `SamplingFrequencyService` (IS 456 cl 15.2.2; a pour = same plant, customer, unloading site,
> grade and day) behind `GET quality/hardened/sampling-requirement`, shown on the sample form.
> `SpecimenCastingService` runs after a sample or extra test ages are created: it creates the
> cube sets/specimens, assigns codes `CB-{yymmdd}-{test id}-{nominal age}D-{n}` and logs a
> `cast` event (idempotent). QR labels: `GET quality/hardened/samples/{sample}/labels`
> (“Print cube labels” in the sample actions). The sample form records cast at, cast by,
> quantity represented (defaults to the load) and structure element; the mix design is taken
> from the dispatch. Tests: `tests/Feature/QC/QCHardenedSamplingTest.php`.

1. `SamplingFrequencyService::requiredSamples(float $m3)` and `statusFor(site, grade, date)`, shown on the sample form when a dispatch is selected.
2. Sample form extras (`SampleForm.vue`): origin, structure element, pour quantity, mix design and cast-by.
3. `SpecimenCodeGenerator`, hooked where `QCSampleController@store` creates sets and specimens. It fills `specimen_code` and logs the `cast` event.
4. Label print: `GET quality/hardened/samples/{sample}/labels` (PDF, QR = specimen_code).

### Phase 3 – Demoulding, curing and custody ✅ done (2026-11-30)

> `SpecimenLifecycleService` (all-or-nothing bulk moves, plant-scoped, event per specimen):
> cast → demoulded → curing ⇄ in transit → received → curing; damaged / discarded need a reason
> and exclude the cube. Pages **Quality → Curing Board** (`quality/hardened/curing`: tanks,
> QR/code scan to select, bulk actions) and **Curing Logs** (`quality/hardened/curing-logs`:
> reading entry, per-tank chart with the allowed band, table view); out-of-range readings
> raise a dashboard alert. `QcSetExecutionService` now averages only non-excluded specimens;
> fewer than `min_valid_specimens` valid cubes → set `incomplete`, test `retest`.
> Permissions `QC_CURING.VIEW/CREATE/UPDATE` (grants copied from `QC_SAMPLE.*`).
> Tests: `tests/Feature/QC/QCCuringTest.php`.

1. `SpecimenLifecycleService::transition($specimens, $event, $meta)` validates the allowed transitions and writes `mm_qc_specimen_events`.
2. Pages: **Curing Board** (bulk demould, assign tank, transfer, receive, mark damaged) and **Curing Logs** (tank temperature entry and chart).
3. Damaged or discarded specimens get `excluded_from_result = true`. Update `QcSetExecutionService` so it **skips excluded specimens** when it averages a set (a small, guarded change). A set with fewer than 2 valid specimens becomes `incomplete`.

### Phase 4 – Due board and CTM testing ✅ done (2026-11-30)

> **Quality → Testing Due Board** (`quality/hardened/due`, `QC_TEST.VIEW`): pending sets
> overdue / today / next 7 days, permitted age window, cube readiness; tests created before
> Phase 2 (no sets yet) are listed from their scheduled date. The live result entry
> (`concrete_specimens` path of `QCTestExecutionController@submitExecution`) and the `sets`
> path now both: accept an optional `ctm_equipment_id` checked by the calibration guard, skip
> damaged / discarded cubes (empty readings allowed only for them; too few valid → set
> `incomplete`, test `retest`), use measured L × W (× H) when given, mark cubes `tested`
> with one `tested` event, and never delete coded cubes. A tested cube can no longer be
> damaged / discarded. The existing fracture-pattern field and test photos are reused
> (no duplicate fields). Tests: `tests/Feature/QC/QCHardenedTestingTest.php`.

1. `QCHardenedDueController@index`: due today, overdue and next 7 days, built from `mm_qc_test_sets.scheduled_testing_date` and `status = pending`, with filters by plant, grade and customer.
2. Extend `Tests/Execute.vue` (cube layout only): CTM select, measured dims, failure pattern, photo and specimen code display. The payload keys are optional, so the old payload stays valid.
3. In `ConcreteCubeCalculator::observation()`, use the measured L × W when supplied, otherwise the nominal size. This is an additive branch.
4. Save `ctm_equipment_id` and `ctm_calibration_ref` on the set. Log a `tested` event for each specimen.

### Phase 5 – Evaluation, conformity and statistics ✅ done (2026-11-30)

> `ConformityEvaluationService` rebuilds a plant + grade deterministically whenever one of its
> results changes (both result-save paths via `DB::afterCommit`, test deletion, and sample edits
> that change grade or casting date). Eligible results: acceptance-age (28 d) sets with status
> pass / fail, ordered by casting date, cut into groups of 4; the last partial group is `open`.
> Table 11 limits come from `config/qc_hardened.php` and are snapshotted per group; the 0.825 × SD
> term is rounded to the nearest 0.5 N/mm². The SD is the grade's assumed value until 30 results,
> then the sample SD of the latest 30 (one `mm_qc_grade_statistics` snapshot per day). Sets get
> `conformity_status` pass / fail / pending / not_applicable (non-28-day, or grade without fck).
> Because groups are rebuilt, a late result cast earlier, or a withdrawn result, re-forms the
> later groups. No event/listener was used (listeners may be auto-discovered and run twice).
> Page **Quality → IS 456 Conformity** (`QC_CONFORMITY.VIEW`, granted to roles with
> `QC_TEST.VIEW`); `php artisan qc:conformity-rebuild [--plant=]` back-fills existing data.
> Tests: `tests/Feature/QC/QCConformityTest.php`.

1. `ConformityEvaluationService::assign(QcTestSet $set)` runs after a 28-day set reaches `pass` or `fail`. It adds the result to the open group for the plant and grade. When the group holds 4 results, it evaluates the group against Table 11 with a criteria snapshot. It also sets `conformity_status` on each set.
2. `GradeStatisticsService::refresh(plant, grade, age)` computes the rolling mean and SD of the last 30 results and stores a row in `mm_qc_grade_statistics`.
3. Trigger both from a `QcTestSetEvaluated` event, with a listener dispatched after commit. The services are idempotent, so re-evaluating a set re-computes its group.

### Phase 6 – Non-conformance (NCR / CAPA) ✅ done (2026-11-30)

> `NonConformanceService` raises NCRs after a result is committed: failed set (`test_set`;
> major at 28 days, minor earlier), retest / incomplete set (`specimen_variation`, minor), failed
> IS 456 group (`conformity_group`, critical) and — via `php artisan qc:overdue-ncr`, daily at
> 07:45 IST — sets pending more than `overdue_ncr_after_days` (2) and at most
> `overdue_ncr_lookback_days` (30) past due. One NCR per source, ever (re-saving never
> duplicates). Numbers `NCR-YYMMDD-0001` per plant and day. Opening and closing raise dashboard
> alerts. **Quality → Non-conformance (NCR)**: register, manual NCR, detail with the evidence
> (cube set or group), root cause / corrective / preventive action, in-situ investigation sample
> (`sample_origin = in_situ`, linked to the NCR, tests chosen from active types — core, rebound
> and UPV types are listed first), and closure with a decision. Major / critical NCRs need a
> root cause and corrective action; open investigation tests block closure; closed NCRs are
> read-only. Permissions `QC_NCR.VIEW / CREATE / UPDATE / CLOSE` (grants copied from
> `QC_TEST.VIEW / CREATE / UPDATE / APPROVE`). Tests: `tests/Feature/QC/QCNonConformanceTest.php`.

1. `NonConformanceService::raiseFor(...)` is called for a set `fail`, a set `retest` (specimen variation), a group `fail` and an overdue test (from the scheduler). It deduplicates on source.
2. `QCNonConformanceController`: index, show, update (root cause and actions), **create investigation sample** (pre-fills an `in_situ` sample with core / rebound / UPV tests and links it), and close with a decision.
3. Notify QA through the existing notification channels when an NCR opens or closes.

### Phase 7 – Other hardened tests ✅ done (2026-11-30)

> Presets in `app/Services/QC/Hardened/HardenedTestPresets.php` (also merged into
> `QcTestPresetService::getPresets()`): flexural, split tensile, core, rebound, UPV, water
> permeability, RCPT — run through the existing generic formula / rule path. Because
> `FormulaEngine` `min()` takes plain numbers only, expressions are pre-computed as helper
> parameters (`A3_MM`, `CORR_RAW`). Calculators (`CoreCalculator`, `FlexuralCalculator`,
> `UpvCalculator`, `ReboundCalculator`, `RcptCalculator`) apply grade-dependent limits and
> quality grades via `HardenedResultService`. Install per plant with **Add hardened test
> types** on the Test Types page or `php artisan qc:install-hardened-tests [--plant=]`.
> `ConcreteCubeCalculator::supports()` now respects `test_family`. Tests:
> `tests/Feature/QC/QCHardenedTestTypesTest.php`.

1. Seed test types through `QcTestPresetService`, using `test_family` and the existing parameter / formula engine:
   - **Flexural** (IS 516): fb = P·l / (b·d²) when a > 200 mm (150 mm beam) / 133 mm (100 mm beam); otherwise 3P·a / (b·d²).
   - **Split tensile** (IS 5816): fct = 2P / (π·l·d).
   - **Core** (IS 516 Pt 4): L/D correction, then cube-equivalent strength, then the cl 17.4.3 acceptance.
   - **Rebound hammer** (IS 516 Pt 5 / IS 13311-2): at least 10 readings per point; use the median and the plant correlation curve.
   - **UPV** (IS 13311-1 / IS 516 Pt 5): V = L / t, graded with the configurable quality bands.
   - **Water permeability** (DIN 1048 / IS 3085) and **RCPT** (ASTM C1202, charge in coulombs, graded by band).
2. Add calculators in `app/Services/QC/Hardened/` (one class per family, behind a `HardenedCalculator` interface) only where the formula engine is not enough (core L/D correction, flexural branch).

### Phase 8 – Approval, certificates, reports and notifications ✅ done (2026-11-30)

> Certificate / worksheet (`CubeReportDataService` + both cube PDFs): damaged / discarded cubes
> no longer drop the whole set — the table and average use valid cubes only, excluded cubes are
> listed with their reasons; specimen codes, testing machine + calibration and IS 456
> conformity status are shown; the grade's fck is used when set. **Quality → Hardened Concrete
> Reports** (`quality/reports/hardened`, `QC_REPORT.VIEW`, Excel via `QC_REPORT.EXPORT`): cube
> register, due & overdue, strength trend (7 vs 28 days, chart per grade), IS 456 conformity,
> NCR register, curing log and calibration status (`HardenedReportService`,
> `App\Exports\QC\HardenedReportExport`). Quality dashboard tiles (due today / overdue, open
> NCRs, 28-day pass rate, curing and calibration attention, SD per grade) and
> `php artisan qc:hardened-digest` (daily 08:00 IST, one dashboard alert per plant) via
> `HardenedSummaryService`. Notifications use dashboard alerts; email / WhatsApp delivery is
> not wired yet. Tests: `tests/Feature/QC/QCHardenedReportsTest.php`.

1. Extend `CubeReportDataService` and the cube PDF with specimen codes, CTM and calibration number, failure pattern and conformity status. These are additive fields.
2. New reports under `quality/reports/hardened/*`: cube register, due and overdue, strength trend (7 vs. 28 days by grade), Table 11 compliance, NCR register, curing log and calibration status. Add Excel exports in `app/Exports/QC/`.
3. Console command `qc:hardened-reminders`, scheduled daily. It reports due today, overdue, non-demoulded specimens, curing out of range and calibration expiring within 15 days, through the existing web / email / WhatsApp notification settings.
4. Dashboard tiles on `Quality/Dashboard.vue`: due today, overdue, open NCRs, 28-day pass % and current SD per grade.

### Phase 9 – Permissions, menus and tests ✅ done (2026-11-30)

> Permissions and menus were installed phase by phase (`InstallHardenedQcAccess`, one
> migration per phase, each rolling back only its own module). `docs/quality-control-permissions.md`
> and `docs/RMC_QUALITY_CONTROL_ARCHITECTURE.md` (section 9) now document the process,
> permissions and scheduled commands. Final check: all 15 migrations ran; 70 hardened
> feature tests pass (8 suites) (QC regression set: 96 pass, the same 97 failures that pre-date this
> work); all 15 new or changed frontend files compile.
>
> **Go-live checklist**
> 1. Confirm every limit in `config/qc_hardened.php` against the IS 456 / IS 516 / IS 13311 /
>    ASTM C1202 editions your plants follow.
> 2. Set `characteristic_strength_mpa` (fck) and `assumed_sd_mpa` on any grade whose name is
>    not of the form `M25` (back-filled automatically otherwise).
> 3. Run `npm run build`, then the pending migrations on each environment.
> 4. Per plant: add CTMs and curing tanks with calibrations (Lab Equipment), click
>    **Add hardened test types**, then `php artisan qc:conformity-rebuild`.
> 5. Make sure the Laravel scheduler runs (calibration reminders, overdue NCRs, daily digest).
> 6. Not included: email / WhatsApp delivery of the alerts (dashboard alerts only), automatic
>    NCRs for failed non-cube hardened tests, and browser checks of the new pages.

1. Permissions (add to `PermissionSeeder`, plus a menu migration in the same style as `add_quality_testing_report_permissions`):
   `QC_HARDENED.VIEW / UPDATE`, `QC_EQUIPMENT.VIEW / CREATE / UPDATE / DELETE`,
   `QC_CURING.VIEW / CREATE`, `QC_NCR.VIEW / CREATE / UPDATE / CLOSE` and `QC_CONFORMITY.VIEW`.
2. Menu under **Quality → Hardened Concrete**: Due Board, Curing Board, Curing Logs, Conformity, NCR, Lab Equipment and Reports.
3. Feature tests, one for each service:
   - sampling bands;
   - lifecycle transitions;
   - calibration gate;
   - excluded specimen averaging;
   - Table 11 pass and fail, both for M15 and for M20+;
   - SD switch from assumed to established at 30 results;
   - NCR deduplication;
   - plant isolation (404 for another plant).
4. Update `docs/RMC_QUALITY_CONTROL_ARCHITECTURE.md` and `docs/quality-control-permissions.md` with a new section; do not rewrite them.

---

## 5. Routes (all new, under the existing `quality` prefix)

| Method | URI | Action |
| --- | --- | --- |
| GET | `quality/hardened/due` | `QCHardenedDueController@index` |
| GET | `quality/hardened/curing` | `QCCuringController@board` |
| POST | `quality/hardened/specimens/transition` | `QCCuringController@transition` (demould / to_curing / dispatch / receive / damage) |
| GET / POST | `quality/hardened/curing-logs` | `QCCuringController@logs` / `storeLog` |
| GET | `quality/hardened/samples/{sample}/labels` | `QCCuringController@labels` (PDF) |
| GET | `quality/hardened/conformity` | `QCConformityController@index` |
| GET | `quality/hardened/conformity/{group}` | `QCConformityController@show` |
| RESOURCE | `quality/hardened/ncr` | `QCNonConformanceController` |
| POST | `quality/hardened/ncr/{ncr}/investigation-sample` | `QCNonConformanceController@createInvestigationSample` |
| POST | `quality/hardened/ncr/{ncr}/close` | `QCNonConformanceController@close` |
| RESOURCE | `quality/configuration/lab-equipment` | `QCLabEquipmentController` (+ `calibrations` nested) |
| GET | `quality/reports/hardened/{report}` | `QCHardenedReportController@show` / `export` |

---

## 6. Files to add or touch (summary)

**New:** 10 migrations, 8 models, `config/qc_hardened.php`, 7 controllers in
`app/Http/Controllers/QC/`, 7 services (`SamplingFrequencyService`, `SpecimenCodeGenerator`,
`SpecimenLifecycleService`, `EquipmentCalibrationGuard`, `ConformityEvaluationService`,
`GradeStatisticsService`, `NonConformanceService`), `Services/QC/Hardened/*` calculators,
the `QcTestSetEvaluated` event and its listener, the `qc:hardened-reminders` command,
Vue pages in `resources/js/Pages/Quality/Hardened/`, a labels PDF view, report exports
and feature tests.

**Touched (additive only):** `QcSample`, `QcTestSet`, `QcTestSpecimen`, `QcTestType` and
`ConcreteGrade` (fillable and relations); `QCSampleController@store` (codes and cast
event); `QcSetExecutionService` (exclusions, CTM, dispatch event);
`ConcreteCubeCalculator::observation` (measured dims); `CubeReportDataService` and the
cube PDF; `SampleForm.vue`, `Tests/Execute.vue` and `Quality/Dashboard.vue`;
`routes/web.php`; `PermissionSeeder`; `routes/console.php` / scheduler; the two QC docs.

**Not touched:** `mm_concrete_quality_tests` and its controller, all existing columns,
routes and permissions.

---

## 7. Suggested order and effort

| Order | Phase | Depends on | Rough effort |
| --- | --- | --- | --- |
| 1 | 0 Schema and masters | – | 1–2 d |
| 2 | 1 Equipment and calibration | 0 | 1–2 d |
| 3 | 2 Sampling and casting | 0 | 2 d |
| 4 | 3 Curing and custody | 2 | 2–3 d |
| 5 | 4 Due board and CTM testing | 1, 3 | 2–3 d |
| 6 | 5 Conformity and statistics | 4 | 2–3 d |
| 7 | 6 NCR / CAPA | 5 | 2–3 d |
| 8 | 7 Other hardened tests | 0 | 3–4 d |
| 9 | 8 Reports, certificates and alerts | 4–6 | 3 d |
| 10 | 9 Permissions, menus and tests | in each phase | ongoing |
