import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api'
import { fieldErrors } from '../lib/crud'
import { money } from '../lib/quotation'
import { AttachmentPanel } from './AttachmentPanel'
import { IconButton } from './IconButton'
import { FormField, message } from './PartyPanels'
import { toast } from './Toast'
import { TradePrint } from './TradeDocument'

export interface OrderDetail {
  id: number
  status: string
  principal_id: number | null
  currency_id: number
  needs_lc?: boolean
  lc_ready?: boolean
  currency?: { code: string; decimals: number | null } | null
  proforma_invoices?: { id: number; code: string; status: string; total: string }[]
  purchase_orders?: { id: number; code: string; status: string; total: string; currency: string | null; principal: string | null }[]
}

type Can = (permission: string) => boolean

/** What can still be done to a letter of credit by hand, by its status (the API enforces the same table). */
export const lcMoves: Record<string, { to: string; label: string }[]> = {
  received: [{ to: 'accepted', label: 'Mark accepted' }, { to: 'amendment_requested', label: 'Amendment requested' }, { to: 'closed', label: 'Close' }],
  accepted: [{ to: 'amendment_requested', label: 'Amendment requested' }, { to: 'closed', label: 'Close' }],
  amendment_requested: [{ to: 'accepted', label: 'Mark accepted' }, { to: 'closed', label: 'Close' }],
  amended: [{ to: 'accepted', label: 'Mark accepted' }, { to: 'amendment_requested', label: 'Amendment requested' }, { to: 'closed', label: 'Close' }],
  expired: [{ to: 'closed', label: 'Close' }],
  closed: [],
}

/** Whether an LC can take an amendment: its bank has accepted it, or it has run out and a new expiry date would revive it. */
export const canAmend = (status: string) => ['accepted', 'amendment_requested', 'amended', 'expired'].includes(status)

const isOpen = (status: string) => ['confirmed', 'in_progress'].includes(status)

/** Runs a POST/DELETE on a document and refreshes the order; shows the API's message when it is refused. */
function useDocAction(refresh: () => void) {
  return useMutation({
    mutationFn: ({ method, path, body }: { method: 'POST' | 'DELETE'; path: string; body?: object; done: string }) => api.request(method, path, { body }),
    onSuccess: (_, v) => {
      toast.success(v.done)
      refresh()
    },
    onError: (e) => toast.error(message(e, 'That did not work')),
  })
}

/** The proforma invoices of an order: make one from the confirmed order, issue it, cancel it, print it. */
export function ProformaSection({ order, can, refresh }: { order: OrderDetail; can: Can; refresh: () => void }) {
  const act = useDocAction(refresh)
  const [printing, setPrinting] = useState<number | null>(null)
  const list = order.proforma_invoices ?? []
  const live = list.some((p) => p.status !== 'cancelled')

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Proforma invoices</legend>
      {list.length === 0 && <p className="text-sm text-ink-muted">None yet.</p>}
      <ul className="space-y-1">
        {list.map((p) => (
          <li key={p.id} className="flex flex-wrap items-center gap-2">
            <span className="font-medium">{p.code}</span>
            <span className="text-sm text-ink-muted">
              {p.status} · {money(p.total, order.currency?.decimals ?? 2)} {order.currency?.code}
            </span>
            <IconButton showText type="button" variant="secondary" icon="printer" label={`Print ${p.code}`} onClick={() => setPrinting(p.id)} />
            {p.status === 'draft' && can('proforma_invoices.update') && (
              <IconButton showText type="button" variant="secondary" icon="check" label={`Issue ${p.code}`} onClick={() => act.mutate({ method: 'POST', path: `/v1/proforma-invoices/${p.id}/issue`, done: 'Proforma invoice issued' })} />
            )}
            {['draft', 'issued'].includes(p.status) && can('proforma_invoices.update') && (
              <IconButton showText type="button" variant="secondary" icon="x" label={`Cancel ${p.code}`} onClick={() => window.confirm(`Cancel ${p.code}?`) && act.mutate({ method: 'POST', path: `/v1/proforma-invoices/${p.id}/cancel`, done: 'Proforma invoice cancelled' })} />
            )}
          </li>
        ))}
      </ul>
      {isOpen(order.status) && !live && can('proforma_invoices.create') && (
        <IconButton showText type="button" variant="secondary" icon="plus" label="Create proforma invoice" disabled={act.isPending} onClick={() => act.mutate({ method: 'POST', path: `/v1/orders/${order.id}/proforma-invoice`, done: 'Proforma invoice created' })} />
      )}
      {printing !== null && <TradePrint kind="proforma-invoices" id={printing} open onClose={() => setPrinting(null)} />}
    </fieldset>
  )
}

