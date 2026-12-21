import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { ApiError } from '@indentry/api-client'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { AttachmentPanel } from '../components/AttachmentPanel'
import { FormField, type FieldOption } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { LcSection, ProformaSection, PurchaseSection, type OrderDetail } from '../components/OrderPanels'
import { ShipmentSection } from '../components/ShipmentPanels'
import { toast } from '../components/Toast'
import { fieldErrors } from '../lib/crud'
import { lineTotal, money, totals } from '../lib/quotation'

interface Line {
  key: number
  id?: number
  item_id: number | null
  description: string
  qty: string
  unit_id: number | null
  unit_price: string
  discount_percent: string
  lead_time_days: string
  /** Kept as loaded and sent back unchanged, so saving never clears the cost for users who may see it. */
  cost_price?: string | null
  cost_currency_id?: number | null
  qty_shipped?: string
}

interface Order extends OrderDetail {
  code: string
  editable: boolean
  quotation: { id: number; label: string } | null
  buyer: { name: string } | null
  lines: { id: number; item_id: number | null; description: string; qty: string; qty_shipped: string; unit_id: number | null; unit_price: string; discount_percent: string; lead_time_days: number | null; cost_price?: string | null; cost_currency_id?: number | null }[]
  [field: string]: unknown
}

const HEADER = ['buyer_id', 'buyer_factory_id', 'principal_id', 'sales_person_id', 'order_date', 'buyer_po_ref', 'currency_id', 'payment_term_id', 'shipping_term_id', 'port_id', 'delivery_note', 'terms', 'notes', 'discount_amount', 'tax_percent'] as const
const today = () => new Date().toISOString().slice(0, 10)
const blankHeader = (): Record<string, unknown> => ({ buyer_id: '', buyer_factory_id: '', principal_id: '', sales_person_id: '', order_date: today(), buyer_po_ref: '', currency_id: '', payment_term_id: '', shipping_term_id: '', port_id: '', delivery_note: '', terms: '', notes: '', discount_amount: '0', tax_percent: '0' })
const orNull = (v: unknown) => (v === '' || v === undefined ? null : v)
let counter = 0

type Row = { id: number; code?: string; name?: string; title?: string; label?: string; decimals?: number }
const options = (rows: Row[] | undefined): FieldOption[] => (rows ?? []).map((r) => ({ value: r.id, label: r.label ?? ([r.code, r.name ?? r.title].filter(Boolean).join(' ') || String(r.id)) }))

function useOptions(key: string, endpoint: string, enabled = true) {
  return useQuery({ queryKey: ['options', key], enabled, staleTime: 60_000, queryFn: async () => ((await api.request('GET', endpoint)) as { data: Row[] }).data })
}

