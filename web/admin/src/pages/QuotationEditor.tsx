import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { ApiError } from '@indentry/api-client'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { FormField, type FieldOption } from '../components/FormField'
import { ApprovalBanner, approvalAllowsSend, type ApprovalState } from '../components/ApprovalBanner'
import { IconButton } from '../components/IconButton'
import { QuotationPrint } from '../components/QuotationDocument'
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
  unit_label: string
  unit_price: string
  discount_percent: string
  lead_time_days: string
  cost_price: string
  cost_currency_id: number | null
  margin_percent?: string | null
}

interface Quote {
  id: number
  label: string
  status: string
  editable: boolean
  is_current: boolean
  currency: { code: string; decimals: number | null }
  margin_percent?: string | null
  approval?: ApprovalState
  lines: { id: number; item_id: number | null; description: string; qty: string; unit_id: number | null; unit: { code: string } | null; unit_price: string; discount_percent: string; lead_time_days: number | null; cost_price?: string | null; cost_currency_id?: number | null; margin_percent?: string | null }[]
  [field: string]: unknown
}

const today = () => new Date().toISOString().slice(0, 10)
const plus = (days: number) => new Date(Date.now() + days * 86400000).toISOString().slice(0, 10)
const HEADER = ['buyer_id', 'buyer_factory_id', 'principal_id', 'sales_person_id', 'lead_id', 'quote_date', 'valid_until', 'currency_id', 'payment_term_id', 'shipping_term_id', 'port_id', 'delivery_note', 'terms', 'notes', 'discount_amount', 'tax_percent'] as const
const blankHeader = (): Record<string, unknown> => ({ buyer_id: '', buyer_factory_id: '', principal_id: '', sales_person_id: '', lead_id: null, quote_date: today(), valid_until: plus(30), currency_id: '', payment_term_id: '', shipping_term_id: '', port_id: '', delivery_note: '', terms: '', notes: '', discount_amount: '0', tax_percent: '0' })
const orNull = (v: unknown) => (v === '' || v === undefined ? null : v)
let counter = 0

const options = (rows: { id: number; code?: string; name?: string; title?: string; label?: string }[] | undefined): FieldOption[] =>
  (rows ?? []).map((r) => ({ value: r.id, label: r.label ?? ([r.code, r.name ?? r.title].filter(Boolean).join(' ') || String(r.id)) }))

/** One query for a small list that fills a select. */
function useOptions(key: string, endpoint: string, enabled = true) {
  return useQuery({ queryKey: ['options', key], enabled, staleTime: 60_000, queryFn: async () => ((await api.request('GET', endpoint)) as { data: { id: number; code?: string; name?: string; title?: string; label?: string }[] }).data })
}

