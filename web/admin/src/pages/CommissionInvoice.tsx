import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { InvoicePrint, payMethods } from '../components/BillingPanels'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { message } from '../components/PartyPanels'
import { toast } from '../components/Toast'
import { fieldErrors } from '../lib/crud'
import { money } from '../lib/quotation'

interface Invoice {
  id: number
  code: string
  status: string
  payment_status: string | null
  overdue: boolean
  editable: boolean
  principal: string | null
  currency: string | null
  invoice_date: string
  due_date: string | null
  total: string
  paid_amount: string
  outstanding: string
  notes: string | null
  lines: { id: number; shipment: string | null; order: string | null; rule_name: string; base_amount: string; rate_percent: string; amount: string }[]
  receipts: { id: number; code: string; status: string; received_on: string; amount: string; method_label: string; reference: string | null }[]
}

/** One commission invoice: what it bills, issue or cancel it, record the money received against it, print it. */
export function CommissionInvoicePage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const can = useAuth((s) => s.can)
  const [due, setDue] = useState<string | null>(null)
  const [notes, setNotes] = useState<string | null>(null)
  const [receipt, setReceipt] = useState({ amount: '', received_on: '', method: 'bank_transfer', reference: '' })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [printing, setPrinting] = useState(false)

  const query = useQuery({ queryKey: ['commission-invoice', id], queryFn: async () => ((await api.request('GET', `/v1/commission-invoices/${id}`)) as { data: Invoice }).data })
  const inv = query.data

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['commission-invoice', id] })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/commission-invoices'] })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/money-receipts'] })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/commissions'] })
  }
  const fail = (e: unknown, fallback: string) => {
    setErrors(fieldErrors(e))
    toast.error(message(e, fallback))
  }
  const act = (label: string, run: () => Promise<unknown>, done: string) => ({
    mutationKey: [label],
    mutationFn: run,
    onSuccess: () => {
      setErrors({})
      toast.success(done)
      refresh()
    },
    onError: (e: unknown) => fail(e, `Could not ${label}`),
  })
  const save = useMutation(act('save the invoice', () => api.request('PATCH', `/v1/commission-invoices/${id}`, { body: { due_date: due ?? inv?.due_date ?? null, notes: notes ?? inv?.notes ?? null } }), 'Invoice saved'))
  const issue = useMutation(act('issue the invoice', () => api.request('POST', `/v1/commission-invoices/${id}/issue`), 'Invoice issued'))
  const cancel = useMutation(act('cancel the invoice', () => api.request('POST', `/v1/commission-invoices/${id}/cancel`), 'Invoice cancelled'))
  const remove = useMutation({
    mutationFn: () => api.request('DELETE', `/v1/commission-invoices/${id}`),
    onSuccess: () => {
      toast.success('Invoice deleted')
      void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/commission-invoices'] })
      navigate('/commission-invoices')
    },
    onError: (e) => fail(e, 'Could not delete the invoice'),
  })
  const receive = useMutation({
    ...act(
      'record the receipt',
      () => api.request('POST', `/v1/commission-invoices/${id}/receipts`, { body: { amount: receipt.amount, method: receipt.method, received_on: receipt.received_on || undefined, reference: receipt.reference || null } }),
      'Receipt recorded',
    ),
    onSuccess: () => {
      setReceipt({ amount: '', received_on: '', method: 'bank_transfer', reference: '' })
      setErrors({})
      toast.success('Receipt recorded')
      refresh()
    },
  })

  if (query.isLoading || !inv) return <p>Loading…</p>

  const status = inv.payment_status ? `${inv.status}, ${inv.payment_status}` : inv.status

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-semibold">
          Commission invoice {inv.code} <span className="text-base font-normal text-ink-muted">{status}</span>
          {inv.overdue && <span className="ml-2 text-base font-normal text-danger">overdue</span>}
        </h1>
        <div className="flex flex-wrap gap-2">
          {inv.editable && can('commission_invoices.update') && <IconButton showText variant="primary" icon="save" label="Save" disabled={save.isPending} onClick={() => save.mutate()} />}
          {inv.editable && can('commission_invoices.issue') && <IconButton showText variant="secondary" icon="check" label="Issue" disabled={issue.isPending} onClick={() => issue.mutate()} />}
          {['draft', 'issued'].includes(inv.status) && can('commission_invoices.issue') && (
            <IconButton showText variant="secondary" icon="x" label="Cancel invoice" onClick={() => window.confirm(`Cancel ${inv.code}?`) && cancel.mutate()} />
          )}
          {inv.editable && can('commission_invoices.delete') && <IconButton showText variant="secondary" icon="trash" label="Delete" onClick={() => window.confirm(`Delete ${inv.code}?`) && remove.mutate()} />}
          <IconButton showText variant="secondary" icon="printer" label="Print" onClick={() => setPrinting(true)} />
          <IconButton showText variant="secondary" icon="chevron-left" label="Back to list" onClick={() => navigate('/commission-invoices')} />
        </div>
      </header>
      {['status', 'commission_ids'].map((k) => errors[k] && <p key={k} role="alert" className="text-danger">{errors[k]}</p>)}
      <p className="text-sm text-ink-muted">
        {inv.principal} · {inv.invoice_date} · Total {inv.currency} {money(inv.total, 2)} · Received {money(inv.paid_amount, 2)} · Outstanding {money(inv.outstanding, 2)}
      </p>
      {inv.editable && (
        <div className="card grid gap-3 p-3 sm:grid-cols-2">
          <FormField label="Due date" name="due_date" type="date" value={due ?? inv.due_date ?? ''} error={errors.due_date} onChange={(v) => setDue(String(v))} />
          <FormField label="Notes" name="notes" type="textarea" value={notes ?? inv.notes ?? ''} error={errors.notes} onChange={(v) => setNotes(String(v))} />
        </div>
      )}

      <div className="card overflow-x-auto">
        <table className="w-full text-left">
          <thead className="border-b border-line bg-surface-muted text-ink-muted">
            <tr>
              <th className="px-2 py-2">Shipment</th>
              <th className="px-2 py-2">Order</th>
              <th className="px-2 py-2">Rule</th>
              <th className="px-2 py-2">Shipped value</th>
              <th className="px-2 py-2">Rate %</th>
              <th className="px-2 py-2">Commission</th>
            </tr>
          </thead>
          <tbody>
            {inv.lines.map((l) => (
              <tr key={l.id} className="border-b border-line">
                <td className="px-2 py-1">{l.shipment}</td>
                <td className="px-2 py-1">{l.order}</td>
                <td className="px-2 py-1">{l.rule_name}</td>
                <td className="px-2 py-1">{money(l.base_amount, 2)}</td>
                <td className="px-2 py-1">{Number(l.rate_percent)}</td>
                <td className="px-2 py-1">{money(l.amount, 2)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <fieldset className="card space-y-2 p-3">
        <legend className="font-semibold">Money received</legend>
        {inv.receipts.length === 0 && <p className="text-sm text-ink-muted">Nothing received yet.</p>}
        {inv.receipts.map((r) => (
          <div key={r.id} className="flex flex-wrap items-center justify-between gap-2">
            <span className={r.status === 'void' ? 'line-through text-ink-muted' : ''}>
              {r.code} · {r.received_on} · {money(r.amount, 2)} · {r.method_label}
              {r.reference ? ` · ${r.reference}` : ''}
            </span>
            {r.status === 'recorded' && can('money_receipts.void') && (
              <IconButton
                variant="secondary"
                icon="x"
                label={`Void ${r.code}`}
                onClick={() => window.confirm(`Void ${r.code}?`) && api.request('POST', `/v1/money-receipts/${r.id}/void`).then(() => { toast.success('Receipt voided'); refresh() }, (e) => fail(e, 'Could not void the receipt'))}
              />
            )}
          </div>
        ))}
        {inv.status === 'issued' && can('money_receipts.create') && Number(inv.outstanding) > 0 && (
          <form
            className="grid gap-2 sm:grid-cols-5"
            onSubmit={(e) => {
              e.preventDefault()
              receive.mutate()
            }}
          >
            <FormField label="Amount" name="amount" type="number" value={receipt.amount} error={errors.amount} onChange={(v) => setReceipt({ ...receipt, amount: String(v) })} />
            <FormField label="Received on" name="received_on" type="date" value={receipt.received_on} error={errors.received_on} onChange={(v) => setReceipt({ ...receipt, received_on: String(v) })} />
            <FormField label="Method" name="method" type="select" options={payMethods} value={receipt.method} error={errors.method} onChange={(v) => setReceipt({ ...receipt, method: String(v) })} />
            <FormField label="Reference" name="reference" value={receipt.reference} error={errors.reference} onChange={(v) => setReceipt({ ...receipt, reference: String(v) })} />
            <div className="flex items-end">
              <IconButton showText variant="primary" icon="plus" label="Record receipt" type="submit" disabled={receive.isPending || receipt.amount === ''} />
            </div>
          </form>
        )}
      </fieldset>
      {printing && <InvoicePrint id={inv.id} open onClose={() => setPrinting(false)} />}
    </section>
  )
}