interface PoLine {
  id: number
  description: string
  qty: string
  unit_price: string
  lead_time_days: number | null
}

/** Quantity, price and delivery time of the lines of a draft purchase order. */
function PoLinesEditor({ id, onSaved }: { id: number; onSaved: () => void }) {
  const [lines, setLines] = useState<PoLine[] | null>(null)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const load = useQuery({
    queryKey: ['po-lines', id],
    queryFn: async () => {
      const rows = ((await api.request('GET', `/v1/purchase-orders/${id}`)) as { data: { lines: PoLine[] } }).data.lines
      setLines(rows)

      return rows
    },
  })
  const save = useMutation({
    mutationFn: () => api.request('PATCH', `/v1/purchase-orders/${id}`, { body: { lines: (lines ?? []).map((l) => ({ id: l.id, qty: l.qty, unit_price: l.unit_price, lead_time_days: l.lead_time_days })) } }),
    onSuccess: () => {
      setErrors({})
      toast.success('Prices saved')
      onSaved()
    },
    onError: (e) => {
      setErrors(fieldErrors(e))
      toast.error(message(e, 'Could not save the prices'))
    },
  })
  const set = (i: number, patch: Partial<PoLine>) => setLines((ls) => (ls ?? []).map((l, x) => (x === i ? { ...l, ...patch } : l)))

  if (load.isLoading || lines === null) return <p className="text-sm">Loading…</p>

  return (
    <div className="space-y-2">
      <table className="w-full text-left text-sm">
        <thead className="text-ink-muted">
          <tr>
            <th className="pr-2">Line</th>
            <th className="pr-2">Qty</th>
            <th className="pr-2">Unit price</th>
            <th>Days</th>
          </tr>
        </thead>
        <tbody>
          {lines.map((l, i) => (
            <tr key={l.id}>
              <td className="pr-2">{l.description}</td>
              <td className="pr-2">
                <input className="field w-24" type="number" aria-label={`Quantity of ${l.description}`} value={l.qty} onChange={(e) => set(i, { qty: e.target.value })} />
              </td>
              <td className="pr-2">
                <input className="field w-28" type="number" aria-label={`Price of ${l.description}`} value={l.unit_price} onChange={(e) => set(i, { unit_price: e.target.value })} />
                {errors[`lines.${i}.unit_price`] && <p className="text-xs text-danger">{errors[`lines.${i}.unit_price`]}</p>}
              </td>
              <td>
                <input className="field w-20" type="number" aria-label={`Days for ${l.description}`} value={l.lead_time_days ?? ''} onChange={(e) => set(i, { lead_time_days: e.target.value === '' ? null : Number(e.target.value) })} />
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      <IconButton showText type="button" variant="secondary" icon="save" label="Save prices" disabled={save.isPending} onClick={() => save.mutate()} />
    </div>
  )
}

/** The purchase orders of an order: place one with a principal, fill in its prices, issue, acknowledge, cancel, print. */
export function PurchaseSection({ order, can, refresh }: { order: OrderDetail; can: Can; refresh: () => void }) {
  const act = useDocAction(refresh)
  const [printing, setPrinting] = useState<number | null>(null)
  const [editing, setEditing] = useState<number | null>(null)
  const [principal, setPrincipal] = useState(order.principal_id ? String(order.principal_id) : '')
  const [currency, setCurrency] = useState('')
  const principals = useQuery({ queryKey: ['options', 'principals-po'], staleTime: 60_000, queryFn: async () => ((await api.request('GET', '/v1/principals?per_page=100&sort=name')) as { data: { id: number; code: string; name: string }[] }).data })
  const currencies = useQuery({ queryKey: ['options', 'currencies'], staleTime: 60_000, queryFn: async () => ((await api.request('GET', '/v1/master/currencies?all=1')) as { data: { id: number; code?: string; label: string }[] }).data })
  const list = order.purchase_orders ?? []

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Purchase orders</legend>
      {list.length === 0 && <p className="text-sm text-ink-muted">None yet.</p>}
      <ul className="space-y-2">
        {list.map((p) => (
          <li key={p.id} className="space-y-1">
            <div className="flex flex-wrap items-center gap-2">
              <span className="font-medium">{p.code}</span>
              <span className="text-sm text-ink-muted">
                {p.principal} · {p.status} · {money(p.total, 2)} {p.currency}
              </span>
              <IconButton showText type="button" variant="secondary" icon="printer" label={`Print ${p.code}`} onClick={() => setPrinting(p.id)} />
              {p.status === 'draft' && can('purchase_orders.update') && <IconButton showText type="button" variant="secondary" icon="pencil" label={`Edit prices of ${p.code}`} onClick={() => setEditing(editing === p.id ? null : p.id)} />}
              {p.status === 'draft' && can('purchase_orders.issue') && (
                <IconButton showText type="button" variant="secondary" icon="check" label={`Issue ${p.code}`} onClick={() => act.mutate({ method: 'POST', path: `/v1/purchase-orders/${p.id}/issue`, done: 'Purchase order issued' })} />
              )}
              {p.status === 'issued' && can('purchase_orders.update') && (
                <IconButton showText type="button" variant="secondary" icon="check" label={`Mark ${p.code} acknowledged`} onClick={() => act.mutate({ method: 'POST', path: `/v1/purchase-orders/${p.id}/acknowledge`, done: 'Purchase order acknowledged' })} />
              )}
              {['draft', 'issued'].includes(p.status) && can('purchase_orders.update') && (
                <IconButton showText type="button" variant="secondary" icon="x" label={`Cancel ${p.code}`} onClick={() => window.confirm(`Cancel ${p.code}?`) && act.mutate({ method: 'POST', path: `/v1/purchase-orders/${p.id}/cancel`, done: 'Purchase order cancelled' })} />
              )}
            </div>
            {editing === p.id && (
              <PoLinesEditor
                id={p.id}
                onSaved={() => {
                  setEditing(null)
                  refresh()
                }}
              />
            )}
          </li>
        ))}
      </ul>
      {isOpen(order.status) && can('purchase_orders.create') && (
        <div className="grid gap-2 sm:grid-cols-3">
          <FormField label="Principal" name="principal_id" type="select" options={(principals.data ?? []).map((p) => ({ value: p.id, label: `${p.code} ${p.name}` }))} values={{ principal_id: principal }} errors={{}} onChange={(_, v) => setPrincipal(String(v))} />
          <FormField label="Currency (empty: the currency of the costs)" name="currency_id" type="select" options={(currencies.data ?? []).map((c) => ({ value: c.id, label: c.code ?? c.label }))} values={{ currency_id: currency }} errors={{}} onChange={(_, v) => setCurrency(String(v))} />
          <div className="flex items-end">
            <IconButton
              showText
              type="button"
              variant="secondary"
              icon="plus"
              label="Create purchase order"
              disabled={act.isPending || principal === ''}
              onClick={() => act.mutate({ method: 'POST', path: `/v1/orders/${order.id}/purchase-order`, body: { principal_id: Number(principal), currency_id: currency === '' ? undefined : Number(currency) }, done: 'Purchase order created' })}
            />
          </div>
        </div>
      )}
      {printing !== null && <TradePrint kind="purchase-orders" id={printing} open onClose={() => setPrinting(null)} />}
    </fieldset>
  )
}

interface Lc {
  id: number
  lc_number: string
  status: string
  issuing_bank: string
  advising_bank: string | null
  amount: string
  currency: { code: string; decimals: number | null } | null
  issue_date: string
  expiry_date: string
  latest_shipment_date: string | null
  days_to_expiry: number | null
  tolerance_percent: string
  partial_shipment_allowed: boolean
  transshipment_allowed: boolean
  amendments: { id: number; amendment_no: number; amended_on: string; description: string; new_amount: string | null; new_expiry_date: string | null; new_latest_shipment_date: string | null }[]
}

const lcBlank = { lc_number: '', issuing_bank: '', advising_bank: '', amount: '', issue_date: '', expiry_date: '', latest_shipment_date: '', tolerance_percent: '0', partial_shipment_allowed: true, transshipment_allowed: true }
const amendBlank = { description: '', new_amount: '', new_expiry_date: '', new_latest_shipment_date: '' }
const nul = (v: unknown) => (v === '' || v === undefined ? null : v)

/** The buyer's letters of credit for an order: record one, follow its bank's answer, amend it, keep the files. */
export function LcSection({ order, can, refresh }: { order: OrderDetail; can: Can; refresh: () => void }) {
  const queryClient = useQueryClient()
  const [adding, setAdding] = useState(false)
  const [form, setForm] = useState<Record<string, unknown>>(lcBlank)
  const [amending, setAmending] = useState<number | null>(null)
  const [amend, setAmend] = useState<Record<string, unknown>>(amendBlank)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const list = useQuery({ queryKey: ['lcs', order.id], queryFn: async () => ((await api.request('GET', `/v1/letters-of-credit?order_id=${order.id}&per_page=50`)) as { data: Lc[] }).data })
  const done = (text: string) => {
    toast.success(text)
    setErrors({})
    void queryClient.invalidateQueries({ queryKey: ['lcs', order.id] })
    refresh()
  }
  const fail = (e: unknown, fallback: string) => {
    setErrors(fieldErrors(e))
    toast.error(message(e, fallback))
  }
  const create = useMutation({
    mutationFn: () => api.request('POST', `/v1/orders/${order.id}/letter-of-credit`, { body: { ...Object.fromEntries(Object.entries(form).map(([k, v]) => [k, nul(v)])), currency_id: order.currency_id, tolerance_percent: form.tolerance_percent || 0 } }),
    onSuccess: () => {
      setAdding(false)
      setForm(lcBlank)
      done('Letter of credit recorded')
    },
    onError: (e) => fail(e, 'Could not record the letter of credit'),
  })
  const move = useMutation({
    mutationFn: ({ id, to }: { id: number; to: string }) => api.request('POST', `/v1/letters-of-credit/${id}/status`, { body: { status: to } }),
    onSuccess: () => done('Letter of credit updated'),
    onError: (e) => fail(e, 'Could not update the letter of credit'),
  })
  const remove = useMutation({
    mutationFn: (id: number) => api.request('DELETE', `/v1/letters-of-credit/${id}`),
    onSuccess: () => done('Letter of credit deleted'),
    onError: (e) => fail(e, 'Could not delete the letter of credit'),
  })
  const record = useMutation({
    mutationFn: (id: number) => api.request('POST', `/v1/letters-of-credit/${id}/amendments`, { body: Object.fromEntries(Object.entries(amend).map(([k, v]) => [k, nul(v)])) }),
    onSuccess: () => {
      setAmending(null)
      setAmend(amendBlank)
      done('Amendment recorded')
    },
    onError: (e) => fail(e, 'Could not record the amendment'),
  })
  const field = (set: (fn: (f: Record<string, unknown>) => Record<string, unknown>) => void, values: Record<string, unknown>) => (name: string, label: string, type?: 'date' | 'number' | 'textarea' | 'checkbox') => (
    <FormField label={label} name={name} type={type} values={values} errors={errors} onChange={(n, v) => set((f) => ({ ...f, [n]: v }))} />
  )
  const createField = field(setForm, form)
  const amendField = field(setAmend, amend)

  return (
    <fieldset className="space-y-3">
      <legend className="font-semibold">Letters of credit</legend>
      {order.needs_lc && !order.lc_ready && <p className="text-sm text-danger">This order is paid by letter of credit. It cannot be confirmed until one is recorded and marked accepted.</p>}
      {list.data?.length === 0 && <p className="text-sm text-ink-muted">None recorded.</p>}
      {list.data?.map((lc) => (
        <div key={lc.id} className="card space-y-2 p-3">
          <p className="font-medium">
            {lc.lc_number} <span className="font-normal text-ink-muted">· {lc.status.replace('_', ' ')}</span>
          </p>
          <p className="text-sm">
            {lc.issuing_bank}
            {lc.advising_bank ? ` via ${lc.advising_bank}` : ''} · {lc.currency?.code} {money(lc.amount, lc.currency?.decimals ?? 2)} (±{Number(lc.tolerance_percent)}%) · issued {lc.issue_date} · expires {lc.expiry_date}
            {lc.days_to_expiry !== null && lc.days_to_expiry >= 0 ? ` (${lc.days_to_expiry} days)` : ''}
            {lc.latest_shipment_date ? ` · ship by ${lc.latest_shipment_date}` : ''} · partial shipment {lc.partial_shipment_allowed ? 'allowed' : 'not allowed'} · transhipment {lc.transshipment_allowed ? 'allowed' : 'not allowed'}
          </p>
          {lc.amendments.length > 0 && (
            <ul className="text-sm text-ink-muted">
              {lc.amendments.map((a) => (
                <li key={a.id}>
                  Amendment {a.amendment_no} ({a.amended_on}): {a.description}
                  {a.new_amount ? ` · amount ${a.new_amount}` : ''}
                  {a.new_expiry_date ? ` · expiry ${a.new_expiry_date}` : ''}
                  {a.new_latest_shipment_date ? ` · ship by ${a.new_latest_shipment_date}` : ''}
                </li>
              ))}
            </ul>
          )}
          {can('letters_of_credit.update') && (
            <div className="flex flex-wrap gap-2">
              {(lcMoves[lc.status] ?? []).map((m) => (
                <IconButton key={m.to} showText type="button" variant="secondary" icon="check" label={`${m.label} (${lc.lc_number})`} disabled={move.isPending} onClick={() => move.mutate({ id: lc.id, to: m.to })} />
              ))}
              {canAmend(lc.status) && <IconButton showText type="button" variant="secondary" icon="pencil" label={`Amend ${lc.lc_number}`} onClick={() => setAmending(amending === lc.id ? null : lc.id)} />}
              {lc.status === 'received' && <IconButton showText type="button" variant="secondary" icon="trash" label={`Delete ${lc.lc_number}`} onClick={() => window.confirm(`Delete ${lc.lc_number}?`) && remove.mutate(lc.id)} />}
            </div>
          )}
          {amending === lc.id && (
            <div className="grid gap-2 sm:grid-cols-2">
              <div className="sm:col-span-2">{amendField('description', 'What changed', 'textarea')}</div>
              {amendField('new_amount', 'New amount', 'number')}
              {amendField('new_expiry_date', 'New expiry date', 'date')}
              {amendField('new_latest_shipment_date', 'New latest shipment date', 'date')}
              <div className="flex items-end">
                <IconButton showText type="button" variant="primary" icon="save" label="Record amendment" disabled={record.isPending} onClick={() => record.mutate(lc.id)} />
              </div>
            </div>
          )}
          <AttachmentPanel type="letter_of_credit" id={lc.id} canEdit={can('letters_of_credit.update')} />
        </div>
      ))}
      {can('letters_of_credit.create') && !adding && <IconButton showText type="button" variant="secondary" icon="plus" label="Record letter of credit" onClick={() => setAdding(true)} />}
      {adding && (
        <div className="grid gap-2 sm:grid-cols-2">
          {createField('lc_number', 'LC number')}
          {createField('issuing_bank', 'Issuing bank')}
          {createField('advising_bank', 'Advising bank')}
          {createField('amount', `Amount (${order.currency?.code ?? ''})`, 'number')}
          {createField('issue_date', 'Issue date', 'date')}
          {createField('expiry_date', 'Expiry date', 'date')}
          {createField('latest_shipment_date', 'Latest shipment date', 'date')}
          {createField('tolerance_percent', 'Tolerance (%)', 'number')}
          {createField('partial_shipment_allowed', 'Partial shipment allowed', 'checkbox')}
          {createField('transshipment_allowed', 'Transhipment allowed', 'checkbox')}
          <div className="flex gap-2 sm:col-span-2">
            <IconButton showText type="button" variant="primary" icon="save" label="Save letter of credit" disabled={create.isPending} onClick={() => create.mutate()} />
            <IconButton showText type="button" variant="secondary" icon="x" label="Cancel" onClick={() => setAdding(false)} />
          </div>
        </div>
      )}
    </fieldset>
  )
}

interface OrderRow {
  id: number
  code: string
  status: string
  total: string
  currency: { code: string } | null
  order_date: string
}

/** The orders of a buyer, newest first; each opens the editor. */
export function BuyerOrdersPanel({ id }: { id: number }) {
  const list = useQuery({ queryKey: ['buyer-orders', id], queryFn: async () => ((await api.request('GET', `/v1/orders?buyer_id=${id}&per_page=20`)) as { data: OrderRow[] }).data })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Orders</legend>
      {list.data?.length === 0 && <p className="text-sm text-ink-muted">No orders yet.</p>}
      <ul>
        {list.data?.map((o) => (
          <li key={o.id}>
            <Link to={`/orders/${o.id}`} className="underline">
              {o.code}
            </Link>{' '}
            <span className="text-sm text-ink-muted">
              {o.status} · {o.currency?.code} {Number(o.total).toLocaleString(undefined, { minimumFractionDigits: 2 })} · {o.order_date}
            </span>
          </li>
        ))}
      </ul>
    </fieldset>
  )
}

/** A link to an order's screen, for lists of its documents. */
export function OrderLink({ order }: { order: { id: number; code: string } | null }) {
  return order ? (
    <Link to={`/orders/${order.id}`} className="underline">
      {order.code}
    </Link>
  ) : null
}
