import { useQuery } from '@tanstack/react-query'
import { api } from '../api'
import { useBranding } from '../lib/branding'
import { money } from '../lib/quotation'
import { PrintDialog } from './Print'

export interface TradeDoc {
  company: { name: string; address: string | null; phone: string | null; email: string | null; website: string | null }
  header: string | null
  footer: string | null
  bank: { bank: string; branch?: string | null; account_name: string; account_number: string; swift?: string | null } | null
  doc: {
    title: string
    label: string
    status: string
    date: string
    valid_until: string | null
    reference: string | null
    currency: string
    decimals: number
    terms: string | null
    payment_term: string | null
    shipping_term: string | null
    port: string | null
    delivery_note: string | null
    subtotal: string
    discount_amount: string
    tax_percent: string
    tax_amount: string
    total: string
  }
  party: { role: string; name: string; address: string | null; country: string | null; attention: string | null }
  lines: { no: number; code: string | null; description: string; qty: string; unit: string | null; unit_price: string; discount_percent: string; line_total: string }[]
}

/** A proforma invoice or a purchase order as it is printed: company header, the other party, lines, totals, terms and (for the invoice) the bank account. Never the cost. */
export function TradeDocument({ doc }: { doc: TradeDoc }) {
  const branding = useBranding()
  const d = doc.doc
  const dec = d.decimals
  const cell = 'border border-black px-2 py-1'
  const cancelled = d.status === 'cancelled'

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
            {cancelled ? ' (cancelled)' : ''}
          </h2>
          <p>Date: {d.date}</p>
          {d.valid_until && <p>Valid until: {d.valid_until}</p>}
          {d.reference && <p>{d.reference}</p>}
        </div>
        <div className="text-right">
          <p className="text-xs uppercase">{doc.party.role}</p>
          <p className="font-semibold">{doc.party.name}</p>
          {doc.party.address && <p className="whitespace-pre-line">{doc.party.address}</p>}
          {doc.party.country && <p>{doc.party.country}</p>}
          {doc.party.attention && <p>Attention: {doc.party.attention}</p>}
        </div>
      </div>
      <table className="w-full border-collapse">
        <thead>
          <tr className="bg-gray-100 text-left">
            <th className={cell}>#</th>
            <th className={cell}>Description</th>
            <th className={`${cell} text-right`}>Qty</th>
            <th className={`${cell} text-right`}>Unit price ({d.currency})</th>
            <th className={`${cell} text-right`}>Disc.</th>
            <th className={`${cell} text-right`}>Amount ({d.currency})</th>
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
              <td className={`${cell} text-right`}>{money(l.unit_price, Math.max(2, dec))}</td>
              <td className={`${cell} text-right`}>{Number(l.discount_percent) ? `${Number(l.discount_percent)}%` : ''}</td>
              <td className={`${cell} text-right`}>{money(l.line_total, dec)}</td>
            </tr>
          ))}
        </tbody>
        <tfoot>
          {(Number(d.discount_amount) > 0 || Number(d.tax_percent) > 0) && (
            <tr>
              <td colSpan={5} className={`${cell} text-right`}>
                Subtotal
              </td>
              <td className={`${cell} text-right`}>{money(d.subtotal, dec)}</td>
            </tr>
          )}
          {Number(d.discount_amount) > 0 && (
            <tr>
              <td colSpan={5} className={`${cell} text-right`}>
                Discount
              </td>
              <td className={`${cell} text-right`}>-{money(d.discount_amount, dec)}</td>
            </tr>
          )}
          {Number(d.tax_percent) > 0 && (
            <tr>
              <td colSpan={5} className={`${cell} text-right`}>
                Tax ({Number(d.tax_percent)}%)
              </td>
              <td className={`${cell} text-right`}>{money(d.tax_amount, dec)}</td>
            </tr>
          )}
          <tr className="font-bold">
            <td colSpan={5} className={`${cell} text-right`}>
              Total ({d.currency})
            </td>
            <td className={`${cell} text-right`}>{money(d.total, dec)}</td>
          </tr>
        </tfoot>
      </table>
      <dl className="grid grid-cols-2 gap-x-6">
        {([['Payment', d.payment_term], ['Shipping terms', d.shipping_term], ['Destination', d.port], ['Delivery', d.delivery_note]] as const)
          .filter(([, v]) => v)
          .map(([label, value]) => (
            <div key={label} className="flex gap-2">
              <dt className="font-semibold">{label}:</dt>
              <dd>{value}</dd>
            </div>
          ))}
      </dl>
      {d.terms && (
        <section>
          <h3 className="font-semibold">Terms and conditions</h3>
          <p className="whitespace-pre-line">{d.terms}</p>
        </section>
      )}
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

/** Preview of a proforma invoice (`kind="proforma-invoices"`) or a purchase order (`"purchase-orders"`); Print saves it as PDF through the browser. */
export function TradePrint({ kind, id, open, onClose }: { kind: 'proforma-invoices' | 'purchase-orders'; id: number; open: boolean; onClose: () => void }) {
  const doc = useQuery({ queryKey: ['trade-doc', kind, id], enabled: open, queryFn: async () => ((await api.request('GET', `/v1/${kind}/${id}/document`)) as { data: TradeDoc }).data })

  return (
    <PrintDialog open={open} title={kind === 'proforma-invoices' ? 'Proforma invoice' : 'Purchase order'} onClose={onClose}>
      {doc.data ? <TradeDocument doc={doc.data} /> : <p>Loading…</p>}
    </PrintDialog>
  )
}
