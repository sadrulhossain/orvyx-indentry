import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { AttachmentPanel } from '../components/AttachmentPanel'
import { AfterShipmentPanel } from '../components/AfterShipmentPanel'
import { FormField, type FieldOption } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { message } from '../components/PartyPanels'
import { PackingPrint } from '../components/ShipmentPanels'
import { toast } from '../components/Toast'
import { fieldErrors } from '../lib/crud'

interface ShipmentLine {
  id: number
  order_line_id: number
  description: string
  unit: string | null
  ordered: string
  remaining: string
  qty: string
  packages: number | null
  batch_no: string | null
  remark: string | null
}

interface ShipmentDoc {
  id?: number
  kind: string
  label: string
  reference: string | null
  issued_on: string | null
  required: boolean
  received: boolean
  notes: string | null
}

interface Shipment {
  id: number
  code: string
  status: string
  overdue: boolean
  editable: boolean
  lines_editable: boolean
  order: { id: number; code: string; buyer: string | null } | null
  lines: ShipmentLine[]
  documents: ShipmentDoc[]
  [field: string]: unknown
}

const HEADER = ['mode', 'carrier', 'vessel_or_flight', 'bl_awb_number', 'container_numbers', 'tracking_ref', 'port_of_loading_id', 'port_of_discharge_id', 'etd', 'eta', 'transhipment', 'gross_weight', 'net_weight', 'volume', 'packages_total', 'notes'] as const
const MODES: FieldOption[] = [{ value: 'sea', label: 'Sea' }, { value: 'air', label: 'Air' }, { value: 'road', label: 'Road' }, { value: 'courier', label: 'Courier' }]
const orNull = (v: unknown) => (v === '' || v === undefined ? null : v)

/** The steps a shipment can be moved to by hand, by status (the API enforces the same table). */
export const nextStep: Record<string, { to: string; label: string } | undefined> = {
  planned: { to: 'booked', label: 'Mark booked' },
  booked: { to: 'shipped', label: 'Mark shipped' },
  shipped: { to: 'arrived', label: 'Mark arrived' },
  arrived: { to: 'delivered', label: 'Mark delivered' },
}

