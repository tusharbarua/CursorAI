# Folder Structure

```
alektra-renewable-erp/
├── docs/                          # Architecture, API, deployment docs
├── database/
│   └── schema.sql                 # PostgreSQL DDL reference
├── docker/
│   ├── docker-compose.yml
│   ├── nginx/
│   ├── php/
│   └── frontend/
├── backend/                       # Laravel 12 API
│   ├── app/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/
│   │   │   ├── Middleware/
│   │   │   ├── Requests/
│   │   │   └── Resources/
│   │   ├── Modules/
│   │   │   ├── Core/
│   │   │   ├── Accounting/
│   │   │   ├── Sales/
│   │   │   ├── Inventory/
│   │   │   ├── Procurement/
│   │   │   ├── Projects/
│   │   │   ├── Documents/
│   │   │   ├── Solar/
│   │   │   ├── HR/
│   │   │   ├── Reporting/
│   │   │   └── Notifications/
│   │   ├── Repositories/
│   │   ├── Providers/
│   │   └── Traits/
│   ├── database/migrations/       # 70 migrations
│   ├── database/seeders/
│   ├── routes/api.php
│   └── config/
└── frontend/                      # Next.js 15 SPA
    └── src/
        ├── app/
        │   ├── (auth)/
        │   └── (dashboard)/
        ├── components/
        │   ├── ui/                # shadcn
        │   └── layout/
        ├── lib/
        ├── stores/
        ├── providers/
        └── types/
```
