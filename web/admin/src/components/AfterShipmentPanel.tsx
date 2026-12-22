import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../api'
import { fieldErrors } from '../lib/crud'
import { IconButton } from './IconButton'
import { message } from './PartyPanels'
import { toast } from './Toast'

interface Line {
  id: number
  description: string
  qty: string
}
interface Serial {
  id: number
  shipment_line_id: number
  serial_number: string
  installation_status: string
  installed_on: string | null
  site: string | null
  warranty_ends_on: string | null
  warranty_status: string
}
interface Batch {
  id: number
  shipment_line_id: number
  batch_no: string
  qty: string
  expiry_date: string | null
  expired: boolean
}
interface Spare {
  id: number
  serial_record_id: number
  serial_number: string
  item_code: string
  item_name: string
  qty: string
  supplied_on: string
}

const input = 'rounded border border-line bg-surface px-2 py-1 text-sm'
const list = async <T,>(path: string) => ((await api.request('GET', path)) as { data: T[] }).data

/** Serial numbers (with installation and warranty), batches and spares of one shipment; shown once the shipment is booked. */
export function AfterShipmentPanel({ shipmentId, status, lines, can }: { shipmentId: number; status: string; lines: Line[]; can: (permission: string) => boolean }) {
  if (!['booked', 'shipped', 'arrived', 'delivered'].includes(status)) return null

  return (
    <fieldset className="card space-y-4 p-3">
      <legend className="px-1 text-sm font-semibold">After shipment</legend>
      {can('serial_records.view') && <Serials shipmentId={shipmentId} lines={lines} can={can} />}
      {can('shipment_batches.view') && <Batches shipmentId={shipmentId} lines={lines} can={can} />}
      {can('spare_supplies.view') && can('serial_records.view') && <Spares shipmentId={shipmentId} can={can} />}
    </fieldset>
  )
}

function useAdd(key: string[], endpoint: string, fail: string, done: () => void) {
  const client = useQueryClient()
  const [errors, setErrors] = useState<Record<string, string>>({})
  const add = useMutation({
    mutationFn: (body: Record<string, unknown>) => api.request('POST', endpoint, { body }),
    onSuccess: () => {
      setErrors({})
      done()
      void client.invalidateQueries({ queryKey: key })
    },
    onError: (e) => {
      setErrors(fieldErrors(e))
      toast.error(message(e, fail))
    },
  })
  const remove = useMutation({
    mutationFn: (id: number) => api.request('DELETE', `${endpoint}/${id}`),
    onSuccess: () => void client.invalidateQueries({ queryKey: key }),
    onError: (e) => toast.error(message(e, 'Could not delete')),
  })

  return { add, remove, errors }
}