/** One consignment: how it travels, what is in it, the papers it needs; move it from planned to delivered, or cancel it. */
export function ShipmentEditorPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const can = useAuth((s) => s.can)
  const [header, setHeader] = useState<Record<string, unknown>>({})
  const [lines, setLines] = useState<ShipmentLine[]>([])
  const [docs, setDocs] = useState<ShipmentDoc[]>([])
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [on, setOn] = useState('')
  const [printing, setPrinting] = useState(false)

  const query = useQuery({ queryKey: ['shipment', id], queryFn: async () => ((await api.request('GET', `/v1/shipments/${id}`)) as { data: Shipment }).data })
  const s = query.data
  const ports = useQuery({ queryKey: ['options', 'ports'], staleTime: 60_000, queryFn: async () => ((await api.request('GET', '/v1/master/ports?all=1')) as { data: { id: number; label?: string; name?: string; code?: string }[] }).data })

  useEffect(() => {
    if (!s) return
    setHeader(Object.fromEntries(HEADER.map((k) => [k, s[k] ?? (k === 'transhipment' ? false : '')])))
    setLines(s.lines)
    setDocs(s.documents)
  }, [s])

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['shipment', id] })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/shipments'] })
    if (s?.order) void queryClient.invalidateQueries({ queryKey: ['order', String(s.order.id)] })
  }
  const fail = (e: unknown, fallback: string) => {
    setErrors(fieldErrors(e))
    toast.error(message(e, fallback))
  }
  const set = (name: string, value: unknown) => setHeader((h) => ({ ...h, [name]: value }))
  const body = () => ({
    ...Object.fromEntries(HEADER.map((k) => [k, k === 'transhipment' ? Boolean(header[k]) : orNull(header[k])])),
    ...(s?.lines_editable ? { lines: lines.filter((l) => Number(l.qty) > 0).map((l) => ({ order_line_id: l.order_line_id, qty: l.qty, packages: orNull(l.packages), batch_no: orNull(l.batch_no), remark: orNull(l.remark) })) } : {}),
    documents: docs.map((d) => ({ id: d.id, kind: d.kind, reference: orNull(d.reference), issued_on: orNull(d.issued_on), required: d.required, received: d.received, notes: orNull(d.notes) })),
  })

  const save = useMutation({
    mutationFn: () => api.request('PATCH', `/v1/shipments/${id}`, { body: body() }),
    onSuccess: () => {
      setErrors({})
      toast.success('Shipment saved')
      refresh()
    },
    onError: (e) => fail(e, 'Could not save the shipment'),
  })
  const move = useMutation({
    mutationFn: (to: string) => api.request('POST', `/v1/shipments/${id}/status`, { body: { status: to, on: on || undefined } }) as Promise<{ meta?: { missing_documents?: string[] } }>,
    onSuccess: (r, to) => {
      setErrors({})
      setOn('')
      const missing = r.meta?.missing_documents ?? []
      toast.success(missing.length > 0 ? `Marked ${to}. Still missing: ${missing.join(', ')}.` : `Marked ${to}`)
      refresh()
    },
    onError: (e) => fail(e, 'That did not work'),
  })
  const cancel = useMutation({
    mutationFn: () => api.request('POST', `/v1/shipments/${id}/cancel`),
    onSuccess: () => {
      toast.success('Shipment cancelled')
      refresh()
    },
    onError: (e) => fail(e, 'Could not cancel the shipment'),
  })
  const remove = useMutation({
    mutationFn: () => api.request('DELETE', `/v1/shipments/${id}`),
    onSuccess: () => {
      toast.success('Shipment deleted')
      void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/shipments'] })
      navigate('/shipments')
    },
    onError: (e) => fail(e, 'Could not delete the shipment'),
  })

  if (query.isLoading || !s) return <p>Loading…</p>

  const step = nextStep[s.status]
  const canMove = step && (step.to === 'booked' ? can('shipments.update') : can('shipments.ship'))
  const portOptions: FieldOption[] = (ports.data ?? []).map((p) => ({ value: p.id, label: p.label ?? ([p.code, p.name].filter(Boolean).join(' ') || String(p.id)) }))
  const field = (name: string, label: string, type?: 'select' | 'date' | 'textarea' | 'number' | 'checkbox', opts?: FieldOption[]) => (
    <FormField label={label} name={name} type={type} options={opts} value={header[name]} error={errors[name]} onChange={(v) => s.editable && set(name, v)} />
  )
  const setLine = (i: number, patch: Partial<ShipmentLine>) => setLines((ls) => ls.map((l, x) => (x === i ? { ...l, ...patch } : l)))
  const setDoc = (i: number, patch: Partial<ShipmentDoc>) => setDocs((ds) => ds.map((d, x) => (x === i ? { ...d, ...patch } : d)))

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-semibold">
          Shipment {s.code} <span className="text-base font-normal text-ink-muted">{s.status}</span>
          {s.overdue && <span className="ml-2 text-base font-normal text-danger">overdue</span>}
        </h1>
        <div className="flex flex-wrap gap-2">
          {s.editable && can('shipments.update') && <IconButton showText variant="primary" icon="save" label="Save" disabled={save.isPending} onClick={() => save.mutate()} />}
          {canMove && step && <IconButton showText variant="secondary" icon="check" label={step.label} disabled={move.isPending} onClick={() => move.mutate(step.to)} />}
          {['planned', 'booked', 'shipped'].includes(s.status) && can('shipments.update') && (
            <IconButton showText variant="secondary" icon="x" label="Cancel shipment" onClick={() => window.confirm(`Cancel ${s.code}?`) && cancel.mutate()} />
          )}
          {['planned', 'cancelled'].includes(s.status) && can('shipments.delete') && <IconButton showText variant="secondary" icon="trash" label="Delete shipment" onClick={() => window.confirm(`Delete ${s.code}?`) && remove.mutate()} />}
          <IconButton showText variant="secondary" icon="printer" label="Packing list" onClick={() => setPrinting(true)} />
          <IconButton showText variant="secondary" icon="chevron-left" label="Back to list" onClick={() => navigate('/shipments')} />
        </div>
      </header>
      {['status', 'lines', 'bl_awb_number', 'transhipment', 'on'].map((k) => errors[k] && <p key={k} role="alert" className="text-danger">{errors[k]}</p>)}
      {s.order && (
        <p className="text-sm text-ink-muted">
          Order{' '}
          <Link to={`/orders/${s.order.id}`} className="underline">
            {s.order.code}
          </Link>{' '}
          · {s.order.buyer}
        </p>
      )}
      {canMove && step && (
        <label className="block max-w-xs space-y-1 text-sm text-ink-muted">
          Date it happened (today when empty)
          <input className="field" type="date" value={on} onChange={(e) => setOn(e.target.value)} />
        </label>
      )}

      <div className="card grid gap-3 p-3 sm:grid-cols-2 lg:grid-cols-3">
        {field('mode', 'Mode', 'select', MODES)}
        {field('carrier', 'Carrier')}
        {field('vessel_or_flight', 'Vessel or flight')}
        {field('bl_awb_number', 'B/L or AWB number')}
        {field('container_numbers', 'Containers')}
        {field('tracking_ref', 'Tracking reference')}
        {field('port_of_loading_id', 'Port of loading', 'select', portOptions)}
        {field('port_of_discharge_id', 'Port of discharge', 'select', portOptions)}
        {field('etd', 'Departure (ETD)', 'date')}
        {field('eta', 'Arrival (ETA)', 'date')}
        {field('gross_weight', 'Gross weight', 'number')}
        {field('net_weight', 'Net weight', 'number')}
        {field('volume', 'Volume', 'number')}
        {field('packages_total', 'Packages', 'number')}
        {field('transhipment', 'Transhipment', 'checkbox')}
      </div>

      <div className="card overflow-x-auto">
        <table className="w-full text-left">
          <thead className="border-b border-line bg-surface-muted text-ink-muted">
            <tr>
              <th className="px-2 py-2">Line</th>
              <th className="px-2 py-2">Ordered</th>
              <th className="px-2 py-2">Open</th>
              <th className="px-2 py-2">Qty</th>
              <th className="px-2 py-2">Packages</th>
              <th className="px-2 py-2">Batch</th>
              <th className="px-2 py-2">Remark</th>
            </tr>
          </thead>
          <tbody>
            {lines.map((l, i) => (
              <tr key={l.id} className="border-b border-line align-top">
                <td className="px-2 py-1">{l.description}</td>
                <td className="px-2 py-1">{Number(l.ordered)} {l.unit ?? ''}</td>
                <td className="px-2 py-1">{Number(l.remaining)}</td>
                <td className="px-2 py-1">
                  <input className="field w-24" type="number" aria-label={`Quantity of ${l.description}`} value={l.qty} disabled={!s.lines_editable} onChange={(e) => setLine(i, { qty: e.target.value })} />
                  {errors[`lines.${i}.qty`] && <p className="text-sm text-danger">{errors[`lines.${i}.qty`]}</p>}
                </td>
                <td className="px-2 py-1">
                  <input className="field w-20" type="number" aria-label={`Packages of ${l.description}`} value={l.packages ?? ''} disabled={!s.lines_editable} onChange={(e) => setLine(i, { packages: e.target.value === '' ? null : Number(e.target.value) })} />
                </td>
                <td className="px-2 py-1">
                  <input className="field w-28" aria-label={`Batch of ${l.description}`} value={l.batch_no ?? ''} disabled={!s.lines_editable} onChange={(e) => setLine(i, { batch_no: e.target.value })} />
                </td>
                <td className="px-2 py-1">
                  <input className="field" aria-label={`Remark on ${l.description}`} value={l.remark ?? ''} disabled={!s.lines_editable} onChange={(e) => setLine(i, { remark: e.target.value })} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {!s.lines_editable && <p className="text-sm text-ink-muted">The lines are fixed once the shipment has sailed.</p>}

      <fieldset className="card space-y-2 p-3">
        <legend className="font-semibold">Papers</legend>
        {docs.map((d, i) => (
          <div key={d.id ?? `${d.kind}-${i}`} className="grid items-center gap-2 sm:grid-cols-[1fr_1fr_auto_auto_auto]">
            <span>{d.label}</span>
            <input className="field" aria-label={`Reference of ${d.label}`} placeholder="Reference" value={d.reference ?? ''} disabled={!s.editable} onChange={(e) => setDoc(i, { reference: e.target.value })} />
            <label className="flex items-center gap-1 text-sm">
              <input type="checkbox" checked={d.required} disabled={!s.editable} onChange={(e) => setDoc(i, { required: e.target.checked })} />
              Required
            </label>
            <label className="flex items-center gap-1 text-sm">
              <input type="checkbox" checked={d.received} disabled={!s.editable} aria-label={`${d.label} received`} onChange={(e) => setDoc(i, { received: e.target.checked })} />
              Received
            </label>
          </div>
        ))}
        <p className="text-sm text-ink-muted">Required papers still missing are listed when you mark the shipment shipped; they do not stop it.</p>
        <AttachmentPanel type="shipment" id={s.id} canEdit={can('shipments.update')} />
      </fieldset>

      <AfterShipmentPanel shipmentId={s.id} status={s.status} lines={s.lines} can={can} />

      <div className="card p-3">{field('notes', 'Notes', 'textarea')}</div>
      {printing && <PackingPrint id={s.id} open onClose={() => setPrinting(false)} />}
    </section>
  )
}
