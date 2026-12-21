import { cleanup, render } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { nextStep } from '../pages/ShipmentEditor'
import { openQty, PackingList, type PackingDoc } from './ShipmentPanels'

vi.mock('../lib/branding', () => ({ useBranding: () => null }))
afterEach(cleanup)

const doc = (weights: PackingDoc['doc']['weights'] = { gross: '120.500', net: null, volume: null, packages: 3 }): PackingDoc => ({
  company: { name: 'My Company', address: null, phone: null, email: null, website: null },
  header: null,
  footer: 'Thank you.',
  doc: { title: 'Packing list', label: 'SH-0001', status: 'booked', date: '2026-12-21', reference: 'Order ORD-1', port: 'Chattogram', delivery_note: 'Sample Lines · MV Sample', from: 'Singapore', etd: '2027-01-01', eta: '2027-01-20', weights },
  party: { role: 'Consignee', name: 'Sample Buyer', address: null, country: 'Bangladesh' },
  lines: [{ no: 1, code: 'I-1', description: 'Goods', qty: '25.000', unit: 'KG', packages: 5, batch_no: 'B-7', remark: null }],
})

describe('PackingList', () => {
  it('prints the consignee, the route, the lines with packages and batch, and the weights', () => {
    const text = render(<PackingList doc={doc()} />).container.textContent ?? ''

    expect(text).toContain('Packing list SH-0001')
    expect(text).toContain('Consignee')
    expect(text).toContain('Sample Buyer')
    expect(text).toContain('From:Singapore')
    expect(text).toContain('I-1 · Goods')
    expect(text).toContain('25 KG')
    expect(text).toContain('B-7')
    expect(text).toContain('Gross weight:120.5')
    expect(text).toContain('Packages:3')
    expect(text).toContain('Thank you.')
  })

  it('never shows a price, an amount or a bank account', () => {
    const text = render(<PackingList doc={doc()} />).container.textContent ?? ''

    expect(text).not.toMatch(/price|amount|total|bank/i)
  })

  it('leaves out weights that were not entered', () => {
    const text = render(<PackingList doc={doc({ gross: null, net: null, volume: null, packages: null })} />).container.textContent ?? ''

    expect(text).not.toContain('Gross weight')
    expect(text).not.toContain('Packages:')
  })
})

describe('shipment helpers', () => {
  it('suggests what is still open on a line, never below zero', () => {
    expect(openQty('100.000', '40.000')).toBe(60)
    expect(openQty('100', '100')).toBe(0)
    expect(openQty('100', '105')).toBe(0)
  })

  it('walks planned to delivered one step at a time, and stops there', () => {
    expect(nextStep.planned?.to).toBe('booked')
    expect(nextStep.booked?.to).toBe('shipped')
    expect(nextStep.shipped?.to).toBe('arrived')
    expect(nextStep.arrived?.to).toBe('delivered')
    expect(nextStep.delivered).toBeUndefined()
    expect(nextStep.cancelled).toBeUndefined()
  })
})
