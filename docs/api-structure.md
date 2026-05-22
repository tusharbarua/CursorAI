# API Structure (v1)

Base URL: `/api/v1`

## Authentication

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | /auth/login | Login, returns token |
| POST | /auth/logout | Revoke token |
| GET | /auth/me | Current user + permissions |
| POST | /auth/refresh | Refresh token |
| PUT | /auth/password | Change password |

## Core

| Resource | Endpoints |
|----------|-----------|
| users | CRUD + assign roles |
| roles | CRUD permissions |
| settings | GET/PUT bulk |
| financial-years | CRUD, set active |
| audit-logs | index, show |
| notifications | index, mark read |

## Accounting

| Resource | Endpoints |
|----------|-----------|
| chart-of-accounts | tree, CRUD |
| journal-entries | CRUD, post, reverse |
| reports/trial-balance | GET |
| reports/profit-loss | GET |
| reports/balance-sheet | GET |
| reports/cash-flow | GET |
| reports/ledger | GET ?account_id |
| reports/aging | GET ?type=customer\|supplier |
| bank-accounts | CRUD |
| bank-reconciliations | CRUD, reconcile |
| fiscal-periods | CRUD, close |

## Sales & CRM

| Resource | Endpoints |
|----------|-----------|
| customers | CRUD, ledger |
| leads | CRUD, convert, follow-ups |
| quotations | CRUD, PDF, approve |
| proposals | CRUD, PDF |
| sales-orders | CRUD |
| invoices | CRUD, PDF, email, payments |
| delivery-challans | CRUD, PDF |
| site-surveys | CRUD |

## Inventory

| Resource | Endpoints |
|----------|-----------|
| warehouses | CRUD |
| products | CRUD, barcode |
| stock-levels | index, alerts |
| stock-movements | index, adjust |
| stock-transfers | CRUD, complete |
| serials | lookup by serial |

## Procurement

| Resource | Endpoints |
|----------|-----------|
| suppliers | CRUD, ledger |
| purchase-requests | CRUD, submit, approve |
| rfqs | CRUD, responses |
| purchase-orders | CRUD, PDF |
| goods-received-notes | CRUD |
| vendor-bills | CRUD, payments |

## Projects

| Resource | Endpoints |
|----------|-----------|
| projects | CRUD, timeline, kanban |
| project-tasks | CRUD |
| project-milestones | CRUD |
| net-metering | CRUD status |
| site-visits | CRUD |

## Solar Tools

| Resource | Endpoints |
|----------|-----------|
| bom-templates | CRUD |
| project-boms | CRUD, calculate |
| calculators/roi | POST |
| calculators/cable-sizing | POST |
| calculators/production | POST |

## HR

| Resource | Endpoints |
|----------|-----------|
| employees | CRUD |
| attendances | CRUD, bulk |
| leave-requests | CRUD, approve |
| payroll-runs | CRUD, process |
| expense-claims | CRUD, approve |

## Documents

| Resource | Endpoints |
|----------|-----------|
| document-folders | CRUD tree |
| documents | upload, download, versions |
| documents/search | GET q, tags |

## Dashboard

| Endpoint | Description |
|----------|-------------|
| GET /dashboard/overview | All KPI widgets |
| GET /dashboard/charts/revenue | Monthly revenue |
| GET /dashboard/charts/cash-flow | Cash flow |
| GET /dashboard/activity | Team activity feed |

## Response Format

```json
{
  "success": true,
  "message": "OK",
  "data": {},
  "meta": {
    "current_page": 1,
    "per_page": 25,
    "total": 100
  },
  "links": {}
}
```

## Error Format

```json
{
  "success": false,
  "message": "Validation failed",
  "errors": {
    "field": ["message"]
  }
}
```
