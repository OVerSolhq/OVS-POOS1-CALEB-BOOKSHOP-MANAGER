# Specification Alignment & Next Steps

**Project:** Caleb University Bookshop Management System (OVS-P001)  
**Date:** 24 December 2026 · updated 1 January 2027  
**Build under review:** `feature/custom-rbac` @ `fbad5de` + the Phase 3 corrections of 1 January 2027  
**Specification source:** Notion — `O’VerSol HQ / Company dashboard / Project Tracker / Caleb University Bookshop Management System`

---

## 1. Where the specification lives

Notion holds the authoritative design set. Everything below was read directly from the workspace via the Notion connector.

| Document | Notion page | Role |
|---|---|---|
| Project hub + approved seven-phase roadmap | `413b17a0-3001-80bd-9247-dfad7ba60033` | Governance, roadmap, phase gates |
| Workflow Model 01 — Unified Stock Reservation & Sales Fulfilment | `41fb17a0-3001-8117-a7fc-de459b5f6d3c` | Reservation + sale semantics |
| Workflow Model 01A — Student Online Product Order | `41fb17a0-3001-81f6-a715-ec9e17851b89` | Online order + collection flow |
| Workflow Model 02 — Remote Printing Order & Fulfilment | `41fb17a0-3001-81f0-bdcf-e57445f23517` | Print job lifecycle |
| Workflow Model 03 — Walk-in Printing & Photocopying | `41fb17a0-3001-8127-ba79-c2203aae546d` | In-person photocopying |
| Workflow Model 04 — Manager Inventory & Stock Replenishment | `41fb17a0-3001-81d1-bfdf-d768af8b6a04` | Receipts, adjustments, counts |
| Workflow Model 05 — Manager Order Management & Fulfilment | `41fb17a0-3001-812f-98eb-fa910b555733` | Order desk, collection, reminders |
| Workflow Model 06 — Manager Printing Queue & Job Management | `41fb17a0-3001-814f-b4dd-fdecb54eda25` | Staff-side print queue |
| Workflow Model 07 — Staff Accounts, Roles & Permissions | `41fb17a0-3001-81b0-8d28-f9ffc2764329` | Accounts, roles, lifecycle |
| Workflow Model 08 — Administrative Management & Oversight | `41fb17a0-3001-81ef-8a05-c2d1b2061f47` | Technical admin scope |
| Deliverable 3 — Role-Permission Matrix | `420b17a0-3001-81d1-a560-ca6ecbe9eaff` | Working permission matrix |
| Deliverable 3 — Cross-Model Consistency Review | `41fb17a0-3001-8163-b8be-ed248c72517e` | Findings register F-01…F-10 |
| MVP Development Brief | `41fb17a0-3001-81ae-9a89-f98d3ad91937` | Prototype scope + acceptance criteria |
| F-08 Payment Exception Handling | `420b17a0-3001-81f3-891e-f2b006cf21a1` | Payment lifecycle + exceptions |
| F-09 File Retention & Privacy Lifecycle | `420b17a0-3001-812f-9f03-f2417c8384b4` | File lifecycle |
| F-10 Notification Event Matrix | `420b17a0-3001-81d4-af6d-ffe22196705a` | 18 notification events |
| Client Discovery Questionnaire | `416b17a0-3001-813f-b326-dd77f4b7dc6d` | Document-control item (no findings) |

---

## 2. Verdict

Phases 1 and 2 of the approved roadmap are built and green. The one load-bearing semantic divergence (D1) was closed on 26 December 2026 by adopting the spec's on-hand / reserved / available split. The build is **architecturally aligned** with the specification on its core ideas — one shared inventory source, a two-dimensional ledger, concurrency-safe sale, idempotency, and least-privilege RBAC — but it still omits **every Phase 3+ surface**.

The approved seven-phase roadmap puts us at the end of Phase 2. **Phase 3 — Student Portal & Online Ordering is next.**

---

## 3. What we follow

| Specification requirement | Our implementation |
|---|---|
| "Online and walk-in sales use one inventory source" (WM04) | One `SalesService` + one `InventoryService`; `sales.channel` = `walk_in` \| `order` |
| "All reservation creation, confirmation, cancellation and expiry operations must be concurrency-safe and atomic" (WM01) | `DB::transaction` + `SELECT … FOR UPDATE` on the stock row, locked in ascending product order — the same discipline the sales engine uses |
| "the same successful payment must not create duplicate sales…" (F-08) | Unique `sales.idempotency_key`; a repeat request returns the existing sale |
| "Expired or cancelled reservations must be released exactly once" (WM01) | Deferred with the hold feature (see D1). The split that makes it possible is already in the ledger; the release path returns with the order desk. |
| "The quantity update and stock-motion record should be committed consistently so the ledger and balance do not diverge" (WM04) | Immutable `stock_movements` ledger is the source of truth; `Σ movements = balance` asserted in `InventoryIntegrityTest` |
| "Preserve the original receipt and subsequent adjustment as separate attributable stock movements" (WM04) | `receive()` writes a `receipt`; `adjust()` writes a separate `adjustment` with reason |
| "The system should perform the arithmetic; the manager should not have to calculate and re-enter the final balance" (WM04) | `adjust()` takes a signed delta |
| "Record reservation creation, confirmation, cancellation/expiry, stock movement, staff account and relevant timestamps" (WM01) | `AuditLogger` writes every movement, sale, refund and void; the hold events return with the order desk |
| Three production roles: manager / operational staff / technical administrator (WM07, Role-Permission Matrix) | `manager`, `staff`, `technical_admin`; 23 permissions across 6 modules |
| "Technical administration should be segregated from unrestricted access to customer, payment and uploaded-file content" (WM07) | Permissions are per-resource, not per-role-superuser; no technical-admin payment or file access exists |
| "Multiple staff accounts are supported; each staff member should use an individual account" (WM07) | Individual user accounts, per-user role assignment, `email_verified_at` enforcement |
| Stock must never go negative | `InventoryService::record()` refuses a negative balance |

---

## 4. Where we diverged, and what is still missing

### D1 — A hold must NOT deduct on-hand stock (Severity: **High**) — **SPLIT ADOPTED 26 December 2026 · HOLDS WITHDRAWN 1 January 2027**

WM01, WM01A and WM04 agree, and MVP §2.2 makes it a display requirement:

> "Available quantity = on-hand quantity − quantities held by active reservations." (WM01)  
> "This hold reduces available quantity but does not deduct on-hand stock." (WM01A)  
> "Active reservations reduce available quantity while on-hand stock remains unchanged until sale confirmation." (WM04)

**We did the opposite.** `InventoryService::hold()` used to write a `reservation_hold` of `−N`, which moved `stock_levels.quantity` down. Held copies left the shelf entirely, and there was no reserved figure at all.

**Resolved on 26 December 2026.** The decision was to adopt the spec's split, and the stock model now carries three figures:

| Figure | Column | Meaning |
| --- | --- | --- |
| On hand | `stock_levels.on_hand` | what is physically on the shelf |
| Set aside | `stock_levels.reserved` | what is spoken for by a live hold |
| Available | derived | `on_hand − reserved` — the only figure that may be sold |

Every ledger row now carries both dimensions (`on_hand_delta`, `on_hand_after`, `reserved_delta`, `reserved_after`). A hold writes `on_hand_delta = 0` and `reserved_delta = +N`; a sale against a hold writes `−N` and `−N` together, so the copy leaves the shelf and the hold closes in one step. The Stock screen shows all three columns, and the Stock ledger shows the change in each dimension plus the balance after it.

Migration `2026_12_26_090011_split_stock_into_on_hand_reserved_and_available` rebuilt the existing ledger without losing anything: total available is unchanged at 104, and the live database verifies with **0 mismatches** — `Σ on_hand_delta = on_hand`, `Σ reserved_delta = reserved`, and `reserved` equals the sum of the live holds.

