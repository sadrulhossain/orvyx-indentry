import { cleanup, render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { TradeDocument, type TradeDoc } from './TradeDocument'

vi.mock('../lib/branding', () => ({ useBranding: () => null }))
afterEach(cleanup)

const doc = (over: Partial<TradeDoc['doc']> = {}, bank: TradeDoc['bank'] = { bank: 'Demo Bank', account_name: 'My Company', account_number: '222' }): TradeDoc => ({
  company: { name: 'My Company', address: null, phone: null, email: null, website: null },
  header: null,
  footer: 'Thank you.',
  bank,
  doc: { title: 'Proforma invoice', label: 'PI-0001', status: 'issued', date: '2026-12-21', valid_until: '2027-01-20', reference: 'Your order PO-77', currency: 'USD', decimals: 2, terms: null, payment_term: 'Advance', shipping_term: null, port: null, delivery_note: null, subtotal: '1000.00', discount_amount: '0.00', tax_percent: '0.00', tax_amount: '0.00', total: '1000.00', ...over },
  party: { role: 'Bill to', name: 'Sample Buyer', address: null, country: 'Bangladesh', attention: null },
  lines: [{ no: 1, code: 'I-1', description: 'Goods', qty: '100.000', unit: 'KG', unit_price: '10.0000', discount_percent: '0.00', line_total: '1000.00' }],
})

describe('TradeDocument', () => {
  it('prints the title, the other party, the lines, the total and the bank account', () => {
    const { container } = render(<TradeDocument doc={doc()} />)
    const text = container.textContent ?? ''

    expect(text).toContain('Proforma invoice PI-0001')
    expect(text).toContain('Bill to')
    expect(text).toContain('Sample Buyer')
    expect(text).toContain('I-1 · Goods')
    expect(text).toContain('Total (USD)')
    expect(text).toContain('1,000.00')
    expect(text).toContain('Account 222')
    expect(text).toContain('Thank you.')
  })

  it('shows discount and tax rows only when there are some', () => {
    const { container, rerender } = render(<TradeDocument doc={doc()} />)
    expect(container.textContent).not.toContain('Discount')
    expect(container.textContent).not.toContain('Tax (')

    rerender(<TradeDocument doc={doc({ discount_amount: '50.00', tax_percent: '5.00', tax_amount: '47.50', total: '997.50' })} />)
    expect(container.textContent).toContain('Discount')
    expect(container.textContent).toContain('Tax (5%)')
  })

  it('marks a cancelled document, and leaves out the bank section for a purchase order', () => {
    const { container } = render(<TradeDocument doc={doc({ title: 'Purchase order', label: 'PO-0001', status: 'cancelled', valid_until: null }, null)} />)

    expect(screen.getByRole('heading', { level: 2 }).textContent).toContain('(cancelled)')
    expect(container.textContent).not.toContain('Bank account')
    expect(container.textContent).not.toContain('Valid until')
  })
})
