import { useState } from 'react'

export interface Datum {
  label: string
  value: number
  /** Shorter text for the axis; `label` is still used in the tooltip and table. */
  short?: string
}

/** The top of the axis: the next 1, 2 or 5 times a power of ten that holds `max`. */
export function niceMax(max: number): number {
  if (max <= 0) return 1
  const power = 10 ** Math.floor(Math.log10(max))
  const step = [1, 2, 5, 10].find((s) => s * power >= max)!

  return step * power
}

const format = (n: number) => n.toLocaleString()

/**
 * One series of non-negative values, from a zero baseline. `columns` for change over time, `bars` (horizontal) for
 * named categories. Hover or focus shows the value; the same numbers are available as a table.
 */
export function BarChart({ title, data, variant = 'columns', valueLabel = 'Value', format: show = format }: { title: string; data: Datum[]; variant?: 'columns' | 'bars'; valueLabel?: string; format?: (value: number) => string }) {
  const [active, setActive] = useState<number | null>(null)
  const peak = Math.max(0, ...data.map((d) => d.value))
  const max = niceMax(peak)
  const percent = (value: number) => `${(Math.max(0, value) / max) * 100}%`
  // At most about seven axis labels, so they never collide.
  const every = Math.max(1, Math.ceil(data.length / 7))
  const hover = (i: number) => ({
    tabIndex: 0,
    'aria-label': `${data[i]!.label}: ${show(data[i]!.value)}`,
    onMouseEnter: () => setActive(i),
    onMouseLeave: () => setActive(null),
    onFocus: () => setActive(i),
    onBlur: () => setActive(null),
  })

  return (
    <figure className="card p-4">
      <figcaption className="mb-3 text-lg font-semibold">{title}</figcaption>
      {data.length === 0 || peak === 0 ? (
        <p className="text-ink-muted">No data for this period.</p>
      ) : variant === 'columns' ? (
        <div className="pl-10">
          <div className="relative h-40">
            {[1, 0.5, 0].map((f) => (
              <div key={f} className="absolute inset-x-0 border-t border-line" style={{ bottom: `${f * 100}%` }}>
                {/* A half step of an odd maximum would print as a fraction of a count. */}
                <span className="absolute right-full -translate-y-1/2 pr-2 text-xs text-ink-muted">{f === 0.5 && max % 2 !== 0 ? '' : show(max * f)}</span>
              </div>
            ))}
            <div className="absolute inset-0 flex items-end gap-0.5">
              {data.map((d, i) => (
                <div key={d.label} className="relative flex h-full flex-1 items-end justify-center" {...hover(i)}>
                  <div className={`w-full max-w-6 rounded-t bg-chart ${active === i ? 'opacity-70' : ''}`} style={{ height: percent(d.value) }} />
                  {active === i && <Tooltip label={d.label} value={show(d.value)} bottom={percent(d.value)} edge={i < data.length / 3 ? 'left' : i > (data.length * 2) / 3 ? 'right' : 'middle'} />}
                </div>
              ))}
            </div>
          </div>
          <div className="mt-1 flex gap-0.5 text-xs text-ink-muted">
            {data.map((d, i) => (
              <span key={d.label} className="min-w-0 flex-1 text-center whitespace-nowrap">
                {i % every === 0 ? (d.short ?? d.label) : ''}
              </span>
            ))}
          </div>
        </div>
      ) : (
        <ul className="space-y-1">
          {data.map((d, i) => (
            <li key={d.label} className="grid grid-cols-[minmax(6rem,30%)_1fr] items-center gap-3" {...hover(i)}>
              <span className="truncate" title={d.label}>
                {d.label}
              </span>
              <span className="flex items-center gap-2">
                <span className="flex-1">
                  <span className={`block h-4 rounded-r bg-chart ${active === i ? 'opacity-70' : ''}`} style={{ width: percent(d.value) }} />
                </span>
                <span className="w-20 text-right text-sm tabular-nums">{show(d.value)}</span>
              </span>
            </li>
          ))}
        </ul>
      )}
      {data.length > 0 && (
        <details className="mt-3 text-sm">
          <summary className="cursor-pointer text-ink-muted">Show as table</summary>
          <table className="mt-2 w-full text-left">
            <thead>
              <tr>
                <th scope="col">Item</th>
                <th scope="col" className="text-right">
                  {valueLabel}
                </th>
              </tr>
            </thead>
            <tbody>
              {data.map((d) => (
                <tr key={d.label} className="border-t border-line">
                  <td>{d.label}</td>
                  <td className="text-right tabular-nums">{show(d.value)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </details>
      )}
    </figure>
  )
}

function Tooltip({ label, value, bottom, edge }: { label: string; value: string; bottom: string; edge: 'left' | 'middle' | 'right' }) {
  const side = { left: 'left-0', middle: 'left-1/2 -translate-x-1/2', right: 'right-0' }[edge]

  return (
    <div role="tooltip" className={`card pointer-events-none absolute z-10 mb-1 px-2 py-1 whitespace-nowrap shadow-md ${side}`} style={{ bottom }}>
      <span className="block text-xs text-ink-muted">{label}</span>
      <span className="font-semibold">{value}</span>
    </div>
  )
}
