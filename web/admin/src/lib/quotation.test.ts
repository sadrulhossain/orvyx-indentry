import { describe, expect, it } from 'vitest'
import { lineTotal, money, roundHalfUp, totals } from './quotation'

describe('quotation preview arithmetic', () => {
  it('rounds half up at the currency decimals', () => {
    expect(roundHalfUp(59.985, 2)).toBe(59.99)
    expect(roundHalfUp(100.5, 0)).toBe(101)
    expect(roundHalfUp(1.005, 2)).toBe(1.01)
  })

  it('takes the line discount off qty x price', () => {
    expect(lineTotal({ qty: 200, unit_price: 3.9, discount_percent: 5 }, 2)).toBe(741)
    expect(lineTotal({ qty: '3', unit_price: '19.995' }, 2)).toBe(59.99)
    expect(lineTotal({ qty: 'x', unit_price: 5 }, 2)).toBe(0)
  })

  it('matches the server: subtotal, discount off the subtotal, tax on the rest', () => {
    const lines = [{ qty: 500, unit_price: 3.2 }, { qty: 200, unit_price: 3.9, discount_percent: 5 }]

    expect(totals(lines, 2, 41, 5)).toEqual({ subtotal: 2341, discount: 41, tax: 115, total: 2415 })
    expect(totals(lines, 2, 99999, 0).total).toBe(0) // a discount never goes below zero
    expect(totals([], 2, 0, 0)).toEqual({ subtotal: 0, discount: 0, tax: 0, total: 0 })
  })

  it('formats money with the currency decimals', () => {
    expect(money('2415', 2)).toMatch(/2.?415\.00|2.?415,00/)
    expect(money(null, 0)).toBe('0')
  })
})
