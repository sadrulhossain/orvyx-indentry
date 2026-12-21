import { describe, expect, it } from 'vitest'
import { canAmend, lcMoves } from './OrderPanels'

describe('letter of credit moves', () => {
  it('offers only the steps the API allows from each status', () => {
    expect(lcMoves.received!.map((m) => m.to)).toEqual(['accepted', 'amendment_requested', 'closed'])
    expect(lcMoves.accepted!.map((m) => m.to)).toEqual(['amendment_requested', 'closed'])
    expect(lcMoves.expired!.map((m) => m.to)).toEqual(['closed'])
    expect(lcMoves.closed).toEqual([])
  })

  it('never offers "expired": that is set by date, not by hand', () => {
    for (const moves of Object.values(lcMoves)) expect(moves.map((m) => m.to)).not.toContain('expired')
  })

  it('allows an amendment once the bank has accepted it, or to revive an expired one', () => {
    for (const s of ['accepted', 'amendment_requested', 'amended', 'expired']) expect(canAmend(s)).toBe(true)
    for (const s of ['received', 'closed']) expect(canAmend(s)).toBe(false)
  })
})