/** The quotation screen: header, a lines grid with live totals, and the actions that follow its status. */
export function QuotationEditorPage() {
  const { id: param } = useParams()
  const isNew = param === 'new'
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const can = useAuth((s) => s.can)
  const [header, setHeader] = useState<Record<string, unknown>>(blankHeader)
  const [lines, setLines] = useState<Line[]>([])
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [printing, setPrinting] = useState(false)
  const [pick, setPick] = useState('')

  const quote = useQuery({ queryKey: ['quotation', param], enabled: !isNew, queryFn: async () => ((await api.request('GET', `/v1/quotations/${param}`)) as { data: Quote }).data })
  const q = quote.data
  const editable = isNew || q?.editable === true
  const showCost = can('quotations.view_cost')

  useEffect(() => {
    if (!q) return
    setHeader(Object.fromEntries(HEADER.map((k) => [k, q[k] ?? ''])))
    setLines(q.lines.map((l) => ({ key: ++counter, id: l.id, item_id: l.item_id, description: l.description, qty: String(Number(l.qty)), unit_id: l.unit_id, unit_label: l.unit?.code ?? '', unit_price: String(Number(l.unit_price)), discount_percent: String(Number(l.discount_percent)), lead_time_days: l.lead_time_days === null ? '' : String(l.lead_time_days), cost_price: l.cost_price == null ? '' : String(Number(l.cost_price)), cost_currency_id: l.cost_currency_id ?? null, margin_percent: l.margin_percent })))
  }, [q])

  const buyers = useOptions('buyers', '/v1/buyers?per_page=100&sort=name')
  const principals = useOptions('principals', '/v1/principals?per_page=100&sort=name')
  const people = useOptions('sales-persons', '/v1/sales-persons?per_page=100')
  const currencies = useOptions('currencies', '/v1/master/currencies?all=1')
  const payment = useOptions('payment_terms', '/v1/master/payment_terms?all=1')
  const shipping = useOptions('shipping_terms', '/v1/master/shipping_terms?all=1')
  const ports = useOptions('ports', '/v1/master/ports?all=1')
  const items = useOptions('items', '/v1/items?per_page=100&sort=code', editable)
  const factories = useQuery({ queryKey: ['factories', header.buyer_id], enabled: !!header.buyer_id, queryFn: async () => ((await api.request('GET', `/v1/buyers/${header.buyer_id}/factories`)) as { data: { id: number; name: string }[] }).data })

  const decimals = useMemo(() => {
    const c = (currencies.data as { id: number; decimals?: number }[] | undefined)?.find((r) => r.id === Number(header.currency_id))

    return c?.decimals ?? q?.currency.decimals ?? 2
  }, [currencies.data, header.currency_id, q])
  const sum = totals(lines, decimals, String(header.discount_amount || 0), String(header.tax_percent || 0))
  const set = (name: string, value: unknown) => setHeader((h) => ({ ...h, [name]: value }))
  const setLine = (key: number, patch: Partial<Line>) => setLines((ls) => ls.map((l) => (l.key === key ? { ...l, ...patch } : l)))
  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['quotation', param] })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/quotations'] })
  }
  const fail = (e: unknown, fallback: string) => {
    setErrors(fieldErrors(e))
    toast.error(e instanceof ApiError && e.status === 422 ? (Object.values(e.details ?? {})[0]?.[0] ?? e.message) : fallback)
  }

  const body = () => ({
    ...Object.fromEntries(HEADER.map((k) => [k, orNull(header[k])])),
    discount_amount: header.discount_amount || 0,
    tax_percent: header.tax_percent || 0,
    lines: lines.map((l) => ({ id: l.id, item_id: l.item_id, description: l.description, qty: l.qty, unit_id: l.unit_id, unit_price: l.unit_price || 0, discount_percent: l.discount_percent || 0, lead_time_days: orNull(l.lead_time_days), ...(showCost ? { cost_price: orNull(l.cost_price), cost_currency_id: l.cost_price === '' ? null : l.cost_currency_id } : {}) })),
  })
  const save = useMutation({
    mutationFn: () => (isNew ? api.request('POST', '/v1/quotations', { body: body() }) : api.request('PATCH', `/v1/quotations/${param}`, { body: body() })) as Promise<{ data: { id: number } }>,
    onSuccess: (r) => {
      setErrors({})
      toast.success('Quotation saved')
      refresh()
      if (isNew) navigate(`/quotations/${r.data.id}`, { replace: true })
    },
    onError: (e) => fail(e, 'Could not save the quotation'),
  })
  const act = useMutation({
    mutationFn: ({ path, payload }: { path: string; payload?: object }) => api.request('POST', `/v1/quotations/${param}/${path}`, { body: payload }) as Promise<{ data: { id: number } }>,
    onSuccess: (r, { path }) => {
      toast.success(path === 'send' ? 'Quotation sent' : path === 'revise' ? 'New revision created' : 'Done')
      refresh()
      if (path === 'revise') navigate(`/quotations/${r.data.id}`)
    },
    onError: (e) => fail(e, 'That did not work'),
  })
  const makeOrder = useMutation({
    mutationFn: () => api.request('POST', `/v1/quotations/${param}/order`) as Promise<{ data: { id: number } }>,
    onSuccess: (r) => {
      toast.success('Order created')
      navigate(`/orders/${r.data.id}`)
    },
    onError: (e) => fail(e, 'Could not create the order'),
  })
  const ask = useMutation({
    mutationFn: () => api.request('POST', `/v1/quotations/${param}/approval`, { body: {} }),
    onSuccess: () => {
      toast.success('Approval requested')
      refresh()
    },
    onError: (e) => fail(e, 'Could not ask for approval'),
  })

  async function addItem() {
    const item = (items.data as { id: number; name?: string }[] | undefined)?.find((i) => i.id === Number(pick))
    if (!item) return
    setPick('')
    const key = ++counter
    const blank: Line = { key, item_id: item.id, description: item.name ?? '', qty: '1', unit_id: null, unit_label: '', unit_price: '', discount_percent: '0', lead_time_days: '', cost_price: '', cost_currency_id: null }
    setLines((ls) => [...ls, blank])

    if (!header.currency_id) return toast.error('Choose the currency to get a suggested price')
    try {
      const { data } = (await api.request('GET', '/v1/quotations/suggest', { query: { item_id: item.id, currency_id: header.currency_id, qty: 1, date: header.quote_date, principal_id: header.principal_id || undefined } })) as { data: { unit_price: string | null; cost_price: string | null; cost_currency_id: number | null; lead_time_days: number | null; unit_id: number | null; description: string } }
      setLine(key, { unit_id: data.unit_id, unit_price: data.unit_price ? String(Number(data.unit_price)) : '', cost_price: data.cost_price ? String(Number(data.cost_price)) : '', cost_currency_id: data.cost_currency_id, lead_time_days: data.lead_time_days === null ? '' : String(data.lead_time_days) })
    } catch {
      toast.error('Could not look up a price; enter it by hand')
    }
  }

  if (!isNew && quote.isLoading) return <p>Loading…</p>
  const status = isNew ? 'draft' : (q?.status ?? '')
  const field = (name: string, label: string, type?: 'select' | 'date' | 'textarea' | 'number', opts?: FieldOption[], required = false) => (
    <FormField label={label} name={name} type={type} options={opts} required={required} value={header[name]} error={errors[name]} onChange={(v) => editable && set(name, v)} />
  )

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-semibold">
          {isNew ? 'New quotation' : `Quotation ${q?.label ?? ''}`} <span className="text-base font-normal text-ink-muted">{status}</span>
        </h1>
        <div className="flex flex-wrap gap-2">
          {editable && (isNew ? can('quotations.create') : can('quotations.update')) && <IconButton showText variant="primary" icon="check" label="Save" disabled={save.isPending} onClick={() => save.mutate()} />}
          {!isNew && status === 'draft' && can('quotations.send') && <IconButton showText variant="secondary" icon="mail" label="Send" disabled={!approvalAllowsSend(q?.approval)} onClick={() => window.confirm('Send this quotation? It is locked once sent.') && act.mutate({ path: 'send' })} />}
          {!isNew && ['sent', 'rejected', 'expired'].includes(status) && q?.is_current && can('quotations.create') && <IconButton showText variant="secondary" icon="history" label="Revise" onClick={() => act.mutate({ path: 'revise' })} />}
          {!isNew && status === 'sent' && can('quotations.update') && (
            <>
              <IconButton showText variant="secondary" icon="check" label="Accepted" onClick={() => act.mutate({ path: 'decision', payload: { outcome: 'accepted' } })} />
              <IconButton showText variant="secondary" icon="x" label="Rejected" onClick={() => act.mutate({ path: 'decision', payload: { outcome: 'rejected' } })} />
            </>
          )}
          {!isNew && ['draft', 'sent'].includes(status) && can('quotations.update') && <IconButton showText variant="secondary" icon="x" label="Cancel quotation" onClick={() => window.confirm('Cancel this quotation?') && act.mutate({ path: 'cancel' })} />}
          {!isNew && status === 'accepted' && q?.is_current && can('orders.create') && <IconButton showText variant="primary" icon="plus" label="Create order" disabled={makeOrder.isPending} onClick={() => makeOrder.mutate()} />}
          {!isNew && <IconButton showText variant="secondary" icon="printer" label="Preview and print" onClick={() => setPrinting(true)} />}
          <IconButton showText variant="secondary" icon="chevron-left" label="Back to list" onClick={() => navigate('/quotations')} />
        </div>
      </header>
      {errors.status && <p role="alert" className="text-danger">{errors.status}</p>}
      {errors.approval && <p role="alert" className="text-danger">{errors.approval}</p>}
      <ApprovalBanner approval={q?.approval} status={status} canRequest={can('approvals.request')} busy={ask.isPending} onRequest={() => ask.mutate()} />

      <div className="card grid gap-3 p-3 sm:grid-cols-2 lg:grid-cols-3">
        {field('buyer_id', 'Buyer', 'select', options(buyers.data), true)}
        {field('buyer_factory_id', 'Deliver to factory', 'select', options(factories.data?.map((f) => ({ id: f.id, name: f.name }))))}
        {field('principal_id', 'Principal', 'select', options(principals.data))}
        {field('sales_person_id', 'Sales person', 'select', options(people.data))}
        {field('quote_date', 'Date', 'date')}
        {field('valid_until', 'Valid until', 'date')}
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
              {showCost && <th className="px-2 py-2">Cost</th>}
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
                <td className="px-2 py-1"><input className="field w-20" type="number" aria-label={`Discount of line ${i + 1}`} value={l.discount_percent} disabled={!editable} onChange={(e) => setLine(l.key, { discount_percent: e.target.value })} /></td>
                <td className="px-2 py-1"><input className="field w-20" type="number" aria-label={`Delivery days of line ${i + 1}`} value={l.lead_time_days} disabled={!editable} onChange={(e) => setLine(l.key, { lead_time_days: e.target.value })} /></td>
                {showCost && (
                  <td className="px-2 py-1">
                    <input className="field w-24" type="number" aria-label={`Cost of line ${i + 1}`} value={l.cost_price} disabled={!editable} onChange={(e) => setLine(l.key, { cost_price: e.target.value })} />
                    {l.margin_percent != null && <p className="text-xs text-ink-muted">margin {l.margin_percent}%</p>}
                  </td>
                )}
                <td className="px-2 py-1 text-right">{money(lineTotal(l, decimals), decimals)}</td>
                <td className="px-2 py-1">{editable && <IconButton type="button" variant="row-danger" icon="trash" label={`Remove line ${i + 1}`} onClick={() => setLines((ls) => ls.filter((x) => x.key !== l.key))} />}</td>
              </tr>
            ))}
            {lines.length === 0 && (
              <tr>
                <td colSpan={9} className="px-2 py-3 text-ink-muted">No lines yet.</td>
              </tr>
            )}
          </tbody>
          <tfoot>
            <tr><td colSpan={showCost ? 7 : 6} className="px-2 py-1 text-right">Subtotal</td><td className="px-2 py-1 text-right">{money(sum.subtotal, decimals)}</td><td /></tr>
            <tr><td colSpan={showCost ? 7 : 6} className="px-2 py-1 text-right">Discount</td><td className="px-2 py-1 text-right">-{money(sum.discount, decimals)}</td><td /></tr>
            <tr><td colSpan={showCost ? 7 : 6} className="px-2 py-1 text-right">Tax</td><td className="px-2 py-1 text-right">{money(sum.tax, decimals)}</td><td /></tr>
            <tr className="font-bold"><td colSpan={showCost ? 7 : 6} className="px-2 py-1 text-right">Total {q?.currency.code ?? ''}</td><td className="px-2 py-1 text-right">{money(sum.total, decimals)}</td><td /></tr>
            {showCost && q?.margin_percent != null && <tr><td colSpan={7} className="px-2 py-1 text-right text-ink-muted">Margin</td><td className="px-2 py-1 text-right text-ink-muted">{q.margin_percent}%</td><td /></tr>}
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
              {options(items.data).map((o) => (
                <option key={o.value} value={o.value}>{o.label}</option>
              ))}
            </select>
          </label>
          <IconButton showText type="button" variant="secondary" icon="plus" label="Add item" disabled={!pick} onClick={() => void addItem()} />
          <IconButton showText type="button" variant="secondary" icon="plus" label="Add free-text line" onClick={() => setLines((ls) => [...ls, { key: ++counter, item_id: null, description: '', qty: '1', unit_id: null, unit_label: '', unit_price: '', discount_percent: '0', lead_time_days: '', cost_price: '', cost_currency_id: null }])} />
        </div>
      )}

      <div className="card grid gap-3 p-3 sm:grid-cols-2">
        {field('terms', 'Terms and conditions (printed)', 'textarea')}
        {field('notes', 'Internal notes (never printed)', 'textarea')}
      </div>
      {!isNew && <QuotationPrint id={Number(param)} open={printing} onClose={() => setPrinting(false)} />}
    </section>
  )
}