/** The order screen: header and lines while it can still change, then the documents around it (proforma invoice, purchase orders, letters of credit). */
export function OrderEditorPage() {
  const { id: param } = useParams()
  const isNew = param === 'new'
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const can = useAuth((s) => s.can)
  const [header, setHeader] = useState<Record<string, unknown>>(blankHeader)
  const [lines, setLines] = useState<Line[]>([])
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [pick, setPick] = useState('')

  const order = useQuery({ queryKey: ['order', param], enabled: !isNew, queryFn: async () => ((await api.request('GET', `/v1/orders/${param}`)) as { data: Order }).data })
  const o = order.data
  const editable = isNew || o?.editable === true
  const showCost = can('orders.view_cost')

  useEffect(() => {
    if (!o) return
    setHeader(Object.fromEntries(HEADER.map((k) => [k, o[k] ?? ''])))
    setLines(o.lines.map((l) => ({ key: ++counter, id: l.id, item_id: l.item_id, description: l.description, qty: String(Number(l.qty)), qty_shipped: l.qty_shipped, unit_id: l.unit_id, unit_price: String(Number(l.unit_price)), discount_percent: String(Number(l.discount_percent)), lead_time_days: l.lead_time_days === null ? '' : String(l.lead_time_days), ...(l.cost_price !== undefined ? { cost_price: l.cost_price, cost_currency_id: l.cost_currency_id ?? null } : {}) })))
  }, [o])

  const buyers = useOptions('buyers', '/v1/buyers?per_page=100&sort=name')
  const principals = useOptions('principals', '/v1/principals?per_page=100&sort=name')
  const people = useOptions('sales-persons', '/v1/sales-persons?per_page=100')
  const currencies = useOptions('currencies', '/v1/master/currencies?all=1')
  const payment = useOptions('payment_terms', '/v1/master/payment_terms?all=1')
  const shipping = useOptions('shipping_terms', '/v1/master/shipping_terms?all=1')
  const ports = useOptions('ports', '/v1/master/ports?all=1')
  const items = useOptions('items', '/v1/items?per_page=100&sort=code', editable)
  const factories = useQuery({ queryKey: ['factories', header.buyer_id], enabled: !!header.buyer_id, queryFn: async () => ((await api.request('GET', `/v1/buyers/${header.buyer_id}/factories`)) as { data: { id: number; name: string }[] }).data })

  const decimals = currencies.data?.find((c) => c.id === Number(header.currency_id))?.decimals ?? o?.currency?.decimals ?? 2
  const sum = totals(lines, decimals, String(header.discount_amount || 0), String(header.tax_percent || 0))
  const set = (name: string, value: unknown) => setHeader((h) => ({ ...h, [name]: value }))
  const setLine = (key: number, patch: Partial<Line>) => setLines((ls) => ls.map((l) => (l.key === key ? { ...l, ...patch } : l)))
  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['order', param] })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/orders'] })
  }
  const fail = (e: unknown, fallback: string) => {
    setErrors(fieldErrors(e))
    toast.error(e instanceof ApiError && e.status === 422 ? (Object.values(e.details ?? {})[0]?.[0] ?? e.message) : fallback)
  }

  const body = () => ({
    ...Object.fromEntries(HEADER.map((k) => [k, orNull(header[k])])),
    discount_amount: header.discount_amount || 0,
    tax_percent: header.tax_percent || 0,
    lines: lines.map((l) => ({
      id: l.id, item_id: l.item_id, description: l.description, qty: l.qty, unit_id: l.unit_id, unit_price: l.unit_price || 0, discount_percent: l.discount_percent || 0, lead_time_days: orNull(l.lead_time_days),
      ...(showCost && l.cost_price !== undefined ? { cost_price: l.cost_price, cost_currency_id: l.cost_currency_id } : {}),
    })),
  })
  const save = useMutation({
    mutationFn: () => (isNew ? api.request('POST', '/v1/orders', { body: body() }) : api.request('PATCH', `/v1/orders/${param}`, { body: body() })) as Promise<{ data: { id: number }; meta?: { proforma_invoices_cancelled?: number } }>,
    onSuccess: (r) => {
      setErrors({})
      toast.success(r.meta?.proforma_invoices_cancelled ? 'Order saved. The issued proforma invoice no longer matched and was cancelled; make a new one.' : 'Order saved')
      refresh()
      if (isNew) navigate(`/orders/${r.data.id}`, { replace: true })
    },
    onError: (e) => fail(e, 'Could not save the order'),
  })
  const act = useMutation({
    mutationFn: ({ path }: { path: string }) => api.request('POST', `/v1/orders/${param}/${path}`),
    onSuccess: (_, { path }) => {
      toast.success(path === 'confirm' ? 'Order confirmed' : 'Order cancelled')
      setErrors({})
      refresh()
    },
    onError: (e) => fail(e, 'That did not work'),
  })

  function addItem() {
    const item = items.data?.find((i) => i.id === Number(pick))
    if (!item) return
    setPick('')
    setLines((ls) => [...ls, { key: ++counter, item_id: item.id, description: item.name ?? '', qty: '1', unit_id: null, unit_price: '', discount_percent: '0', lead_time_days: '' }])
  }

  if (!isNew && order.isLoading) return <p>Loading…</p>
  const status = isNew ? 'draft' : (o?.status ?? '')
  const field = (name: string, label: string, type?: 'select' | 'date' | 'textarea' | 'number', opts?: FieldOption[], required = false) => (
    <FormField label={label} name={name} type={type} options={opts} required={required} value={header[name]} error={errors[name]} onChange={(v) => editable && set(name, v)} />
  )

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-semibold">
          {isNew ? 'New order' : `Order ${o?.code ?? ''}`} <span className="text-base font-normal text-ink-muted">{status.replace('_', ' ')}</span>
        </h1>
        <div className="flex flex-wrap gap-2">
          {editable && (isNew ? can('orders.create') : can('orders.update')) && <IconButton showText variant="primary" icon="check" label="Save" disabled={save.isPending} onClick={() => save.mutate()} />}
          {!isNew && status === 'draft' && can('orders.confirm') && <IconButton showText variant="secondary" icon="check" label="Confirm order" onClick={() => act.mutate({ path: 'confirm' })} />}
          {!isNew && ['draft', 'confirmed'].includes(status) && can('orders.confirm') && (
            <IconButton showText variant="secondary" icon="x" label="Cancel order" onClick={() => window.confirm('Cancel this order and its proforma invoices?') && act.mutate({ path: 'cancel' })} />
          )}
          <IconButton showText variant="secondary" icon="chevron-left" label="Back to list" onClick={() => navigate('/orders')} />
        </div>
      </header>
      {['status', 'lines', 'letter_of_credit'].map((k) => errors[k] && <p key={k} role="alert" className="text-danger">{errors[k]}</p>)}
      {o?.quotation && (
        <p className="text-sm text-ink-muted">
          From quotation{' '}
          <Link to={`/quotations/${o.quotation.id}`} className="underline">
            {o.quotation.label}
          </Link>
          .
        </p>
      )}
      {!isNew && status === 'confirmed' && <p className="text-sm text-ink-muted">Changing a confirmed order refreshes its draft proforma invoice and cancels an issued one.</p>}

      <div className="card grid gap-3 p-3 sm:grid-cols-2 lg:grid-cols-3">
        {field('buyer_id', 'Buyer', 'select', options(buyers.data), true)}
        {field('buyer_factory_id', 'Deliver to factory', 'select', options(factories.data?.map((f) => ({ id: f.id, name: f.name }))))}
        {field('principal_id', 'Principal', 'select', options(principals.data))}
        {field('sales_person_id', 'Sales person', 'select', options(people.data))}
        {field('order_date', 'Order date', 'date')}
        {field('buyer_po_ref', "Buyer's PO reference")}
        {field('currency_id', 'Currency', 'select', options(currencies.data?.map((c) => ({ id: c.id, label: c.code ?? c.name }))), true)}
        {field('payment_term_id', 'Payment terms', 'select', options(payment.data))}
        {field('shipping_term_id', 'Shipping terms', 'select', options(shipping.data))}
        {field('port_id', 'Destination port', 'select', options(ports.data))}
        {field('delivery_note', 'Delivery')}
        {field('tax_percent', 'Tax (%)', 'number')}
        {field('discount_amount', 'Discount (amount)', 'number')}
      </div>

      <div className="card overflow-x-auto">
        <table className="w-full text-left">
          <thead className="border-b border-line bg-surface-muted text-ink-muted">
            <tr>
              <th className="px-2 py-2">#</th>
              <th className="px-2 py-2">Description</th>
              <th className="px-2 py-2">Qty</th>
              <th className="px-2 py-2">Unit price</th>
              <th className="px-2 py-2">Disc. %</th>
              <th className="px-2 py-2">Days</th>
              <th className="px-2 py-2">Shipped</th>
              <th className="px-2 py-2 text-right">Amount</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {lines.map((l, i) => (
              <tr key={l.key} className="border-b border-line align-top">
                <td className="px-2 py-1">{i + 1}</td>
                <td className="px-2 py-1">
                  <input className="field" aria-label={`Description of line ${i + 1}`} value={l.description} disabled={!editable} onChange={(e) => setLine(l.key, { description: e.target.value })} />
                  {errors[`lines.${i}.description`] && <p className="text-sm text-danger">{errors[`lines.${i}.description`]}</p>}
                </td>
                <td className="px-2 py-1">
                  <input className="field w-24" type="number" aria-label={`Quantity of line ${i + 1}`} value={l.qty} disabled={!editable} onChange={(e) => setLine(l.key, { qty: e.target.value })} />
                  {errors[`lines.${i}.qty`] && <p className="text-sm text-danger">{errors[`lines.${i}.qty`]}</p>}
                </td>
                <td className="px-2 py-1">
                  <input className="field w-28" type="number" aria-label={`Unit price of line ${i + 1}`} value={l.unit_price} disabled={!editable} onChange={(e) => setLine(l.key, { unit_price: e.target.value })} />
                  {errors[`lines.${i}.unit_price`] && <p className="text-sm text-danger">{errors[`lines.${i}.unit_price`]}</p>}
                </td>
                <td className="px-2 py-1">
                  <input className="field w-20" type="number" aria-label={`Discount of line ${i + 1}`} value={l.discount_percent} disabled={!editable} onChange={(e) => setLine(l.key, { discount_percent: e.target.value })} />
                </td>
                <td className="px-2 py-1">
                  <input className="field w-20" type="number" aria-label={`Delivery days of line ${i + 1}`} value={l.lead_time_days} disabled={!editable} onChange={(e) => setLine(l.key, { lead_time_days: e.target.value })} />
                </td>
                <td className="px-2 py-1">{l.qty_shipped === undefined ? '' : Number(l.qty_shipped)}</td>
                <td className="px-2 py-1 text-right">{money(lineTotal(l, decimals), decimals)}</td>
                <td className="px-2 py-1">{editable && <IconButton type="button" variant="row-danger" icon="trash" label={`Remove line ${i + 1}`} onClick={() => setLines((ls) => ls.filter((x) => x.key !== l.key))} />}</td>
              </tr>
            ))}
            {lines.length === 0 && (
              <tr>
                <td colSpan={9} className="px-2 py-3 text-ink-muted">
                  No lines yet.
                </td>
              </tr>
            )}
          </tbody>
          <tfoot>
            <tr><td colSpan={7} className="px-2 py-1 text-right">Subtotal</td><td className="px-2 py-1 text-right">{money(sum.subtotal, decimals)}</td><td /></tr>
            <tr><td colSpan={7} className="px-2 py-1 text-right">Discount</td><td className="px-2 py-1 text-right">-{money(sum.discount, decimals)}</td><td /></tr>
            <tr><td colSpan={7} className="px-2 py-1 text-right">Tax</td><td className="px-2 py-1 text-right">{money(sum.tax, decimals)}</td><td /></tr>
            <tr className="font-bold"><td colSpan={7} className="px-2 py-1 text-right">Total {o?.currency?.code ?? ''}</td><td className="px-2 py-1 text-right">{money(sum.total, decimals)}</td><td /></tr>
          </tfoot>
        </table>
      </div>
      <p className="text-sm text-ink-muted">Totals here are a preview; the server recalculates them when you save.</p>

      {editable && (
        <div className="flex flex-wrap items-end gap-2">
          <label className="space-y-1 text-sm text-ink-muted">
            Add an item
            <select className="field" value={pick} onChange={(e) => setPick(e.target.value)}>
              <option value="">Choose…</option>
              {options(items.data).map((opt) => (
                <option key={opt.value} value={opt.value}>{opt.label}</option>
              ))}
            </select>
          </label>
          <IconButton showText type="button" variant="secondary" icon="plus" label="Add item" disabled={!pick} onClick={addItem} />
          <IconButton showText type="button" variant="secondary" icon="plus" label="Add free-text line" onClick={() => setLines((ls) => [...ls, { key: ++counter, item_id: null, description: '', qty: '1', unit_id: null, unit_price: '', discount_percent: '0', lead_time_days: '' }])} />
        </div>
      )}

      <div className="card grid gap-3 p-3 sm:grid-cols-2">
        {field('terms', 'Terms and conditions (printed)', 'textarea')}
        {field('notes', 'Internal notes (never printed)', 'textarea')}
      </div>

      {o && !isNew && (
        <div className="card space-y-4 p-3">
          <ProformaSection order={o} can={can} refresh={refresh} />
          <PurchaseSection order={o} can={can} refresh={refresh} />
          <LcSection order={o} can={can} refresh={refresh} />
          {can('shipments.view') && <ShipmentSection order={o} can={can} refresh={refresh} />}
          <fieldset>
            <legend className="font-semibold">Files</legend>
            <AttachmentPanel type="order" id={o.id} canEdit={can('orders.update')} />
          </fieldset>
        </div>
      )}
    </section>
  )
}
