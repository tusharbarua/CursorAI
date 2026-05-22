# Alektra Renewable ERP — System Architecture

## Executive Summary

Alektra Renewable ERP is a **modular monolith** designed for a Solar EPC company in Bangladesh, architected for future **multi-tenant SaaS** conversion without premature complexity. The system separates concerns into bounded contexts while sharing a single PostgreSQL database and unified authentication layer.

## Architectural Principles

| Principle | Decision | Rationale |
|-----------|----------|-----------|
| **Modular monolith** | Single deployable API + SPA | Faster iteration for one company; clear module boundaries enable later extraction to microservices |
| **API-first** | Laravel REST API v1 | Mobile apps, integrations, and SaaS tenants consume the same contract |
| **Repository + Service layers** | Controllers stay thin | Testability, consistent business rules, swap data sources later |
| **Event-driven side effects** | Laravel events + queues | Email, audit logs, notifications decouple from HTTP request cycle |
| **Tenant-ready schema** | `organization_id` on core tables | SaaS migration adds row-level isolation without schema rewrite |
| **Bangladesh compliance** | VAT, BDT, fiscal year | Local tax and reporting built into accounting module |

## High-Level Architecture

```mermaid
flowchart TB
    subgraph clients [Clients]
        Web[Next.js 15 SPA]
        Mobile[Future Mobile]
    end

    subgraph edge [Edge Layer]
        Nginx[Nginx Reverse Proxy]
        CDN[Static Assets]
    end

    subgraph app [Application Layer]
        API[Laravel 12 API]
        Queue[Queue Workers]
        Scheduler[Scheduler]
    end

    subgraph data [Data Layer]
        PG[(PostgreSQL)]
        Redis[(Redis Cache/Queue)]
        S3[S3-Compatible Storage]
    end

    Web --> Nginx
    Nginx --> API
    Nginx --> CDN
    API --> PG
    API --> Redis
    API --> S3
    Queue --> PG
    Queue --> Redis
    Scheduler --> API
```

## Bounded Contexts (Modules)

1. **Core** — Auth, RBAC, organizations, settings, audit
2. **Accounting** — COA, journals, GL, financial statements, bank recon
3. **Sales & CRM** — Leads, quotations, proposals, invoices, pipeline
4. **Inventory** — Warehouses, stock, serials, solar SKU taxonomy
5. **Procurement** — RFQ, PR, PO, GRN, vendor bills
6. **Projects** — Solar EPC lifecycle, milestones, tasks, Gantt/Kanban
7. **Documents** — Versioned file store per project/entity
8. **Solar Tools** — BOM, ROI, cable sizing, production estimates
9. **HR** — Employees, attendance, leave, payroll
10. **Notifications** — Email, in-app, alerts
11. **Reporting** — Aggregated exports (PDF/Excel)

Each module maps to:

```
backend/app/Modules/{ModuleName}/
├── Controllers/Api/V1/
├── Models/
├── Repositories/
├── Services/
├── Requests/
├── Resources/
├── Events/
└── Policies/
```

## Authentication & Authorization

- **Laravel Sanctum** token-based API auth (SPA + mobile friendly)
- **Spatie Laravel Permission** for roles/permissions
- Permissions encoded as `{module}.{resource}.{action}` e.g. `accounting.journal.approve`
- **Financial access** flag on roles restricts P&L, balance sheet, payroll views
- Session metadata: IP, user agent, device fingerprint in `user_sessions`

## API Versioning

```
/api/v1/{module}/{resource}
```

- Consistent JSON envelope: `{ data, meta, links, message }`
- Pagination: cursor + offset (offset default)
- Filters via query string: `filter[status]=active&sort=-created_at`
- Rate limiting: 60/min authenticated, 10/min login

## Multi-Tenancy Path (SaaS)

Phase 1 (current): Single organization `Alektra Renewable`  
Phase 2: `organizations` table + middleware `SetOrganization`  
Phase 3: Subdomain/custom domain per tenant + billing module

All business tables include `organization_id` (nullable default 1) from day one.

## Caching Strategy

| Layer | Technology | TTL |
|-------|------------|-----|
| Permission cache | Redis | 1 hour |
| Dashboard KPIs | Redis | 5 min |
| COA tree | Redis | 24 hours |
| Report queries | Redis | 15 min (invalidated on post) |

## File Storage

- Local disk for development
- **S3-compatible** (AWS/MinIO) production via `league/flysystem-aws-s3-v3`
- Documents stored with hash paths; metadata in `documents` table
- Virus scan hook point in upload service (future)

## Real-Time Notifications

- Laravel Broadcasting + **Redis** + polling fallback in SPA
- `notifications` table for in-app persistence
- Pusher/Ably pluggable later

## Security Controls

- CSRF: Sanctum SPA cookie mode optional; API tokens primary
- SQL injection: Eloquent + parameterized queries only
- XSS: API returns JSON; frontend escapes by default
- Mass assignment: `$fillable` + Form Requests
- File uploads: MIME whitelist, size limits, private buckets
- Audit: `activity_log` (Spatie) + custom `audit_logs` for financial mutations

## Frontend Architecture

```
frontend/src/
├── app/                    # Next.js App Router
├── components/
│   ├── ui/                 # shadcn
│   ├── layout/
│   └── modules/
├── lib/                    # api client, utils
├── hooks/
├── stores/                 # Zustand
├── types/
└── features/               # feature folders per module
```

- **React Query** for server state
- **Zustand** for UI state (sidebar, theme, auth snapshot)
- **TanStack Table** for data grids
- Module-based lazy routes for performance

## Deployment Topology (Docker)

| Service | Image | Purpose |
|---------|-------|---------|
| nginx | nginx:alpine | Reverse proxy, SSL termination |
| frontend | node build → static or standalone | Next.js |
| api | php-fpm 8.3 | Laravel |
| worker | same as api | `queue:work` |
| scheduler | same as api | `schedule:run` |
| postgres | postgres:16 | Primary DB |
| redis | redis:7 | Cache + queue |
| minio | minio | S3 dev |

## Backup Strategy

- PostgreSQL: daily `pg_dump` to S3
- Documents: S3 versioning enabled
- Point-in-time recovery via managed RDS in production

## Technology Decisions Summary

**Why Laravel 12?** Mature ecosystem for accounting workflows, queues, PDF (DomPDF/Snappy), Excel (Maatwebsite), permissions (Spatie), rapid enterprise API development.

**Why Next.js 15?** SSR/SSG for marketing later, App Router, excellent DX with TypeScript, production-grade React deployment.

**Why PostgreSQL?** JSONB for flexible solar project metadata, strong ACID for accounting, excellent indexing for reporting.

**Why modular monolith over microservices now?** One team, one deployment, shared transactions across accounting/inventory/projects — critical for ERP integrity.
