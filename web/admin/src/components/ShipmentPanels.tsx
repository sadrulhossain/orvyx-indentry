import { useMutation, useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { api } from '../api'
import { useBranding } from '../lib/branding'
import { fieldErrors } from '../lib/crud'
import { IconButton } from './IconButton'
import { PrintDialog } from './Print'
import { message } from './PartyPanels'
import { toast } from './Toast'

export interface PackingDoc {
  company: { name: string; address: string | null; phone: string | null; email: string | null; website: string | null }
  header: string | null
  footer: string | null
  doc: {
    title: string
    label: string
    status: string
    date: string
    reference: string | null
    port: string | null
    delivery_note: string | null
    from: string | null
    etd: string | null
    eta: string | null
    weights: { gross: string | null; net: string | null; volume: string | null; packages: number | null }
  }
  party: { role: string; name: string; address: string | null; country: string | null }
  lines: { no: number; code: string | null; description: string; qty: string; unit: string | null; packages: number | null; batch_no: string | null; remark: string | null }[]
}

/** The packing list as it is printed: who and what is in the consignment and how it is packed. It never carries a price. */
export function PackingList({ doc }: { doc: PackingDoc }) {
  const branding = useBranding()
  const d = doc.doc
  const cell = 'border border-black px-2 py-1'
  const weights = [['Gross weight', d.weights.gross], ['Net weight', d.weights.net], ['Volume', d.weights.volume], ['Packages', d.weights.packages]] as const

  return (
    <article className="space-y-4 text-sm">
      <header className="flex items-start justify-between gap-4 border-b border-black pb-2">
        <div>
          <p className="text-lg font-bold">{doc.company.name}</p>
          {doc.company.address && <p className="whitespace-pre-line">{doc.company.address}</p>}
          <p>{[doc.company.phone, doc.company.email, doc.company.website].filter(Boolean).join(' · ')}</p>
        </div>
        {branding?.logo && <img src={branding.logo.url} alt="" className="max-h-16" />}
      </header>
      {doc.header && <p className="whitespace-pre-line">{doc.header}</p>}
      <div className="flex flex-wrap justify-between gap-4">
        <div>
          <h2 className="text-xl font-semibold">
            {d.title} {d.label}
            {d.status === 'cancelled' ? ' (cancelled)' : ''}
          </h2>
          <p>Date: {d.date}</p>
          {d.reference && <p>{d.reference}</p>}
        </div>
        <div className="text-right">
          <p className="text-xs uppercase">{doc.party.role}</p>
          <p className="font-semibold">{doc.party.name}</p>
          {doc.party.address && <p className="whitespace-pre-line">{doc.party.address}</p>}
          {doc.party.country && <p>{doc.party.country}</p>}
        </div>
      </div>
      <dl className="grid grid-cols-2 gap-x-6">
        {([['From', d.from], ['To', d.port], ['Departure', d.etd], ['Arrival', d.eta], ['Carriage', d.delivery_note]] as const)
          .filter(([, v]) => v)
          .map(([label, value]) => (
            <div key={label} className="flex gap-2">
              <dt className="font-semibold">{label}:</dt>
              <dd>{value}</dd>
            </div>
          ))}
      </dl>
      <table className="w-full border-collapse">
        <thead>
          <tr className="bg-gray-100 text-left">
            <th className={cell}>#</th>
            <th className={cell}>Description</th>
            <th className={`${cell} text-right`}>Qty</th>
            <th className={`${cell} text-right`}>Packages</th>
            <th className={cell}>Batch</th>
            <th className={cell}>Remark</th>
          </tr>
        </thead>
        <tbody>
          {doc.lines.map((l) => (
            <tr key={l.no}>
              <td className={cell}>{l.no}</td>
              <td className={cell}>
                {l.code ? `${l.code} · ` : ''}
                {l.description}
              </td>
              <td className={`${cell} text-right`}>
                {Number(l.qty)} {l.unit ?? ''}
              </td>
              <td className={`${cell} text-right`}>{l.packages ?? ''}</td>
              <td className={cell}>{l.batch_no ?? ''}</td>
              <td className={cell}>{l.remark ?? ''}</td>
            </tr>
          ))}
        </tbody>
      </table>
      <dl className="flex flex-wrap gap-x-6">
        {weights
          .filter(([, v]) => v !== null && v !== '')
          .map(([label, value]) => (
            <div key={label} className="flex gap-2">
              <dt className="font-semibold">{label}:</dt>
              <dd>{typeof value === 'string' ? Number(value) : value}</dd>
            </div>
          ))}
      </dl>
      {doc.footer && <p className="whitespace-pre-line border-t border-black pt-2 text-xs">{doc.footer}</p>}
    </article>
  )
}

/** Preview of a shipment's packing list; Print saves it as PDF through the browser. */
export function PackingPrint({ id, open, onClose }: { id: number; open: boolean; onClose: () => void }) {
  const doc = useQuery({ queryKey: ['packing-list', id], enabled: open, queryFn: async () => ((await api.request('GET', `/v1/shipments/${id}/document`)) as { data: PackingDoc }).data })

  return (
    <PrintDialog open={open} title="Packing list" onClose={onClose}>
      {doc.data ? <PackingList doc={doc.data} /> : <p>Loading…</p>}
    </PrintDialog>
  )
}

/** Quantity still open to put in a new shipment on a line: ordered less what has already sailed (the API enforces the real cap, counting planned shipments too). */
export const openQty = (ordered: string | number, shipped: string | number) => Math.max(0, Number(ordered) - Number(shipped))

interface OrderForShipments {
  id: number
  status: string
  lines?: { id: number; description: string; qty: string; qty_shipped: string }[]
  shipments?: { id: number; code: string; status: string; eta: string | null }[]
}

/** The shipments of an order, and a form to plan the next one from what is still open on each line. */
export function ShipmentSection({ order, can, refresh }: { order: OrderForShipments; can: (p: string) => boolean; refresh: () => void }) {
  const navigate = useNavigate()
  const lines = order.lines ?? []
  const [adding, setAdding] = useState(false)
  const [qty, setQty] = useState<Record<number, string>>({})
  const [errors, setErrors] = useState<Record<string, string>>({})
  const canPlan = ['confirmed', 'in_progress'].includes(order.status) && can('shipments.create')
  const create = useMutation({
    mutationFn: () => {
      const picked = lines.map((l) => ({ order_line_id: l.id, qty: qty[l.id] ?? String(openQty(l.qty, l.qty_shipped)) })).filter((l) => Number(l.qty) > 0)

      return api.request('POST', `/v1/orders/${order.id}/shipment`, { body: { lines: picked } }) as Promise<{ data: { id: number } }>
    },
    onSuccess: (r) => {
      toast.success('Shipment planned')
      refresh()
      navigate(`/shipments/${r.data.id}`)
    },
    onError: (e) => {
      setErrors(fieldErrors(e))
      toast.error(message(e, 'Could not plan the shipment'))
    },
  })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Shipments</legend>
      {(order.shipments ?? []).length === 0 && <p className="text-sm text-ink-muted">None yet.</p>}
      <ul>
        {(order.shipments ?? []).map((s) => (
          <li key={s.id}>
            <Link to={`/shipments/${s.id}`} className="underline">
              {s.code}
            </Link>{' '}
            <span className="text-sm text-ink-muted">
              {s.status}
              {s.eta ? ` · arrives ${s.eta}` : ''}
            </span>
          </li>
        ))}
      </ul>
      {canPlan && !adding && <IconButton showText type="button" variant="secondary" icon="plus" label="Plan shipment" onClick={() => setAdding(true)} />}
      {canPlan && adding && (
        <div className="space-y-2">
          <table className="w-full text-left text-sm">
            <thead className="text-ink-muted">
              <tr>
                <th className="pr-2">Line</th>
                <th className="pr-2">Ordered</th>
                <th className="pr-2">Shipped</th>
                <th>In this shipment</th>
              </tr>
            </thead>
            <tbody>
              {lines.map((l, i) => (
                <tr key={l.id}>
                  <td className="pr-2">{l.description}</td>
                  <td className="pr-2">{Number(l.qty)}</td>
                  <td className="pr-2">{Number(l.qty_shipped)}</td>
                  <td>
                    <input className="field w-28" type="number" aria-label={`Quantity of ${l.description} in this shipment`} value={qty[l.id] ?? String(openQty(l.qty, l.qty_shipped))} onChange={(e) => setQty((q) => ({ ...q, [l.id]: e.target.value }))} />
                    {errors[`lines.${i}.qty`] && <p className="text-xs text-danger">{errors[`lines.${i}.qty`]}</p>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {errors.lines && <p className="text-sm text-danger">{errors.lines}</p>}
          <div className="flex gap-2">
            <IconButton showText type="button" variant="primary" icon="save" label="Create shipment" disabled={create.isPending} onClick={() => create.mutate()} />
            <IconButton showText type="button" variant="secondary" icon="x" label="Cancel" onClick={() => setAdding(false)} />
          </div>
        </div>
      )}
    </fieldset>
  )
}

interface ShipmentRow {
  id: number
  code: string
  status: string
  eta: string | null
  order: { code: string } | null
}

/** The shipments of a buyer's orders, newest first; each opens the shipment page. */
export function BuyerShipmentsPanel({ id }: { id: number }) {
  const list = useQuery({ queryKey: ['buyer-shipments', id], queryFn: async () => ((await api.request('GET', `/v1/shipments?buyer_id=${id}&per_page=20`)) as { data: ShipmentRow[] }).data })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Shipments</legend>
      {list.data?.length === 0 && <p className="text-sm text-ink-muted">No shipments yet.</p>}
      <ul>
        {list.data?.map((s) => (
          <li key={s.id}>
            <Link to={`/shipments/${s.id}`} className="underline">
              {s.code}
            </Link>{' '}
            <span className="text-sm text-ink-muted">
              {s.order?.code} · {s.status}
              {s.eta ? ` · arrives ${s.eta}` : ''}
            </span>
          </li>
        ))}
      </ul>
    </fieldset>
  )
}
