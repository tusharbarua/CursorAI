export function calculateInstalledDcCapacityWp(moduleSizeWp: number, moduleCount: number): number {
  return Math.round(moduleSizeWp * moduleCount * 10000) / 10000;
}

export function calculateTotalAcCapacityKw(inverterKw: number, inverterCount: number): number {
  return Math.round(inverterKw * inverterCount * 10000) / 10000;
}

export function formatDcCapacityKwp(installedWp: number): string {
  return `${(installedWp / 1000).toFixed(2)} kWp`;
}

export function formatAcCapacityKw(totalKw: number): string {
  return `${totalKw.toFixed(2)} kW`;
}
