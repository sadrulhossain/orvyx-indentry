import { describe, expect, it } from 'vitest'
import { eventStyle, monthGrid, type CalendarEvent } from './Calendar'

const event = (over: Partial<CalendarEvent>): CalendarEvent => ({ kind: 'activity', date: '2026-12-21', at: null, title: 'Call', type: 'call', state: 'open', link: { type: 'lead', id: 1 }, with: null, ...over })

describe('calendar', () => {
  it('lays a month out in weeks of seven, Monday first, padded with empty days', () => {
    const weeks = monthGrid(2026, 11) // December 2026 starts on a Tuesday

    expect(weeks.every((w) => w.length === 7)).toBe(true)
    expect(weeks[0]).toEqual([null, '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06'])
    expect(weeks.flat().filter(Boolean)).toHaveLength(31)
    expect(weeks.at(-1)!.filter(Boolean).at(-1)).toBe('2026-12-31')
  })

  it('starts a month that begins on Monday with no padding', () => {
    expect(monthGrid(2026, 5)[0]![0]).toBe('2026-06-01')
  })

  it('marks overdue activities and strikes done ones', () => {
    expect(eventStyle(event({ state: 'overdue' })).label).toBe('Call (overdue)')
    expect(eventStyle(event({ state: 'overdue' })).className).toContain('text-danger')
    expect(eventStyle(event({ state: 'done' })).className).toContain('line-through')
    expect(eventStyle(event({ kind: 'expiry', state: null })).className).toContain('text-danger')
  })
})
