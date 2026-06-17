import type { Product } from "@/types/inventory";
import type { QuotationLine } from "@/types/quotations";

export const PRICING_MODE_PER_WATT = "per_watt_tiered";
export const PRICING_METHOD_FIXED = "fixed_quantity";
export const PRICING_METHOD_PER_WATT = "per_watt";

export const INSTALLATION_SERVICE_DESCRIPTION =
  "Project Analysis, Engineering Design, System Integration, Commissioning";

export interface WattPriceTier {
  min_watts: number;
  max_watts: number | null;
  rate_per_watt: number;
}

export const DEFAULT_WATT_PRICE_TIERS: WattPriceTier[] = [
  { min_watts: 0, max_watts: 6000, rate_per_watt: 7 },
  { min_watts: 6001, max_watts: 10000, rate_per_watt: 6.5 },
  { min_watts: 10001, max_watts: 20000, rate_per_watt: 6 },
  { min_watts: 20001, max_watts: 40000, rate_per_watt: 5 },
  { min_watts: 40001, max_watts: 50000, rate_per_watt: 5 },
  { min_watts: 50001, max_watts: 100000, rate_per_watt: 4.5 },
  { min_watts: 100001, max_watts: 200000, rate_per_watt: 4 },
  { min_watts: 200001, max_watts: null, rate_per_watt: 3 },
];

export function isPerWattTieredProduct(product: Product): boolean {
  if (product.sku === "ITC-SVC-PERWATT") {
    return true;
  }

  const specs = product.specifications;
  if (specs && typeof specs === "object" && specs.pricing_mode === PRICING_MODE_PER_WATT) {
    return true;
  }

  return product.category?.code === "ITC";
}

export function isSimplePerWattProduct(product: Product): boolean {
  return product.pricing_method === PRICING_METHOD_PER_WATT;
}

export function isPerWattProduct(product: Product): boolean {
  return isPerWattTieredProduct(product) || isSimplePerWattProduct(product);
}

export function isPerWattTieredLine(line: QuotationLine): boolean {
  return line.specifications?.pricing_mode === PRICING_MODE_PER_WATT;
}

export function isSimplePerWattLine(line: QuotationLine): boolean {
  return line.specifications?.pricing_method === PRICING_METHOD_PER_WATT && !isPerWattTieredLine(line);
}

export function coerceTiersInput(raw: unknown): WattPriceTier[] | null {
  if (raw == null || raw === "") {
    return null;
  }

  if (typeof raw === "string") {
    if (raw.includes("[object Object]")) {
      return null;
    }
    try {
      const parsed = JSON.parse(raw) as unknown;
      if (Array.isArray(parsed)) {
        return normalizeTiers(parsed as WattPriceTier[]);
      }
    } catch {
      return null;
    }
    return null;
  }

  if (Array.isArray(raw) && raw.length > 0) {
    return normalizeTiers(raw as WattPriceTier[]);
  }

  return null;
}

export function tiersFromSpecifications(
  specs?: Record<string, unknown> | null
): WattPriceTier[] {
  return coerceTiersInput(specs?.watt_price_tiers) ?? DEFAULT_WATT_PRICE_TIERS;
}

export function tiersFromProduct(product: Product): WattPriceTier[] {
  const specs = product.specifications;
  if (specs && typeof specs === "object" && Array.isArray(specs.watt_price_tiers)) {
    return normalizeTiers(specs.watt_price_tiers as WattPriceTier[]);
  }
  return DEFAULT_WATT_PRICE_TIERS;
}

export function normalizeTiers(raw: WattPriceTier[]): WattPriceTier[] {
  const tiers = raw
    .map((tier) => {
      const maxRaw = tier.max_watts as number | null | undefined | string;
      const maxEmpty = maxRaw === null || maxRaw === undefined || maxRaw === "";

      return {
        min_watts: Number(tier.min_watts ?? 0),
        max_watts: maxEmpty ? null : Number(maxRaw),
        rate_per_watt: Number(tier.rate_per_watt ?? 0),
      };
    })
    .sort((a, b) => a.min_watts - b.min_watts);

  return tiers.length > 0 ? tiers : DEFAULT_WATT_PRICE_TIERS;
}

export function rateForWatts(totalWatts: number, tiers: WattPriceTier[]): number {
  const watts = Math.max(0, totalWatts);

  for (const tier of tiers) {
    if (watts >= tier.min_watts && (tier.max_watts === null || watts <= tier.max_watts)) {
      return tier.rate_per_watt;
    }
  }

  return tiers[tiers.length - 1]?.rate_per_watt ?? 0;
}

function isPanelCapacityLine(line: QuotationLine): boolean {
  if (line.is_optional) return false;
  if (isPerWattTieredLine(line) || isSimplePerWattLine(line)) return false;
  if (line.specifications?._solar_category === "panel") return true;
  if (line.specifications?._panel_wattage != null) return true;
  return false;
}

function panelWattageFromLine(line: QuotationLine): number {
  if (!isPanelCapacityLine(line)) return 0;

  const specs = line.specifications;
  if (!specs) return 0;

  if (specs._panel_wattage != null) {
    return Number(specs._panel_wattage) || 0;
  }

  if (specs.wattage == null) return 0;

  const numeric = String(specs.wattage).replace(/[^0-9.]/g, "");
  return numeric ? Number(numeric) : 0;
}

