import { type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { useBranding } from '../lib/branding'
import { Modal } from './ConfirmDialog'
import { IconButton } from './IconButton'
import { QrCode } from './QrCode'

/** What goes on paper: while this is mounted, printing the page prints only its children (see styles.css). */
export function Printable({ children }: { children: ReactNode }) {
  return createPortal(<div className="print-root">{children}</div>, document.body)
}

/** A preview on paper-white with a Print button; the same content is what prints. */
export function PrintDialog({ open, title, onClose, children }: { open: boolean; title: string; onClose: () => void; children: ReactNode }) {
  return (
    <Modal open={open} title={title} size="lg" onClose={onClose}>
      <div className="paper max-h-[60vh] overflow-auto rounded-lg border border-line p-4">{children}</div>
      <Printable>{children}</Printable>
      <div className="mt-4 flex justify-end gap-2">
        <IconButton showText variant="secondary" icon="x" label="Close" onClick={onClose} />
        <IconButton showText variant="primary" icon="printer" label="Print" onClick={() => window.print()} />
      </div>
    </Modal>
  )
}

export interface PrintColumn {
  key: string
  header: string
  align?: 'right'
}

/** A one-off document such as a delivery note: letterhead from Settings, facts, a table and signature lines. */
export function PrintDocument({
  title,
  fields = [],
  columns,
  rows,
  signatures = [],
}: {
  title: string
  fields?: [label: string, value: ReactNode][]
  columns: PrintColumn[]
  rows: Record<string, ReactNode>[]
  signatures?: string[]
}) {
  const business = useBranding()

  return (
    <article className="space-y-4">
      <header className="flex items-start justify-between gap-4 border-b border-black pb-2">
        <div>
          <p className="text-lg font-bold">{business?.company_name}</p>
          {business?.address && <p className="whitespace-pre-line">{business.address}</p>}
          {business?.phone && <p>{business.phone}</p>}
        </div>
        {business?.logo && <img src={business.logo.url} alt="" className="max-h-16" />}
      </header>
      <h2 className="text-xl font-semibold">{title}</h2>
      {fields.length > 0 && (
        <dl className="grid grid-cols-2 gap-x-6">
          {fields.map(([label, value]) => (
            <div key={label} className="flex gap-2">
              <dt className="font-semibold">{label}:</dt>
              <dd>{value}</dd>
            </div>
          ))}
        </dl>
      )}
      <table className="w-full border-collapse text-left">
        <thead>
          <tr>
            {columns.map((c) => (
              <th key={c.key} scope="col" className={`border border-black px-2 py-1 ${c.align === 'right' ? 'text-right' : ''}`}>
                {c.header}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row, i) => (
            <tr key={i}>
              {columns.map((c) => (
                <td key={c.key} className={`border border-black px-2 py-1 break-words ${c.align === 'right' ? 'text-right' : ''}`}>
                  {row[c.key]}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
      {signatures.length > 0 && (
        <footer className="flex justify-between gap-8 pt-16">
          {signatures.map((name) => (
            <p key={name} className="flex-1 border-t border-black pt-1 text-center">
              {name}
            </p>
          ))}
        </footer>
      )}
    </article>
  )
}

export interface Label {
  /** Encoded in the QR code. */
  code: string
  title: string
  lines?: string[]
}

/** QR labels in a grid; a label is never split across pages. */
export function LabelSheet({ labels, columns = 3 }: { labels: Label[]; columns?: 1 | 2 | 3 }) {
  const grid = { 1: 'grid-cols-1', 2: 'grid-cols-2', 3: 'grid-cols-3' }[columns]

  return (
    <div className={`grid gap-2 ${grid}`}>
      {labels.map((label) => (
        <div key={label.code} className="print-label flex items-center gap-2 border border-black p-2">
          <QrCode value={label.code} className="size-20 shrink-0" />
          <div className="min-w-0 break-words">
            <p className="font-bold">{label.title}</p>
            {label.lines?.map((line) => (
              <p key={line} className="text-sm">
                {line}
              </p>
            ))}
          </div>
        </div>
      ))}
    </div>
  )
}
