import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api'
import { IconButton } from '../components/IconButton'

export interface CalendarEvent {
  kind: 'activity' | 'lead_close' | 'expiry' | 'inspection' | 'lc' | 'shipment'
  date: string
  at: string | null
  title: string
  type: string | null
  state: string | null
  link: { type: 'lead' | 'buyer' | 'principal' | 'inspection' | 'order' | 'shipment'; id: number }
  with: string | null
}

const pad = (n: number) => String(n).padStart(2, '0')
const iso = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`

/** The weeks of a month as rows of seven days, Monday first; days outside the month are null. */
export function monthGrid(year: number, month: number): (string | null)[][] {
  const first = new Date(year, month, 1)
  const days = new Date(year, month + 1, 0).getDate()
  const lead = (first.getDay() + 6) % 7
  const cells: (string | null)[] = [...Array<null>(lead).fill(null), ...Array.from({ length: days }, (_, i) => iso(new Date(year, month, i + 1)))]
  while (cells.length % 7) cells.push(null)

  return Array.from({ length: cells.length / 7 }, (_, w) => cells.slice(w * 7, w * 7 + 7))
}

const paths = { lead: '/leads', buyer: '/buyers', principal: '/principals', inspection: '/inspections', order: '/orders', shipment: '/shipments' }
const tone: Record<string, string> = {
  activity: 'bg-primary-100 text-primary-800',
  lead_close: 'bg-surface-muted text-ink',
  expiry: 'bg-danger/10 text-danger',
  inspection: 'bg-warning/10 text-ink',
  lc: 'bg-danger/10 text-danger',
  shipment: 'bg-success/10 text-ink',
}

/** Where an event is shown: its colour class and a short label. Overdue and done activities stand out. */
export function eventStyle(e: CalendarEvent): { className: string; label: string } {
  if (e.kind === 'activity' && e.state === 'overdue') return { className: 'bg-danger/10 text-danger font-semibold', label: `${e.title} (overdue)` }
  if (e.kind === 'activity' && e.state === 'done') return { className: 'bg-surface-muted text-ink-muted line-through', label: e.title }

  return { className: tone[e.kind] ?? '', label: e.title }
}

/** A month view of activities, lead close dates and expiring permissions and files. */
export function CalendarPage() {
  const today = new Date()
  const [cursor, setCursor] = useState({ year: today.getFullYear(), month: today.getMonth() })
  const [person, setPerson] = useState('')
  const weeks = monthGrid(cursor.year, cursor.month)
  const from = iso(new Date(cursor.year, cursor.month, 1))
  const to = iso(new Date(cursor.year, cursor.month + 1, 0))
  const feed = useQuery({
    queryKey: ['calendar', from, to, person],
    queryFn: async () => ((await api.request('GET', '/v1/calendar', { query: { from, to, ...(person ? { sales_person_id: person } : {}) } })) as { data: CalendarEvent[] }).data,
  })
  const people = useQuery({
    queryKey: ['sales-person-options'],
    queryFn: async () => ((await api.request('GET', '/v1/sales-persons?per_page=100')) as { data: { id: number; name: string }[] }).data,
  })
  const byDay = new Map<string, CalendarEvent[]>()
  for (const e of feed.data ?? []) byDay.set(e.date, [...(byDay.get(e.date) ?? []), e])
  const step = (by: number) => setCursor((c) => { const d = new Date(c.year, c.month + by, 1); return { year: d.getFullYear(), month: d.getMonth() } })

  return (
    <section className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-semibold">Calendar</h1>
        <div className="flex items-center gap-2">
          <select className="field" aria-label="Sales person" value={person} onChange={(e) => setPerson(e.target.value)}>
            <option value="">Everyone</option>
            {people.data?.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
          <IconButton type="button" variant="secondary" icon="chevron-left" label="Previous month" onClick={() => step(-1)} />
          <span className="min-w-36 text-center font-semibold">{new Date(cursor.year, cursor.month, 1).toLocaleString(undefined, { month: 'long', year: 'numeric' })}</span>
          <IconButton type="button" variant="secondary" icon="chevron-right" label="Next month" onClick={() => step(1)} />
        </div>
      </div>
      <div className="grid grid-cols-7 gap-px rounded border border-line bg-line text-sm">
        {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => (
          <div key={d} className="bg-surface-muted p-1 text-center font-semibold">
            {d}
          </div>
        ))}
        {weeks.flat().map((day, i) => (
          <div key={i} className="min-h-24 bg-surface p-1">
            {day && (
              <>
                <p className={`text-xs ${day === iso(today) ? 'font-bold text-primary-700' : 'text-ink-muted'}`}>{Number(day.slice(8))}</p>
                <ul className="space-y-0.5">
                  {(byDay.get(day) ?? []).map((e, n) => {
                    const style = eventStyle(e)

                    return (
                      <li key={n}>
                        <Link to={paths[e.link.type]} className={`block truncate rounded px-1 ${style.className}`} title={`${style.label}${e.with ? ` (${e.with})` : ''}`}>
                          {e.at ? `${new Date(e.at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })} ` : ''}
                          {style.label}
                        </Link>
                      </li>
                    )
                  })}
                </ul>
              </>
            )}
          </div>
        ))}
      </div>
    </section>
  )
}