export function computeSystemWatts(lines: QuotationLine[], capacityKw?: number | null): number {
  let total = 0;

  for (const line of lines) {
    const panelWatts = panelWattageFromLine(line);
    if (panelWatts > 0) {
      total += (line.quantity || 0) * panelWatts;
    }
  }

  if (total > 0) {
    return total;
  }

  if (capacityKw && capacityKw > 0) {
    return capacityKw * 1000;
  }

  return 0;
}

export function computeCapacityKw(lines: QuotationLine[], capacityKw?: number | null): number {
  const watts = computeSystemWatts(lines, capacityKw);
  return watts > 0 ? Math.round((watts / 1000) * 10000) / 10000 : 0;
}

export function applyInstallationPricingToLines(
  lines: QuotationLine[],
  capacityKw?: number | null
): QuotationLine[] {
  const systemWatts = computeSystemWatts(lines, capacityKw);
  const rateForSystem = (tiers: WattPriceTier[]) => rateForWatts(systemWatts, tiers);

  return lines.map((line) => {
    if (isSimplePerWattLine(line) || isSimplePerWattProductByLine(line)) {
      const rate = Number(line.unit_price ?? 0);
      return {
        ...line,
        quantity: systemWatts,
        unit: line.unit ?? "Wp",
        unit_price: rate,
        specifications: {
          ...line.specifications,
          pricing_method: PRICING_METHOD_PER_WATT,
          system_watts: systemWatts,
          rate_per_watt: rate,
        },
      };
    }

    if (!isPerWattTieredLine(line)) {
      return line;
    }

    const tiers = tiersFromSpecifications(line.specifications);
    const rate = rateForSystem(tiers);

    return {
      ...line,
      quantity: systemWatts,
      unit: "W",
      unit_price: rate,
      specifications: {
        ...line.specifications,
        pricing_mode: PRICING_MODE_PER_WATT,
        watt_price_tiers: tiers,
        system_watts: systemWatts,
        rate_per_watt: rate,
        description: INSTALLATION_SERVICE_DESCRIPTION,
      },
    };
  });
}

function isSimplePerWattProductByLine(line: QuotationLine): boolean {
  return line.specifications?.pricing_method === PRICING_METHOD_PER_WATT && !isPerWattTieredLine(line);
}

export function buildSimplePerWattLineFromProduct(
  product: Product,
  lines: QuotationLine[],
  defaultVatRate: number,
  vatEnabled: boolean,
  capacityKw?: number | null
): QuotationLine {
  const systemWatts = computeSystemWatts(lines, capacityKw);
  const rate = product.selling_price ?? 0;
  const specs = enrichPanelLineSpecs(product, productSpecsForLine(product));

  return {
    product_id: product.id,
    description: product.name,
    specifications: {
      ...specs,
      pricing_method: PRICING_METHOD_PER_WATT,
      system_watts: systemWatts,
      rate_per_watt: rate,
    },
    quantity: systemWatts,
    unit: product.unit ?? "Wp",
    unit_price: rate,
    discount_amount: 0,
    vat_rate: vatEnabled ? product.vat_rate ?? defaultVatRate : 0,
    item_type: "product",
  };
}

function productSpecsForLine(product: Product): Record<string, string | number> {
  const specs: Record<string, string | number> = {};
  if (product.brand) specs.brand = product.brand;
  if (product.model) specs.model = product.model;
  if (product.description) specs.description = product.description;
  if (product.specifications && typeof product.specifications === "object") {
    Object.entries(product.specifications).forEach(([k, v]) => {
      if (v != null) specs[k] = String(v);
    });
  }
  return specs;
}

export function buildInstallationLineFromProduct(
  product: Product,
  lines: QuotationLine[],
  defaultVatRate: number,
  vatEnabled: boolean,
  capacityKw?: number | null
): QuotationLine {
  const tiers = tiersFromProduct(product);
  const systemWatts = computeSystemWatts(lines, capacityKw);
  const rate = rateForWatts(systemWatts, tiers);

  return {
    product_id: product.id,
    description: product.name,
    specifications: {
      pricing_mode: PRICING_MODE_PER_WATT,
      watt_price_tiers: tiers,
      system_watts: systemWatts,
      rate_per_watt: rate,
      description: INSTALLATION_SERVICE_DESCRIPTION,
    },
    quantity: systemWatts,
    unit: "W",
    unit_price: rate,
    discount_amount: 0,
    vat_rate: vatEnabled ? product.vat_rate ?? defaultVatRate : 0,
    item_type: "product",
  };
}

export function enrichPanelLineSpecs(
  product: Product,
  specs: Record<string, string | number>
): Record<string, string | number> {
  if (product.category?.solar_category === "panel" && product.wattage) {
    specs._panel_wattage = product.wattage;
    specs._solar_category = "panel";
  }
  return specs;
}

export function formatTierRange(tier: WattPriceTier): string {
  if (tier.max_watts === null) {
    return `${tier.min_watts.toLocaleString()}+ W`;
  }
  return `${tier.min_watts.toLocaleString()} – ${tier.max_watts.toLocaleString()} W`;
}
