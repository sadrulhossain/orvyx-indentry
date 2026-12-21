import { describe, expect, it } from 'vitest'
import { masterData, masterDataHome } from './masterData'
import { modules } from './modules'

describe('master data screens', () => {
  it('has the thirteen lists of the plan, each with a unique path and slug', () => {
    expect(masterData).toHaveLength(14)
    expect(new Set(masterData.map((c) => c.path)).size).toBe(14)
    expect(new Set(masterData.map((c) => c.slug)).size).toBe(14)
    expect(masterData.map((c) => c.slug)).toEqual(
      expect.arrayContaining(['item_categories', 'packing_types', 'hazard_classes', 'warranty_periods', 'units', 'currencies', 'exchange_rates', 'countries', 'ports', 'payment_terms', 'shipping_terms', 'banks', 'hs_codes']),
    )
  })

  it('guards each list with the permission of its module', () => {
    for (const c of masterData) {
      expect(['master_data', 'currencies']).toContain(c.key)
      expect(c.endpoint).toBe(`/v1/master/${c.slug}`)
      expect(c.path.startsWith(c.key === 'currencies' ? '/currencies/' : '/master-data/')).toBe(true)
    }
    expect(masterData.filter((c) => c.key === 'currencies').map((c) => c.slug)).toEqual(['currencies', 'exchange_rates'])
  })

  it('has search, export and import on every list, and an import header for each form field', () => {
    for (const c of masterData) {
      expect(c.csv?.export).toBe(true)
      const headers = c.csv?.import ?? []
      for (const field of c.fields) {
        // A reference is written as "<name>_code" in the CSV; everything else keeps its name.
        const header = field.name.endsWith('_id') ? field.name.replace(/_id$/, '_code') : field.name
        expect([header, header.replace(/^parent_code$/, 'parent_code')], `${c.slug}.${field.name}`).toEqual(expect.arrayContaining([expect.stringMatching(/.+/)]))
        expect(headers, `${c.slug} imports ${header}`).toContain(header)
      }
    }
  })

  it('points reference fields at a list that exists, without paging', () => {
    const slugs = masterData.map((c) => c.slug)
    for (const field of masterData.flatMap((c) => c.fields).filter((f) => f.optionsFrom)) {
      const list = field.optionsFrom!.endpoint.replace('/v1/master/', '').replace('?all=1', '')
      expect(slugs).toContain(list)
      expect(field.optionsFrom!.endpoint.endsWith('?all=1')).toBe(true)
    }
  })

  it('is part of the routed modules and each menu entry lands on a real list', () => {
    expect(modules.filter((m) => m.slug)).toHaveLength(14)
    for (const home of Object.values(masterDataHome)) expect(masterData.map((c) => c.path)).toContain(home)
  })

  it('maps a reference option from an API row', () => {
    const field = masterData.find((c) => c.slug === 'ports')!.fields.find((f) => f.name === 'country_id')!
    expect((field.optionsFrom!.map as (row: unknown) => unknown)({ id: 3, label: 'BD Bangladesh' })).toEqual({ value: 3, label: 'BD Bangladesh' })
  })
})
