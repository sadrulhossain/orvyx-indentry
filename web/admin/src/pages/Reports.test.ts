import { describe, expect, it } from 'vitest'
import { reports } from './Reports'

describe('reports', () => {
  it('offers three reports, gated by their own permissions', () => {
    expect(reports.map((r) => [r.key, r.permission])).toEqual([
      ['sales', 'reports.view'],
      ['commission', 'commission_statement.view'],
      ['receivables', 'commission_statement.view'],
    ])
  })

  it('names the group column after the chosen grouping', () => {
    const [sales, commission] = reports
    expect(sales.labelHeader('buyer')).toBe('Buyer')
    expect(sales.labelHeader('month')).toBe('Month')
    expect(commission.labelHeader('sales_person')).toBe('Sales person')
    expect(commission.labelHeader('principal')).toBe('Principal')
  })

  it('has a money column for every figure and a currency for each row', () => {
    for (const r of reports) {
      expect(r.columns.map((c) => c[0])).toContain('currency')
      expect(r.columns.some((c) => c[2])).toBe(true)
    }
  })
})