Consequences closed: FR-073's physical count now compares against the number the manager can actually see, and low-stock alerting can use available stock as WM04 requires.

**The hold feature itself was withdrawn on 1 January 2027.** The client confirmed the shop runs a single store with no holds for now, so the reservations screen, the `reservations` table and the `reservations.*` permissions were removed, and the Stock screen shows one figure again. The two-dimensional split was deliberately kept: `stock_levels.reserved` and the `reserved_delta` / `reserved_after` ledger columns are still there, dormant at zero, so the order desk in Phase 3 can be switched on without reshaping the ledger. The branch concept went at the same time — `locations` and every `location_id` column are gone, and a product now has a single balance.

### D2 — No `orders` entity or order lifecycle (Severity: **High**, this is Phase 3)

The spec defines an order as a first-class record with its own states: `pending order` → `unpaid` → `Paid — Awaiting Collection` → `collected`, plus `forfeited`, `closed`, `disputed`, `unverified` (WM01A, WM05).

We have a `sales` table with a `channel` discriminator and no order states at all — no `orders.view` / `orders.process` / `orders.collect` screen exists, even though those three permissions are already seeded. The 48-hour collection deadline, forfeiture and stock restoration (WM05) have nowhere to live.

### D3 — No guest access / student portal (Severity: **High**, this is Phase 3)

MVP §2.1: "Student Portal = guest access"; the roadmap decides "MVP customer access is guest-based". Every route in the app sits behind `auth` + `verified`.

### D4 — No payment model at all (Severity: **High**, Phase 4)

F-08 requires payment evidence to be stored separately from editable order data, server-side verification of reference + amount + currency + transaction status, idempotent callbacks, and "the business action triggered by payment… occurs at most once". Nothing exists.

### D5 — No collection deadline, forfeiture or reminders (Severity: **Medium**, Phase 3 + 6)

WM05 fixes a 48-hour collection deadline from successful payment verification, then forfeiture with no refund and stock restored. F-10 adds a seven-step reminder schedule (immediately, +5 min, 9:00 PM, 8:00 AM, 2:00 PM, one hour before, and at the deadline).

### D6 — No notifications (Severity: **Medium**, Phase 6)

F-10 defines 18 distinct events, and insists that "Product-order collection, unpaid checkout reservation expiry, unpaid print-job expiry, abandoned print submission expiry and completed print-file deletion are distinct events. They must not share one generic expiry rule or message."

### D7 — No printing or file handling (Severity: **Medium**, Phase 5)

WM02/WM06/F-09: print jobs with a unique job reference, upload validation, a staff printing queue, and file retention of one day after completion. Nothing exists.

### D8 — No service availability toggles (Severity: **Low**, Phase 6)

Cross-Model Consistency Review, coverage gap 1: "staff can enable/disable individual services/options and provide a short customer-facing unavailability message." No such control exists.

### D9 — No stock counts, daily verification or low-stock alerts (Severity: **Low**, Phase 2 residue / Phase 6)

WM04 covers the stock-count record, the low-stock alert and the proposed FR-073 daily verification. We have receipts and adjustments but no count sheet, no discrepancy record and no threshold.

### D10 — No presentation-only demo override (Severity: **Low**, Phase 6/7 demo)

MVP §3 and the Role-Permission Matrix require a visibly demo-only, fully audited override (actor, timestamp, old value, new value) that is restricted to demo records and can never manufacture payment evidence.

### D11 — Unapproved durations still undefined (Severity: **informational**)

The spec itself leaves these open, so we must pick demo values and label them as working assumptions: reservation duration for online checkout and for walk-in (both TBD), unpaid print-job payment window (TBD), abandoned-submission inactivity period (TBD), and whether "one day" means 24 hours or the next calendar day (provisional).

---

## 5. What to do next

### Phase 3 — Student Portal & Online Ordering

Recommended order, gate by gate, matching how Phases 1 and 2 were delivered:

