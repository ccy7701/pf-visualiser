# Variance Analysis Module (`variance-analysis`)

## Functional Specification

Implementation status: verified against the application on 2026-07-18.

Related high-level project specification: `overview.md`

---

## 1. Module Purpose

`variance-analysis` is a scenario-linked plan-versus-actual module for monthly financial tracking.

The system compares saved projection outputs against History-sourced month-end actual values for:

* Cash on Hand (COH)
* Emergency Liquidity Reserve (ELR)
* Investment Position (IVP)
* Employees Provident Fund (EPF)
* LFP, where `LFP = COH + ELR`
* Wealth Building Position (WBP), where `WBP = IVP + EPF`
* Total Financial Position (TFP), where `TFP = COH + ELR + IVP + EPF`

---

## 2. Core Architectural Principle

Variance Analysis MUST be anchored to a saved projection scenario.

The following constraints apply:

* projected months come from scenario-local projection outputs
* actual values come from `history_months` and remain separate from projection assumptions
* variance computation is deterministic from projected vs actual values
* actual entry is handled in the History module, not in Variance Analysis
* module does not mutate original projection assumptions

---

## 3. Functional Requirements

### 3.1 Scenario Selection

The system shall support loading a saved projection scenario for analysis.

Loaded scenario context includes:

* scenario metadata (`id`, `name`, `notes`, `updated_at`)
* projected month rows (baseline plan)
* History-backed actual month rows for projected months (if any)
* expense category metadata for rendering History breakdowns

### 3.2 Projected Baseline

For each projected month, the system shall expose:

* `month`
* `opening_coh`
* `net_income`
* `expenses`
* `debt_servicing`
* `closing_coh`
* `closing_elr`
* `closing_ivp`
* `closing_epf`
* `closing_lfp`
* `closing_wbp`
* `closing_tfp`

Projection values come from the scenario result cache. The engine regenerates the result from the scenario payload if the cache is missing. Older cached rows that predate investments use zero projected IVP.

### 3.3 Actual Month Source

The system shall source actual month-end values from History:

* `closing_coh`
* `closing_elr`
* `closing_ivp`
* `closing_epf`

The system shall also expose derived or nullable actual fields:

* `closing_lfp`
* `closing_wbp`
* `closing_tfp`
* `opening_coh`
* `net_income`
* `expenses`
* `debt_servicing`
* `notes`

All actual amount fields are nullable.

Variance Analysis shall render actual values as read-only values. Edits to actual values shall be made in the History module.

### 3.4 Expense Breakdown Source

The system shall source per-category actual expense values from History via `expense_breakdown[]`:

* `category_id`
* `name`
* `amount`

Expense categories use the same category catalog as the History module. Actual `expenses` value is derived as the sum of History expense breakdown amounts.

### 3.5 Monthly Comparison View

The monthly comparison table starts with Month and groups the remaining columns as COH, ELR, IVP, and EPF, then LFP and WBP, then TFP.

Each metric cell stacks the History-backed actual value, the saved projected value, and the signed variance.

Completed months label the saved projection as Target. The whole row is tinted green when actual TFP exceeds the target and red when it falls short. A month on target or without actuals has a status label and a neutral background. The current month and later months use the Projected label.

### 3.6 Read-Only Actuals

The Variance Analysis UI shall not provide manual actual-value inputs or a save-actuals action.

Read-only actual panes include:

* COH, ELR, IVP, and EPF values from History for the selected month
* WBP and TFP derived from the selected month's History balances
* expense category values from History for the selected month
* a source label indicating whether a History record exists for the selected month

---

## 4. Variance Computation Logic

### 4.1 Variance Formula

For each metric:

```text
Variance = Actual Value - Projected Value
```

Applied independently for:

* COH variance: `actual.closing_coh - projected.closing_coh`
* ELR variance: `actual.closing_elr - projected.closing_elr`
* IVP variance: `actual.closing_ivp - projected.closing_ivp`
* EPF variance: `actual.closing_epf - projected.closing_epf`
* LFP variance: `actual LFP - projected LFP`
* WBP variance: `actual WBP - projected WBP`
* TFP variance: `actual TFP - projected TFP`

### 4.2 Variance Display Rule

If actual value is absent (`null`), variance is displayed as `-`.
Actual LFP requires COH and ELR, and actual WBP requires IVP and EPF. For a saved History month, actual TFP sums the available balances.

If actual value is present:

* positive delta is prefixed with `+`
* negative delta is shown with `-`
* zero delta is shown as `0.00`

### 4.3 Actual Expenses Derivation Rule

When History expense breakdown is loaded, month `expenses` is calculated as:

```text
Actual Expenses = sum(expense_breakdown[].amount)
```

