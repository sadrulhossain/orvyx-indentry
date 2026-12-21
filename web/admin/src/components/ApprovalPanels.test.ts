import { describe, expect, it } from 'vitest'
import { checklistBody } from './ApprovalPanels'
import { canDecide } from '../pages/Approvals'

describe('checklistBody', () => {
  it('drops empty rows and sends empty quantities as null', () => {
    const body = checklistBody([
      { description: 'Drums', qty_inspected: '100', qty_accepted: '', qty_rejected: ' ', remark: '' },
      { description: '  ', qty_inspected: '5', qty_accepted: '', qty_rejected: '', remark: '' },
    ])

    expect(body).toEqual([{ description: 'Drums', qty_inspected: '100', qty_accepted: null, qty_rejected: null, remark: null }])
  })
})

describe('canDecide', () => {
  const can = (p: string) => p === 'approvals.decide'
  const pending = { status: 'pending', requested_by: 7 }

  it('lets a decider answer someone else’s pending request', () => {
    expect(canDecide(pending, 8, can, false)).toBe(true)
  })

  it('refuses your own request, a settled one, and someone without the permission', () => {
    expect(canDecide(pending, 7, can, false)).toBe(false)
    expect(canDecide({ ...pending, status: 'approved' }, 8, can, false)).toBe(false)
    expect(canDecide(pending, 8, () => false, false)).toBe(false)
  })

  it('makes the superadmin the one exception to the own-request rule', () => {
    expect(canDecide(pending, 7, can, true)).toBe(true)
  })
})
