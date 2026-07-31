/**
 * Action-level permissions aligned with backend config/route_permissions.php
 */
export const ACTION_PERMISSIONS = {
  invoice: {
    post: { permission: "sales.invoices.approve", requireFinancial: true },
    payment: { permission: "sales.invoices.create", requireFinancial: true },
    reverse: { permission: "sales.invoices.approve", requireFinancial: true },
    cancel: { permission: "sales.invoices.cancel", requireFinancial: true },
    update: { permission: "sales.invoices.update", requireFinancial: true },
    create: { permission: "sales.invoices.create", requireFinancial: true },
    email: { permission: "sales.invoices.create", requireFinancial: true },
    revision: { permission: "sales.invoices.create", requireFinancial: true },
  },
  quotation: {
    approve: { permission: "sales.quotations.approve" },
    reject: { permission: "sales.quotations.reject" },
    submit: { permission: "sales.quotations.create" },
    update: { permission: "sales.quotations.update" },
    create: { permission: "sales.quotations.create" },
    convert: { permission: "sales.quotations.create" },
    outcome: { permission: "sales.quotations.update" },
    archive: { permission: "sales.quotations.delete" },
    email: { permission: "sales.quotations.create" },
  },
  purchaseOrder: {
    approve: { permission: "procurement.purchase-orders.approve" },
    reject: { permission: "procurement.purchase-orders.reject" },
    submit: { permission: "procurement.purchase-orders.create" },
    update: { permission: "procurement.purchase-orders.update" },
    grnPost: { permission: "procurement.purchase-orders.approve" },
    vendorBill: { permission: "procurement.vendor-bills.create", requireFinancial: true },
    vendorPay: { permission: "procurement.vendor-bills.create", requireFinancial: true },
    send: { permission: "procurement.purchase-orders.update" },
  },
  document: {
    upload: { permission: "projects.documents.create" },
    delete: { permission: "projects.documents.delete" },
    archive: { permission: "projects.documents.delete" },
    bundle: { permission: "projects.documents.create" },
    bundleDownload: { permission: "projects.documents.create" },
    restore: { permission: "projects.documents.update" },
  },
  accounting: {
    journalCreate: { permission: "accounting.journal-entries.create", requireFinancial: true },
    journalUpdate: { permission: "accounting.journal-entries.update", requireFinancial: true },
    journalPost: { permission: "accounting.journal-entries.approve", requireFinancial: true },
    journalReverse: { permission: "accounting.journal-entries.approve", requireFinancial: true },
    coaCreate: { permission: "accounting.chart-of-accounts.create", requireFinancial: true },
    reportExport: { permission: "accounting.reports.export", requireFinancial: true },
    mappingUpdate: { permission: "accounting.account-mappings.update", requireFinancial: true },
    taxCreate: { permission: "accounting.tax-codes.create", requireFinancial: true },
    bankCreate: { permission: "accounting.bank-accounts.create", requireFinancial: true },
    bankUpdate: { permission: "accounting.bank-accounts.update", requireFinancial: true },
    bankReopenReconciliation: { permission: "accounting.bank-reconciliations.reopen", requireFinancial: true },
    receiptCreate: { permission: "accounting.receipts.create", requireFinancial: true },
    receiptView: { permission: "accounting.receipts.view", requireFinancial: true },
    advanceAllocate: { permission: "accounting.receipts.create", requireFinancial: true },
    receiptReverse: { permission: "accounting.receipts.approve", requireFinancial: true },
  },
  customer: {
    create: { permission: "sales.customers.create" },
    update: { permission: "sales.customers.update" },
    delete: { permission: "sales.customers.delete" },
    export: { permission: "sales.customers.export" },
  },
  deliveryChallan: {
    create: { permission: "sales.delivery-challans.create" },
    dispatch: { permission: "sales.delivery-challans.update" },
    deliver: { permission: "sales.delivery-challans.update" },
  },
  inventory: {
    stockMovement: { permission: "inventory.stock-movements.create" },
    stockAdjust: { permission: "inventory.stock-movements.create" },
    warehouseCreate: { permission: "inventory.warehouses.create" },
    warehouseUpdate: { permission: "inventory.warehouses.update" },
    warehouseDelete: { permission: "inventory.warehouses.delete" },
    productCreate: { permission: "inventory.products.create" },
    productUpdate: { permission: "inventory.products.update" },
    productManage: { permission: "inventory.products.manage" },
    productDelete: { permission: "inventory.products.delete" },
  },
  project: {
    advanceStage: { permission: "projects.projects.update" },
    approveStage: { permission: "projects.projects.approve" },
    bomManage: { permission: "projects.project-boms.update" },
    bomApprove: { permission: "projects.project-boms.approve" },
    bomCosting: { permission: "projects.project-boms.view", requireFinancial: true },
    bomReserve: { permission: "projects.project-boms.update" },
    complete: { permission: "projects.projects.approve" },
  },
  certificate: {
    create: { permission: "projects.installation-certificates.create" },
    update: { permission: "projects.installation-certificates.update" },
    delete: { permission: "projects.installation-certificates.delete" },
    pdf: { permission: "projects.installation-certificates.view" },
  },
  projectExpense: {
    view: { permission: "projects.project-expenses.view" },
    create: { permission: "projects.project-expenses.create" },
    update: { permission: "projects.project-expenses.update" },
    delete: { permission: "projects.project-expenses.delete" },
    approve: { permission: "projects.project-expenses.approve" },
    reject: { permission: "projects.project-expenses.reject" },
    export: { permission: "projects.project-expenses.export" },
    pdf: { permission: "projects.project-expenses.view" },
  },
  dailyConveyance: {
    view: { permission: "reporting.daily-conveyance.view" },
    create: { permission: "reporting.daily-conveyance.create" },
    update: { permission: "reporting.daily-conveyance.update" },
    delete: { permission: "reporting.daily-conveyance.delete" },
    approve: { permission: "reporting.daily-conveyance.approve" },
    reject: { permission: "reporting.daily-conveyance.reject" },
    export: { permission: "reporting.daily-conveyance.export" },
  },
  supplierQuotation: {
    select: { permission: "procurement.purchase-orders.update" },
    createPo: { permission: "procurement.purchase-orders.create" },
  },
  settings: {
    organization: { permission: "core.settings.update" },
    financial: { permission: "core.settings.update", requireFinancial: true },
    quotationTemplate: { permission: "sales.quotations.update" },
    quotationLogo: { permission: "sales.quotations.update" },
  },
  creditNote: {
    create: { permission: "sales.invoices.create", requireFinancial: true },
    approve: { permission: "sales.invoices.approve", requireFinancial: true },
    reverse: { permission: "sales.invoices.approve", requireFinancial: true },
  },
  employee: {
    create: { permission: "hr.employees.create" },
    update: { permission: "hr.employees.update" },
    delete: { permission: "hr.employees.delete" },
  },
  leave: {
    create: { permission: "hr.leave-requests.create" },
    approve: { permission: "hr.leave-requests.approve" },
    reject: { permission: "hr.leave-requests.reject" },
  },
  payroll: {
    create: { permission: "hr.payroll-periods.create", requireFinancial: true },
    run: { permission: "hr.payroll-runs.create", requireFinancial: true },
    approve: { permission: "hr.payroll-periods.approve", requireFinancial: true },
  },
  attendance: {
    create: { permission: "hr.attendances.create" },
  },
  department: {
    create: { permission: "hr.departments.create" },
    update: { permission: "hr.departments.update" },
    delete: { permission: "hr.departments.delete" },
  },
  designation: {
    create: { permission: "hr.designations.create" },
    update: { permission: "hr.designations.update" },
    delete: { permission: "hr.designations.delete" },
  },
  shift: {
    create: { permission: "hr.shifts.create" },
    update: { permission: "hr.shifts.update" },
    delete: { permission: "hr.shifts.delete" },
  },
  appraisal: {
    create: { permission: "hr.appraisal-cycles.create" },
    update: { permission: "hr.appraisal-cycles.update" },
    delete: { permission: "hr.appraisal-cycles.delete" },
  },
} as const;

export type ActionPermissionSpec = {
  permission: string;
  requireFinancial?: boolean;
};

export function getActionPermission(
  spec: ActionPermissionSpec
): { permission: string; requireFinancial: boolean } {
  return {
    permission: spec.permission,
    requireFinancial: Boolean(spec.requireFinancial),
  };
}