function Serials({ shipmentId, lines, can }: { shipmentId: number; lines: Line[]; can: (p: string) => boolean }) {
  const key = ['serials', String(shipmentId)]
  const rows = useQuery({ queryKey: key, queryFn: () => list<Serial>(`/v1/serial-records?shipment_id=${shipmentId}&per_page=100`) })
  const [lineId, setLineId] = useState('')
  const [serial, setSerial] = useState('')
  const [months, setMonths] = useState('')
  const { add, remove, errors } = useAdd(key, '/v1/serial-records', 'Could not add the serial number', () => setSerial(''))
  const client = useQueryClient()
  const install = useMutation({
    mutationFn: ({ id, body }: { id: number; body: Record<string, unknown> }) => api.request('PATCH', `/v1/serial-records/${id}`, { body }),
    onSuccess: () => void client.invalidateQueries({ queryKey: key }),
    onError: (e) => toast.error(message(e, 'Could not save')),
  })
  const [open, setOpen] = useState<number | null>(null)
  const [form, setForm] = useState({ installation_status: 'installed', installed_on: '', installed_by: '', site: '' })

  return (
    <section className="space-y-2">
      <h3 className="text-sm font-semibold">Serial numbers</h3>
      <table className="w-full text-left text-sm">
        <thead>
          <tr className="text-ink-muted">
            <th>Serial</th>
            <th>Installation</th>
            <th>Warranty</th>
            <th />
          </tr>
        </thead>
        <tbody>
          {(rows.data ?? []).map((r) => (
            <tr key={r.id} className="border-t border-line">
              <td>{r.serial_number}</td>
              <td>{r.installation_status}{r.installed_on ? ` on ${r.installed_on}` : ''}{r.site ? `, ${r.site}` : ''}</td>
              <td>{r.warranty_ends_on ? `until ${r.warranty_ends_on} (${r.warranty_status})` : r.warranty_status.replace('_', ' ')}</td>
              <td className="space-x-1 text-right">
                {can('serial_records.update') && <IconButton icon="pencil" label={`Installation of ${r.serial_number}`} onClick={() => setOpen(open === r.id ? null : r.id)} />}
                {can('serial_records.delete') && <IconButton icon="trash" label={`Delete ${r.serial_number}`} onClick={() => window.confirm(`Delete ${r.serial_number}?`) && remove.mutate(r.id)} />}
              </td>
            </tr>
          ))}
          {rows.data?.length === 0 && (
            <tr>
              <td colSpan={4} className="py-1 text-ink-muted">None recorded.</td>
            </tr>
          )}
        </tbody>
      </table>
      {open !== null && (
        <div className="flex flex-wrap items-end gap-2">
          <select aria-label="Installation status" className={input} value={form.installation_status} onChange={(e) => setForm({ ...form, installation_status: e.target.value })}>
            {['pending', 'installed', 'commissioned'].map((s) => (
              <option key={s} value={s}>{s}</option>
            ))}
          </select>
          <input aria-label="Installed on" type="date" className={input} value={form.installed_on} onChange={(e) => setForm({ ...form, installed_on: e.target.value })} />
          <input aria-label="Installed by" placeholder="Installed by" className={input} value={form.installed_by} onChange={(e) => setForm({ ...form, installed_by: e.target.value })} />
          <input aria-label="Site" placeholder="Site" className={input} value={form.site} onChange={(e) => setForm({ ...form, site: e.target.value })} />
          <IconButton
            showText
            variant="primary"
            icon="save"
            label="Save installation"
            onClick={() => {
              const pending = form.installation_status === 'pending'
              install.mutate({ id: open, body: { installation_status: form.installation_status, installed_on: pending ? null : form.installed_on || null, installed_by: form.installed_by || null, site: form.site || null } }, { onSuccess: () => setOpen(null) })
            }}
          />
        </div>
      )}
      {can('serial_records.create') && (
        <div className="flex flex-wrap items-end gap-2">
          <select aria-label="Line" className={input} value={lineId} onChange={(e) => setLineId(e.target.value)}>
            <option value="">Line…</option>
            {lines.map((l) => (
              <option key={l.id} value={l.id}>{l.description} ({Number(l.qty)})</option>
            ))}
          </select>
          <input aria-label="Serial number" placeholder="Serial number" className={input} value={serial} onChange={(e) => setSerial(e.target.value)} />
          <input aria-label="Warranty months" placeholder="Warranty (months)" type="number" min={0} className={`${input} w-36`} value={months} onChange={(e) => setMonths(e.target.value)} />
          <IconButton
            showText
            variant="secondary"
            icon="plus"
            label="Add serial number"
            disabled={add.isPending || !lineId || !serial}
            onClick={() => add.mutate({ shipment_line_id: Number(lineId), serial_number: serial, ...(months === '' ? {} : { warranty_months: Number(months) }) })}
          />
          {Object.values(errors).map((m) => (
            <p key={m} role="alert" className="text-sm text-danger">{m}</p>
          ))}
        </div>
      )}
    </section>
  )
}

function Batches({ shipmentId, lines, can }: { shipmentId: number; lines: Line[]; can: (p: string) => boolean }) {
  const key = ['batches', String(shipmentId)]
  const rows = useQuery({ queryKey: key, queryFn: () => list<Batch>(`/v1/shipment-batches?shipment_id=${shipmentId}&per_page=100`) })
  const [f, setF] = useState({ line: '', batch_no: '', qty: '', mfg_date: '', expiry_date: '' })
  const { add, remove, errors } = useAdd(key, '/v1/shipment-batches', 'Could not add the batch', () => setF({ line: f.line, batch_no: '', qty: '', mfg_date: '', expiry_date: '' }))

  return (
    <section className="space-y-2">
      <h3 className="text-sm font-semibold">Batches</h3>
      <table className="w-full text-left text-sm">
        <thead>
          <tr className="text-ink-muted">
            <th>Batch</th>
            <th>Qty</th>
            <th>Expires</th>
            <th />
          </tr>
        </thead>
        <tbody>
          {(rows.data ?? []).map((b) => (
            <tr key={b.id} className="border-t border-line">
              <td>{b.batch_no}</td>
              <td>{Number(b.qty)}</td>
              <td>{b.expiry_date ?? ''}{b.expired ? ' (expired)' : ''}</td>
              <td className="text-right">{can('shipment_batches.delete') && <IconButton icon="trash" label={`Delete batch ${b.batch_no}`} onClick={() => window.confirm(`Delete batch ${b.batch_no}?`) && remove.mutate(b.id)} />}</td>
            </tr>
          ))}
          {rows.data?.length === 0 && (
            <tr>
              <td colSpan={4} className="py-1 text-ink-muted">None recorded.</td>
            </tr>
          )}
        </tbody>
      </table>
      {can('shipment_batches.create') && (
        <div className="flex flex-wrap items-end gap-2">
          <select aria-label="Batch line" className={input} value={f.line} onChange={(e) => setF({ ...f, line: e.target.value })}>
            <option value="">Line…</option>
            {lines.map((l) => (
              <option key={l.id} value={l.id}>{l.description} ({Number(l.qty)})</option>
            ))}
          </select>
          <input aria-label="Batch number" placeholder="Batch number" className={input} value={f.batch_no} onChange={(e) => setF({ ...f, batch_no: e.target.value })} />
          <input aria-label="Batch quantity" placeholder="Qty" type="number" min={0} className={`${input} w-24`} value={f.qty} onChange={(e) => setF({ ...f, qty: e.target.value })} />
          <input aria-label="Made on" type="date" className={input} value={f.mfg_date} onChange={(e) => setF({ ...f, mfg_date: e.target.value })} />
          <input aria-label="Expires on" type="date" className={input} value={f.expiry_date} onChange={(e) => setF({ ...f, expiry_date: e.target.value })} />
          <IconButton
            showText
            variant="secondary"
            icon="plus"
            label="Add batch"
            disabled={add.isPending || !f.line || !f.batch_no || !f.qty}
            onClick={() => add.mutate({ shipment_line_id: Number(f.line), batch_no: f.batch_no, qty: f.qty, mfg_date: f.mfg_date || null, expiry_date: f.expiry_date || null })}
          />
          {Object.values(errors).map((m) => (
            <p key={m} role="alert" className="text-sm text-danger">{m}</p>
          ))}
        </div>
      )}
    </section>
  )
}

