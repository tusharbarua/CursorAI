# Accounting receipts / advances — permission deploy notes

## Narrowest safe production step

Prefer **only**:

```bash
php artisan db:seed --class=RolePermissionMasterSeeder --force
```

This calls `RolePermissionMaster::ensure()`, which:

- Creates missing permissions/roles
- Uses `syncPermissions()` **only** when a role currently has **zero** permissions
- Otherwise grants accounting receipt permissions **additively** via `givePermissionTo` (never wipes customized Super Admin / Accounts matrices)

## When to use ProductionMasterDataSeeder

`ProductionMasterDataSeeder` also runs:

1. `ProductCategoryMasterSeeder`
2. `InstallationCommissioningMasterSeeder`
3. `RolePermissionMasterSeeder`
4. `QuotationTemplateMasterSeeder`
5. `QuotationTermsMasterSeeder`
6. `ChartOfAccountsMasterSeeder`

Use the full seeder only when those masters are also required on the target org. Nested seeders are designed to be idempotent / non-destructive (firstOrCreate / additive grants).

## Never

- Do **not** run legacy `RolePermissionSeeder` in production (full sync wipe risk).
- Do **not** call `syncPermissions()` on roles that already have a customized matrix.

## Receipt reverse permission

Reversal routes require `accounting.receipts.approve` (Accounts, Director, Super Admin via additive grants).

## Production UI procedure — Diamond Probashi Tower (Scenario A)

Documented validation example only. Receipt date: **2026-07-28**. Do not invent “today”.

**Preconditions (read-only check; do not create FY in production from this doc):**

- Bangladesh FY convention Jul–Jun: date `2026-07-28` falls in **FY 2026–2027** (`2026-07-01` → `2027-06-30`).
- Production must already have an **active** financial year covering that date and an **open** July 2026 fiscal period before posting.
- Verify (SELECT only):

```bash
docker compose -f compose.dokploy.yml exec api php artisan accounting:diagnose-financial-years --organization=1 --date=2026-07-28
```

Expect: covered by ACTIVE year = yes; Period for date = July 2026 (or equivalent) status=open; Posting readiness = OK.

**Confirm mapping:** Accounting → Settings: Customer Advances mapped (no hardcoded account IDs).

**Scenario A — advance before invoice post (BDT 1,000,000 against invoice 1,528,000):**

1. `/accounting/receipts/new` → Customer = Diamond Probashi Tower → type **Customer advance** → amount **1,000,000** → receipt/payment date **2026-07-28** → bank/cash → Submit
2. Journal: **Dr Bank/Cash / Cr Customer Advances**
3. Create & **Post** invoice **1,528,000** (invoice total unchanged by the advance; use a posting date covered by the same active FY/open period)
4. `/accounting/advances` → Apply **1,000,000** to that invoice
5. Journal: **Dr Customer Advances / Cr AR** (no second bank debit)
6. Invoice final state: paid **1,000,000**, balance **528,000**, status partial / payment_status partially_paid

**Scenario B (cash after posted invoice)** — for contrast only:

1. Posted invoice with open balance
2. Record Receipt → **Invoice payment** (or invoice detail → Receive payment)
3. Journal: **Dr Bank / Cr AR**

## Deploy after merge (Dokploy / compose)

From the `api` container (or release shell with production env). Never run legacy `RolePermissionSeeder`.

```bash
docker compose -f compose.dokploy.yml exec api php artisan migrate --force --no-interaction
docker compose -f compose.dokploy.yml exec api php artisan db:seed --class=RolePermissionMasterSeeder --force --no-interaction
docker compose -f compose.dokploy.yml exec api php artisan permission:cache-reset --no-interaction
docker compose -f compose.dokploy.yml exec api php artisan optimize:clear --no-interaction
docker compose -f compose.dokploy.yml restart worker
```

If `permission:cache-reset` is unavailable on an older image, fall back to `php artisan cache:forget spatie.permission.cache` (same pattern as `backend/docker/entrypoint.sh`).
