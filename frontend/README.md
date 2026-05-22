# Alektra Renewable ERP — Frontend

Next.js 15 frontend for Alektra Renewable solar EPC operations in Bangladesh.

## Stack

- Next.js 15 (App Router)
- React 19, TypeScript
- Tailwind CSS + shadcn/ui (slate/emerald brand)
- TanStack Query, Zustand, Axios
- Recharts, react-hook-form + Zod
- next-themes (dark/light)

## Setup

```bash
cd frontend
cp .env.example .env.local
npm install
npm run dev
```

Open [http://localhost:3000](http://localhost:3000).

Set `NEXT_PUBLIC_API_URL` to your Laravel API base (e.g. `http://localhost:8000/api/v1`).

## Modules

Dashboard, Accounting, Sales, Inventory, Procurement, Projects, Documents, Solar Tools, HR, Reports, Settings — each with placeholder pages ready for API integration.
