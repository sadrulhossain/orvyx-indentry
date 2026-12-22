import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router'
import { api } from '../api'
import { useBranding } from '../lib/branding'
import { money } from '../lib/quotation'
import { PrintDialog } from './Print'

export const payMethods = [
  { value: 'bank_transfer', label: 'Bank transfer' },
  { value: 'cheque', label: 'Cheque' },
  { value: 'cash', label: 'Cash' },
  { value: 'other', label: 'Other' },
]

/** A commission invoice's code as a link to its page. */
export function InvoiceLink({ invoice }: { invoice: { id: number; code: string } | null }) {
  return invoice ? (
    <Link to={`/commission-invoices/${invoice.id}`} className="underline">
      {invoice.code}
    </Link>
  ) : null
}

interface InvoiceDoc {
  company: { name: string; address: string | null; phone: string | null; email: string | null; website: string | null }
  header: string | null
  footer: string | null
  bank: { bank: string; branch?: string | null; account_name: string; account_number: string; swift?: string | null } | null
  doc: { title: string; label: string; status: string; date: string; due_date: string | null; currency: string; decimals: number; total: string; paid_amount: string; outstanding: string; notes: string | null }
  party: { role: string; name: string; address: string | null; country: string | null }
  lines: { no: number; description: string; base_amount: string; rate_percent: string; line_total: string }[]
}

/** A commission invoice as it is printed: company header, the principal, what is billed and the bank account it was issued with. Never the sales person's share. */
export function InvoiceDocument({ doc }: { doc: InvoiceDoc }) {
  const branding = useBranding()
  const d = doc.doc
  const cell = 'border border-black px-2 py-1'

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
          {d.due_date && <p>Due: {d.due_date}</p>}
        </div>
        <div>
          <p className="font-semibold">{doc.party.role}</p>
          <p>{doc.party.name}</p>
          {doc.party.address && <p className="whitespace-pre-line">{doc.party.address}</p>}
          {doc.party.country && <p>{doc.party.country}</p>}
        </div>
      </div>
      <table className="w-full border-collapse">
        <thead>
          <tr>
            <th className={cell}>No</th>
            <th className={`${cell} text-left`}>Description</th>
            <th className={`${cell} text-right`}>Shipped value</th>
            <th className={`${cell} text-right`}>Rate %</th>
            <th className={`${cell} text-right`}>Commission ({d.currency})</th>
          </tr>
        </thead>
        <tbody>
          {doc.lines.map((l) => (
            <tr key={l.no}>
              <td className={cell}>{l.no}</td>
              <td className={cell}>{l.description}</td>
              <td className={`${cell} text-right`}>{money(l.base_amount, d.decimals)}</td>
              <td className={`${cell} text-right`}>{Number(l.rate_percent)}</td>
              <td className={`${cell} text-right`}>{money(l.line_total, d.decimals)}</td>
            </tr>
          ))}
        </tbody>
      </table>
      <p className="text-right text-base font-semibold">
        Total {d.currency} {money(d.total, d.decimals)}
      </p>
      {Number(d.paid_amount) > 0 && (
        <p className="text-right">
          Received {money(d.paid_amount, d.decimals)} · Outstanding {money(d.outstanding, d.decimals)}
        </p>
      )}
      {d.notes && <p className="whitespace-pre-line">{d.notes}</p>}
      {doc.bank && (
        <section>
          <h3 className="font-semibold">Bank account</h3>
          <p>
            {doc.bank.account_name}, {doc.bank.bank}
            {doc.bank.branch ? `, ${doc.bank.branch}` : ''} · Account {doc.bank.account_number}
            {doc.bank.swift ? ` · SWIFT ${doc.bank.swift}` : ''}
          </p>
        </section>
      )}
      {doc.footer && <p className="whitespace-pre-line border-t border-black pt-2 text-xs">{doc.footer}</p>}
    </article>
  )
}

export function InvoicePrint({ id, open, onClose }: { id: number; open: boolean; onClose: () => void }) {
  const doc = useQuery({ queryKey: ['commission-invoice-doc', id], enabled: open, queryFn: async () => ((await api.request('GET', `/v1/commission-invoices/${id}/document`)) as { data: InvoiceDoc }).data })

  return (
    <PrintDialog open={open} title="Commission invoice" onClose={onClose}>
      {doc.data ? <InvoiceDocument doc={doc.data} /> : <p>Loading…</p>}
    </PrintDialog>
  )
}