function Spares({ shipmentId, can }: { shipmentId: number; can: (p: string) => boolean }) {
  const key = ['spares', String(shipmentId)]
  const units = useQuery({ queryKey: ['serials', String(shipmentId)], queryFn: () => list<Serial>(`/v1/serial-records?shipment_id=${shipmentId}&per_page=100`) })
  const items = useQuery({ queryKey: ['spare-items'], enabled: can('spare_supplies.create'), queryFn: () => list<{ id: number; code: string; name: string }>('/v1/items?per_page=100') })
  const rows = useQuery({
    queryKey: [...key, units.data?.map((u) => u.id).join(',')],
    enabled: units.data !== undefined,
    queryFn: async () => (await Promise.all((units.data ?? []).map((u) => list<Spare>(`/v1/spare-supplies?serial_record_id=${u.id}&per_page=100`)))).flat(),
  })
  const [f, setF] = useState({ unit: '', item: '', qty: '', on: '' })
  const { add, remove, errors } = useAdd(key, '/v1/spare-supplies', 'Could not add the spare', () => setF({ ...f, item: '', qty: '' }))

  if (units.data?.length === 0) return null

  return (
    <section className="space-y-2">
      <h3 className="text-sm font-semibold">Spares supplied</h3>
      <ul className="text-sm">
        {(rows.data ?? []).map((s) => (
          <li key={s.id} className="flex items-center justify-between border-t border-line py-1">
            <span>{s.supplied_on}: {s.item_code} {s.item_name} × {Number(s.qty)} for {s.serial_number}</span>
            {can('spare_supplies.delete') && <IconButton icon="trash" label={`Delete spare ${s.item_code}`} onClick={() => window.confirm(`Delete ${s.item_code}?`) && remove.mutate(s.id)} />}
          </li>
        ))}
        {rows.data?.length === 0 && <li className="text-ink-muted">None recorded.</li>}
      </ul>
      {can('spare_supplies.create') && (
        <div className="flex flex-wrap items-end gap-2">
          <select aria-label="Unit" className={input} value={f.unit} onChange={(e) => setF({ ...f, unit: e.target.value })}>
            <option value="">Unit…</option>
            {(units.data ?? []).map((u) => (
              <option key={u.id} value={u.id}>{u.serial_number}</option>
            ))}
          </select>
          <select aria-label="Spare item" className={input} value={f.item} onChange={(e) => setF({ ...f, item: e.target.value })}>
            <option value="">Spare…</option>
            {(items.data ?? []).map((i) => (
              <option key={i.id} value={i.id}>{i.code} {i.name}</option>
            ))}
          </select>
          <input aria-label="Spare quantity" placeholder="Qty" type="number" min={0} className={`${input} w-24`} value={f.qty} onChange={(e) => setF({ ...f, qty: e.target.value })} />
          <input aria-label="Supplied on" type="date" className={input} value={f.on} onChange={(e) => setF({ ...f, on: e.target.value })} />
          <IconButton
            showText
            variant="secondary"
            icon="plus"
            label="Add spare"
            disabled={add.isPending || !f.unit || !f.item || !f.qty || !f.on}
            onClick={() => add.mutate({ serial_record_id: Number(f.unit), item_id: Number(f.item), qty: f.qty, supplied_on: f.on })}
          />
          {Object.values(errors).map((m) => (
            <p key={m} role="alert" className="text-sm text-danger">{m}</p>
          ))}
        </div>
      )}
    </section>
  )
}
