import { useEffect, useState } from 'react'
import { IconButton } from './IconButton'

export interface ListFilter {
  /** Query key the API accepts. */
  name: string
  label: string
  options: { value: string; label: string }[]
}

/** Search box (sent after a short pause), one select per filter, and the CSV buttons. */
export function ListToolbar({
  search,
  filters = [],
  values,
  onChange,
  onExport,
  onImport,
  onLabels,
}: {
  search: boolean
  filters?: ListFilter[]
  values: Record<string, string>
  onChange: (name: string, value: string) => void
  onExport?: () => void
  onImport?: () => void
  onLabels?: () => void
}) {
  const [term, setTerm] = useState(values.search ?? '')

  useEffect(() => {
    if (term === (values.search ?? '')) return
    const timer = setTimeout(() => onChange('search', term), 300)

    return () => clearTimeout(timer)
  }, [term, values.search, onChange])

  if (!search && filters.length === 0 && !onExport && !onImport && !onLabels) return null

  return (
    <div className="flex flex-wrap items-center gap-2">
      {search && <input type="search" className="field !w-64" placeholder="Search..." aria-label="Search" value={term} onChange={(e) => setTerm(e.target.value)} />}
      {filters.map((f) => (
        <select key={f.name} className="field !w-auto" aria-label={f.label} value={values[f.name] ?? ''} onChange={(e) => onChange(f.name, e.target.value)}>
          <option value="">{f.label}: all</option>
          {f.options.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </select>
      ))}
      <span className="ml-auto flex gap-2">
        {onLabels && <IconButton showText variant="secondary" icon="printer" label="Print labels" onClick={onLabels} />}
        {onImport && <IconButton showText variant="secondary" icon="upload" label="Import CSV" onClick={onImport} />}
        {onExport && <IconButton showText variant="secondary" icon="download" label="Export CSV" onClick={onExport} />}
      </span>
    </div>
  )
}
