import { describe, expect, it } from 'vitest'
import { blank, payload } from './lib/crud'
import { blanksToNull, getPath, setPath } from './lib/object-path'
import { moveId } from './lib/reorder'
import { modules, permissionOption } from './modules'
import { settingsKeys, settings } from './settingsConfig'
import { settingsPayload } from './pages/Settings'

const byKey = (key: string) => modules.find((m) => m.key === key)!
// Master data lists share a permission key (one module, many lists); they are checked in masterData.test.tsx.
const own = modules.filter((m) => !m.slug)

describe('module configs', () => {
  it('registers every admin module once, with unique keys and paths', () => {
    for (const key of ['users', 'roles', 'menus']) expect(byKey(key)).toBeDefined()
    expect(new Set(own.map((m) => m.key)).size).toBe(own.length)
    expect(new Set(modules.map((m) => m.path)).size).toBe(modules.length)
    expect(modules.map((m) => m.path)).not.toContain(settings.path)
  })

  it('is well formed: v1 endpoints, matching paths, unique field names, a column per header', () => {
    for (const m of own) {
      expect(m.endpoint).toMatch(/^\/v1\//)
      expect(m.path).toBe(`/${m.key.replace(/_/g, '-')}`)
      expect(m.columns.length).toBeGreaterThan(0)
      const names = m.fields.map((f) => f.name)
      expect(new Set(names).size, m.key).toBe(names.length)
      for (const f of m.fields) if (f.bilingual) expect(['text', 'textarea', 'richtext', undefined]).toContain(f.type)
    }
  })

  it('points reorder at <endpoint>/reorder', () => {
    expect(byKey('menus').reorder?.endpoint).toBe(`${byKey('menus').endpoint}/reorder`)
  })

  it('menus: reorder stays within one parent', () => {
    const m = byKey('menus')
    const group = m.reorder!.group!
    expect(group({ id: 1, parent_id: 5 })).toBe(group({ id: 2, parent_id: 5 }))
    expect(group({ id: 3, parent_id: null })).not.toBe(group({ id: 2, parent_id: 5 }))
  })

  it('users: roles come from the API as a checkgroup, password is a password field', () => {
    const u = byKey('users')
    const roles = u.fields.find((f) => f.name === 'roles')!
    expect(roles.type).toBe('checkgroup')
    expect(roles.optionsFrom?.endpoint).toBe('/v1/users/roles')
    expect(u.fields.find((f) => f.name === 'password')?.type).toBe('password')
    expect(blank(u.fields)).toMatchObject({ roles: [], password: '' })
  })

  it('roles: permissions matrix is built from permission names', () => {
    const r = byKey('roles').fields.find((f) => f.name === 'permissions')!
    expect(r.optionsFrom?.endpoint).toBe('/v1/permissions')
    expect(permissionOption('faqs.view')).toEqual({ value: 'faqs.view', label: 'view', group: 'faqs' })
    expect(permissionOption('dashboard.view').group).toBe('dashboard')
  })

  it('payload sends only configured fields, with blanks as null', () => {
    const u = byKey('users')
    expect(payload(u.fields, { name: 'A', email: '', password: '', roles: ['x'], id: 9, extra: 1 })).toEqual({ name: 'A', email: null, password: null, roles: ['x'] })
  })
})

describe('settings config', () => {
  it('has tabs with unique ids and unique field names', () => {
    expect(new Set(settings.tabs.map((t) => t.id)).size).toBe(settings.tabs.length)
    const names = settings.tabs.flatMap((t) => t.fields.map((f) => f.name))
    expect(new Set(names).size).toBe(names.length)
  })

  it('covers every API key and sends only those', () => {
    expect(settingsKeys(settings).sort()).toEqual(
      ['address', 'bank_accounts', 'base_currency', 'company_name', 'currency_symbol', 'date_format', 'doc_footer', 'doc_header', 'email', 'phone', 'second_language', 'website'].sort(),
    )
    const body = settingsPayload(settings, { company_name: 'S', phone: '', updated_at: 'x', bank_accounts: [{ bank: 'B', branch: '' }] })
    expect(body).toMatchObject({ company_name: 'S', phone: null, bank_accounts: [{ bank: 'B', branch: null }] })
    expect(body).not.toHaveProperty('updated_at')
  })

  it('starts with the company name and has a bank account list', () => {
    expect(settings.tabs[0]!.fields[0]).toMatchObject({ name: 'company_name' })
    const banks = settings.tabs.find((t) => t.list)!.list!
    expect(banks.name).toBe('bank_accounts')
    expect(banks.fields.map((f) => f.name)).toEqual(['bank', 'branch', 'account_name', 'account_number', 'swift', 'currency'])
  })
})

describe('helpers', () => {
  it('moveId puts the dragged id at the target position', () => {
    expect(moveId([1, 2, 3, 4], 1, 3)).toEqual([2, 3, 1, 4])
    expect(moveId([1, 2, 3, 4], 4, 1)).toEqual([4, 1, 2, 3])
    const same = [1, 2]
    expect(moveId(same, 1, 1)).toBe(same)
    expect(moveId(same, 1, 9)).toBe(same)
  })

  it('getPath / setPath work on nested objects without mutating', () => {
    const src = { hours: { mon: { open: '09:00' } } }
    expect(getPath(src, 'hours.mon.open')).toBe('09:00')
    expect(getPath(src, 'hours.tue.open')).toBeUndefined()
    const next = setPath(src, 'hours.tue.open', '10:00')
    expect(getPath(next, 'hours.tue.open')).toBe('10:00')
    expect(src).toEqual({ hours: { mon: { open: '09:00' } } })
  })

  it('blanksToNull converts empty strings deeply', () => {
    expect(blanksToNull({ a: '', b: [''], c: { d: '', e: 0, f: false } })).toEqual({ a: null, b: [null], c: { d: null, e: 0, f: false } })
  })
})

describe('users screen', () => {
  const u = byKey('users')
  const row = { id: 1, email: 'a@x.test', status: 'active', is_superadmin: false }

  it('offers suspend to an active user and reactivate to a suspended one, never for a superadmin', () => {
    const labels = (r: Record<string, unknown>) => u.rowActions!.filter((a) => a.show?.({ ...row, ...r } as never) ?? true).map((a) => a.label)

    expect(labels({})).toEqual(['Suspend', 'Sign out everywhere'])
    expect(labels({ status: 'suspended' })).toEqual(['Reactivate', 'Sign out everywhere'])
    expect(labels({ is_superadmin: true })).not.toContain('Suspend')
  })

  it('hides edit and delete for a superadmin row', () => {
    expect(u.rowCanEdit!({ ...row, is_superadmin: true } as never)).toBe(false)
    expect(u.rowCanDelete!({ ...row, is_superadmin: true } as never)).toBe(false)
    expect(u.rowCanEdit!(row as never)).toBe(true)
  })
})

describe('menus screen', () => {
  const m = byKey('menus')

  it('deletes only custom rows', () => {
    expect(m.rowCanDelete!({ id: 1, custom: false } as never)).toBe(false)
    expect(m.rowCanDelete!({ id: 2, custom: true } as never)).toBe(true)
  })

  it('edits path and permission only on create and for custom rows; the group only on create', () => {
    const shown = (row: Record<string, unknown> | null) => m.fields.filter((f) => !f.when || f.when({}, row as never)).map((f) => f.name)

    expect(shown(null)).toEqual(['parent_id', 'title', 'icon', 'active', 'permission_name', 'path'])
    expect(shown({ id: 1, custom: true })).toEqual(['title', 'icon', 'active', 'permission_name', 'path'])
    expect(shown({ id: 2, custom: false })).toEqual(['title', 'icon', 'active'])
  })

  it('offers only groups as parents', () => {
    const filter = m.fields.find((f) => f.name === 'parent_id')!.optionsFrom!.filter!
    expect(filter({ permission_name: null } as never)).toBe(true)
    expect(filter({ permission_name: 'users.view' } as never)).toBe(false)
  })
})

describe('catalogue screens', () => {
  it('registers item templates, items and price lists with their endpoints', () => {
    expect(byKey('item_templates')).toMatchObject({ path: '/item-templates', endpoint: '/v1/item-templates' })
    expect(byKey('items')).toMatchObject({ path: '/items', endpoint: '/v1/items', attachments: 'item' })
    expect(byKey('price_lists')).toMatchObject({ path: '/price-lists', endpoint: '/v1/price-lists' })
    expect(byKey('items').csv?.export).toBe(true)
  })

  it('price lists: only a draft can be edited or deleted, and a principal is asked for on purchase lists only', () => {
    const m = byKey('price_lists')
    expect(m.rowCanEdit!({ id: 1, status: 'draft' })).toBe(true)
    expect(m.rowCanEdit!({ id: 1, status: 'active' })).toBe(false)
    expect(m.rowCanDelete!({ id: 1, status: 'archived' })).toBe(false)

    const principal = m.fields.find((f) => f.name === 'principal_id')!
    expect(principal.when!({ type: 'purchase' }, null)).toBe(true)
    expect(principal.when!({ type: 'sales' }, null)).toBe(false)
  })

  it('price lists: activate shows on drafts, archive on active lists', () => {
    const [activate, archive, duplicate] = byKey('price_lists').rowActions!
    expect(activate!.show!({ id: 1, status: 'draft' })).toBe(true)
    expect(activate!.show!({ id: 1, status: 'active' })).toBe(false)
    expect(archive!.show!({ id: 1, status: 'active' })).toBe(true)
    expect(duplicate!.permission).toBe('price_lists.create')
  })
})

describe('crm screens', () => {
  it('registers leads and activities with their endpoints', () => {
    expect(byKey('leads')).toMatchObject({ path: '/leads', endpoint: '/v1/leads', attachments: 'lead' })
    expect(byKey('activities')).toMatchObject({ path: '/activities', endpoint: '/v1/activities' })
  })

  it('leads: the code and the stage are not form fields (the API sets them)', () => {
    const names = byKey('leads').fields.map((f) => f.name)
    expect(names).not.toContain('code')
    expect(names).not.toContain('stage')
    expect(names).toContain('company_name')
  })

  it('activities: mark done shows on open and overdue rows only', () => {
    const [done] = byKey('activities').rowActions!
    expect(done!.show!({ id: 1, state: 'open' })).toBe(true)
    expect(done!.show!({ id: 1, state: 'overdue' })).toBe(true)
    expect(done!.show!({ id: 1, state: 'done' })).toBe(false)
  })
})

describe('quotations screen', () => {
  it('opens a page instead of the dialog, and only a draft can be deleted', () => {
    const m = byKey('quotations')

    expect(m).toMatchObject({ path: '/quotations', endpoint: '/v1/quotations' })
    expect(m.openPath!('new')).toBe('/quotations/new')
    expect(m.openPath!(7)).toBe('/quotations/7')
    expect(m.rowCanDelete!({ id: 1, status: 'draft' })).toBe(true)
    expect(m.rowCanDelete!({ id: 1, status: 'sent' })).toBe(false)
  })
})

describe('inspections and approval rules screens', () => {
  it('uses the permission module of its key, so the menu and the API agree', () => {
    expect(byKey('inspections')).toMatchObject({ path: '/inspections', endpoint: '/v1/inspections', attachments: 'inspection' })
    expect(byKey('approval_rules')).toMatchObject({ path: '/approval-rules', endpoint: '/v1/approval-rules' })
  })

  it('keeps a completed inspection as a record', () => {
    const m = byKey('inspections')

    expect(m.rowCanDelete!({ id: 1, status: 'planned' })).toBe(true)
    expect(m.rowCanDelete!({ id: 1, status: 'cancelled' })).toBe(true)
    expect(m.rowCanDelete!({ id: 1, status: 'done' })).toBe(false)
  })

  it('offers the three triggers the API accepts', () => {
    const trigger = byKey('approval_rules').fields.find((f) => f.name === 'trigger')

    expect(trigger?.options?.map((o) => o.value)).toEqual(['discount_percent_over', 'margin_percent_under', 'total_over'])
  })
})

describe('orders and their document lists', () => {
  it('opens the order page instead of a dialog, and only a draft can be deleted', () => {
    const m = byKey('orders')

    expect(m).toMatchObject({ path: '/orders', endpoint: '/v1/orders' })
    expect(m.openPath!('new')).toBe('/orders/new')
    expect(m.openPath!(4)).toBe('/orders/4')
    expect(m.rowCanDelete!({ id: 1, status: 'draft' })).toBe(true)
    expect(m.rowCanDelete!({ id: 1, status: 'confirmed' })).toBe(false)
  })

  it('keeps the proforma invoice, purchase order and letter of credit lists read-only (they are made from an order)', () => {
    for (const key of ['proforma_invoices', 'purchase_orders', 'letters_of_credit']) {
      const m = byKey(key)

      expect(m.canCreate).toBe(false)
      expect(m.canDelete).toBe(false)
      expect(m.rowCanEdit!({ id: 1 })).toBe(false)
    }
  })
})

describe('shipments list', () => {
  it('opens the shipment page, is made from an order, and deletes only planned or cancelled ones', () => {
    const m = byKey('shipments')

    expect(m).toMatchObject({ path: '/shipments', endpoint: '/v1/shipments', canCreate: false })
    expect(m.openPath!(7)).toBe('/shipments/7')
    expect(m.rowCanDelete!({ id: 1, status: 'planned' })).toBe(true)
    expect(m.rowCanDelete!({ id: 1, status: 'cancelled' })).toBe(true)
    expect(m.rowCanDelete!({ id: 1, status: 'shipped' })).toBe(false)
  })
})

describe('commission lists', () => {
  it('registers the rules screen and the read-only commission list', () => {
    expect(byKey('commission_rules')).toMatchObject({ path: '/commission-rules', endpoint: '/v1/commission-rules' })
    expect(byKey('commissions')).toMatchObject({ path: '/commissions', endpoint: '/v1/commissions', canCreate: false })
  })
})

describe('commission billing lists', () => {
  it('registers invoices, read-only receipts and vouchers that can be voided', () => {
    expect(byKey('commission_invoices')).toMatchObject({ path: '/commission-invoices', endpoint: '/v1/commission-invoices' })
    expect(byKey('money_receipts')).toMatchObject({ path: '/money-receipts', canCreate: false })
    expect(byKey('payment_vouchers').rowActions?.map((a) => a.permission)).toEqual(['payment_vouchers.void'])
  })

  it('opens an invoice only while it is a draft for deletion, and never for editing in the dialog', () => {
    const m = byKey('commission_invoices')
    expect(m.rowCanEdit!({ id: 1, status: 'draft' })).toBe(false)
    expect(m.rowCanDelete!({ id: 1, status: 'draft' })).toBe(true)
    expect(m.rowCanDelete!({ id: 1, status: 'issued' })).toBe(false)
  })
})