### 4.4 Projection Baseline Stability Rule

Variance analysis must not alter projected rows.

Projected values remain immutable baseline values sourced from saved scenario outputs.

---

## 5. Data Model Requirements

### 5.1 history_months Actual Source

Variance Analysis uses `history_months` as the active source for actual values:

| Field                  | Use in Variance Analysis |
| ---------------------- | ------------------------ |
| month                  | month match against projected rows |
| closing_coh            | actual COH |
| closing_elr            | actual ELR |
| closing_ivp            | actual IVP |
| closing_epf            | actual EPF |
| expense_breakdown_json | actual expense breakdown |

### 5.2 projection_actual_months Legacy Table

| Field                 | Type          |
| --------------------- | ------------- |
| id                    | bigint        |
| scenario_id           | foreign key   |
| month                 | string(7)     |
| opening_coh           | nullable decimal(12,2) |
| net_income            | nullable decimal(12,2) |
| expenses              | nullable decimal(12,2) |
| debt_servicing        | nullable decimal(12,2) |
| closing_coh           | nullable decimal(12,2) |
| closing_elr           | nullable decimal(12,2) |
| closing_epf           | nullable decimal(12,2) |
| expense_breakdown_json| nullable json |
| notes                 | nullable text |
| created_at            | timestamp     |
| updated_at            | timestamp     |

Unique constraint:

* (`scenario_id`, `month`)

The table may still exist for legacy compatibility, but current UI actuals are sourced from History.

### 5.3 projection_scenarios linkage

Variance analysis is linked to `projection_scenarios` by `scenario_id`.

Scenario delete behavior:

* related `projection_actual_months` rows cascade delete

---

## 6. Backend/Frontend Contract

### 6.1 Endpoints

* `GET /variance-analysis`
* `GET /variance-analysis/scenarios/{scenario}`
* `POST /variance-analysis/scenarios/{scenario}/actuals` (legacy compatibility)

### 6.2 Load Scenario Response

`GET /variance-analysis/scenarios/{scenario}` returns:

* `current_month` in the application's timezone
* `scenario`
* `expense_categories[]`
* `history_months[]`
* `projected_months[]`
* `actual_months[]`

`projected_months[]` fields:

* `month`
* `opening_coh`
* `net_income`
* `expenses`
* `debt_servicing`
* `closing_coh`
* `closing_elr`
* `closing_ivp`
* `closing_epf`
* `closing_lfp`
* `closing_wbp`
* `closing_tfp`

`actual_months[]` fields:

* `month`
* `opening_coh`
* `net_income`
* `expenses`
* `debt_servicing`
* `closing_coh`
* `closing_elr`
* `closing_ivp`
* `closing_epf`
* `closing_lfp`
* `closing_wbp`
* `closing_tfp`
* `expense_breakdown[]`
* `notes`

`history_months[]` fields:

* `month`
* `expense_breakdown[]`

### 6.3 Save Actuals Request

Current UI does not call this endpoint. It writes `projection_actual_months` for legacy compatibility, but those rows are not read by the current Variance Analysis UI.

`POST /variance-analysis/scenarios/{scenario}/actuals` request body:

* `actuals[]`
* `actuals[].month` (`YYYY-MM`)
* nullable numeric fields for month metrics
* optional `actuals[].expense_breakdown[]`
* optional `actuals[].notes`

Validation rules in current implementation:

* month regex: `^\d{4}-\d{2}$`
* `closing_elr >= 0` when provided
* `closing_epf >= 0` when provided
* `expense_breakdown[].amount >= 0`

### 6.4 Save Actuals Response

Success response:

* `message` (`Actual values saved successfully.`)

---

## 7. Service Structure (Laravel)

### VarianceAnalysisController

Responsibilities:

* render variance analysis page with saved scenarios
* load scenario with projected rows and History-backed actual rows
* expose expense categories and History expense breakdowns for read-only rendering
* retain legacy actual upsert endpoint where present

### ProjectionService integration

Responsibilities in this module context:

* regenerate projected scenario results when cache is missing
* ensure variance baseline remains available for selected scenario

---

## 8. Interaction Flow

1. User opens Variance Analysis module.
2. User selects and loads a saved projection scenario.
3. System returns projected baseline rows plus History-backed actual rows.
4. User selects a month row.
5. UI displays read-only month-end balances and expense category values from History.
6. UI computes variance immediately against projected values.
7. User edits actual values in History if the History record needs correction.

---

## 9. Non-Goals

This module does not:

* edit projection assumptions directly
* re-run live projection on every actual input change
* infer actuals from transaction ledger automatically
* edit or save actual values directly in Variance Analysis
* replace projection scenario management features