| Gate | Work | Notes |
|---|---|---|
| 3.0 | **Resolve D1.** Split the stock model into on-hand + reserved, expose available. | **Done 26 December 2026.** Migration `2026_12_26_090011`, two-dimensional ledger, three-figure UI, 168 tests green. *Holds withdrawn and branches removed 1 January 2027 — the split stays, dormant, and the Stock screen shows one figure again.* |
| 3.1 | **`orders` table + states.** `pending`, `unpaid`, `paid_awaiting_collection`, `collected`, `forfeited`, `closed`, `disputed`, `unverified`, plus reference, collection staff account and timestamp. | The three existing `orders.*` permissions map directly onto this. |
| 3.2 | **Guest student portal.** Public catalogue, cart, checkout, order reference. | No login. Guest session only. |
| 3.3 | **Order ↔ hold.** An order sets copies aside; the hold converts to a sale exactly once. | Build on the `reserved` dimension that is already in the ledger; do not build a second hold path. |
| 3.4 | **Order desk.** Staff queue, prepare, mark collected, exception flags. | Uses `orders.view` / `orders.process` / `orders.collect`. |
| 3.5 | **Expiry and the 48-hour timer.** Reservation expiry exists; add forfeiture. | Payment verification lands in Phase 4, so the paid path needs a deliberate demo payment state. |
| 3.6 | **Integrity suite for Phase 3.** | Mirror the Phase 2 approach: whole-operation rollback, one-winner on the last copy, order/hold conversion exactly once, no oversell across channels. |

### Phase 4 — Payment Integration & Verification

`payments` table kept separate from editable order fields; provider reference, expected amount, currency, transaction status; a durable verification-event log; idempotent verification; a demo override that cannot fabricate evidence; exception handling per F-08 (pending, failed, duplicate callback, invalid reference, amount mismatch, late payment after expiry, paid-but-unfulfillable, dispute/reversal, provider outage).

### Phase 5 — Online Printing & Document Workflow

`print_jobs` with a unique job reference, secure upload with type and size validation, a staff printing queue, `Completed / Ready for Collection`, collection, and the one-day file retention with a deletion audit trail.

### Phase 6 — Manager Dashboard & Operational Management

Service availability toggles with a customer-facing message and a logged change, notifications (F-10, sandbox recipients only), stock counts and low-stock alerts, the demo override, and the role controls the Role-Permission Matrix leaves open.

### Phase 7 — Integration, QA, Prototype Validation & Production Readiness

End-to-end validation, security / payment / inventory / file / notification testing, demo acceptance, then operational hardening, backups, monitoring, documentation and handover.

---

## 6. Decisions the team needs to make

1. **D1 semantics — decided.** The spec's on-hand / reserved / available split was adopted on 26 December 2026 and the ledger still carries it. The hold feature was withdrawn on 1 January 2027 while the shop runs a single store with no holds; Phase 3 switches it back on.
2. **Reservation durations** — the spec leaves both the online-checkout and the walk-in duration TBD. Pick demo values and label them as working assumptions.
3. **Which demo values to fix now** — unpaid print-job payment window, abandoned-submission inactivity period, and the "one day" interpretation (24 hours vs next calendar day) are all still TBD in the spec. They can stay open until Phase 5 if we prefer.
4. **Who may create staff accounts** — WM07 §7 Q1–Q3 is unresolved (manager, administrator, or both). Our RBAC already works; the matrix just needs the boundary written down.

---

## 7. Governance note

The Notion project property still reads **Solution Design**, and every workflow document carries the same block: "Draft for internal review", "not an approved design baseline", "Internal review does not by itself approve the full design baseline, authorise live payments, production notifications, or production go-live."

The hub page does permit a controlled prototype track inside Solution Design (Sub-stage 2A), with real limits: test data only, sandbox notification recipients only, no live payment processing until the receiving merchant is approved, and no production deployment. Our build should keep staying inside those limits — which it currently does.

Findings F-01 to F-10 all have remediation artefacts but **none is closed and approved**. F-06 (permission matrix) is the one that most directly overlaps what we have already built.
