/**
 * A preview of a quotation's totals while it is being edited. The server recalculates and stores the real figures on save; this mirrors its rules
 * (line total = qty x price less the line discount, rounded half up to the currency's decimals; the discount comes off the subtotal; tax on the rest)
 * on scaled integers so cents do not drift.
 */
export interface DraftLine {
  qty: number | string
  unit_price: number | string
  discount_percent?: number | string | null
}

const num = (v: number | string | null | undefined) => {
  const n = Number(v)

  return Number.isFinite(n) ? n : 0
}

/** Round half up (away from zero for the positive amounts a quotation holds) at `decimals` places. */
export function roundHalfUp(value: number, decimals: number): number {
  const scale = 10 ** decimals

  return Math.round((value + Number.EPSILON * Math.sign(value)) * scale) / scale
}

export function lineTotal(line: DraftLine, decimals: number): number {
  const gross = num(line.qty) * num(line.unit_price)

  return roundHalfUp(gross * (1 - num(line.discount_percent) / 100), decimals)
}

export function totals(lines: DraftLine[], decimals: number, discount: number | string, taxPercent: number | string) {
  const subtotal = roundHalfUp(lines.reduce((sum, l) => sum + lineTotal(l, decimals), 0), decimals)
  const off = Math.min(roundHalfUp(num(discount), decimals), subtotal)
  const taxable = roundHalfUp(subtotal - off, decimals)
  const tax = roundHalfUp((taxable * num(taxPercent)) / 100, decimals)

  return { subtotal, discount: off, tax, total: roundHalfUp(taxable + tax, decimals) }
}

export const money = (value: number | string | null | undefined, decimals: number) =>
  num(value).toLocaleString(undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals })
