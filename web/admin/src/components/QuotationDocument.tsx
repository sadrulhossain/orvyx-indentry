import { useQuery } from '@tanstack/react-query'
import { api } from '../api'
import { useBranding } from '../lib/branding'
import { money } from '../lib/quotation'
import { PrintDialog } from './Print'

export interface QuotationDoc {
  company: { name: string; address: string | null; phone: string | null; email: string | null; website: string | null }
  header: string | null
  footer: string | null
  bank: { bank: string; branch?: string | null; account_name: string; account_number: string; swift?: string | null; currency?: string | null } | null
  quotation: {
    label: string
    status: string
    quote_date: string
    valid_until: string
    currency: string
    decimals: number
    delivery_note: string | null
    terms: string | null
    payment_term: string | null
    shipping_term: string | null
    port: string | null
    principal: string | null
    sales_person: string | null
    subtotal: string
    discount_amount: string
    tax_percent: string
    tax_amount: string
    total: string
  }
  buyer: { name: string; address: string | null; country: string | null; attention: string | null; factory: string | null }
  lines: { no: number; code: string | null; description: string; qty: string; unit: string | null; unit_price: string; discount_percent: string; line_total: string; lead_time_days: number | null }[]
}

/** The quotation as it goes to the buyer: company header, buyer, lines, totals, terms, bank account. It never shows the internal cost. */
export function QuotationDocument({ doc }: { doc: QuotationDoc }) {
  const branding = useBranding()
  const { quotation: q } = doc
  const d = q.decimals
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
          <h2 className="text-xl font-semibold">Quotation {q.label}</h2>
          <p>Date: {q.quote_date}</p>
          <p>Valid until: {q.valid_until}</p>
          {q.sales_person && <p>Contact: {q.sales_person}</p>}
        </div>
        <div className="text-right">
          <p className="font-semibold">{doc.buyer.name}</p>
          {doc.buyer.address && <p className="whitespace-pre-line">{doc.buyer.address}</p>}
          {doc.buyer.country && <p>{doc.buyer.country}</p>}
          {doc.buyer.attention && <p>Attention: {doc.buyer.attention}</p>}
        </div>
      </div>
      <table className="w-full border-collapse">
        <thead>
          <tr className="bg-gray-100 text-left">
            <th className={cell}>#</th>
            <th className={cell}>Description</th>
            <th className={`${cell} text-right`}>Qty</th>
            <th className={`${cell} text-right`}>Unit price ({q.currency})</th>
            <th className={`${cell} text-right`}>Disc.</th>
            <th className={`${cell} text-right`}>Amount ({q.currency})</th>
          </tr>
        </thead>
        <tbody>
          {doc.lines.map((l) => (
            <tr key={l.no}>
              <td className={cell}>{l.no}</td>
              <td className={cell}>
                {l.code ? `${l.code} · ` : ''}
                {l.description}
                {l.lead_time_days !== null && <span className="block text-xs">Delivery: {l.lead_time_days} days</span>}
              </td>
              <td className={`${cell} text-right`}>
                {Number(l.qty)} {l.unit ?? ''}
              </td>
              <td className={`${cell} text-right`}>{money(l.unit_price, Math.max(2, d))}</td>
              <td className={`${cell} text-right`}>{Number(l.discount_percent) ? `${Number(l.discount_percent)}%` : ''}</td>
              <td className={`${cell} text-right`}>{money(l.line_total, d)}</td>
            </tr>
          ))}
        </tbody>
        <tfoot>
          <tr>
            <td colSpan={5} className={`${cell} text-right`}>Subtotal</td>
            <td className={`${cell} text-right`}>{money(q.subtotal, d)}</td>
          </tr>
          {Number(q.discount_amount) > 0 && (
            <tr>
              <td colSpan={5} className={`${cell} text-right`}>Discount</td>
              <td className={`${cell} text-right`}>-{money(q.discount_amount, d)}</td>
            </tr>
          )}
          {Number(q.tax_percent) > 0 && (
            <tr>
              <td colSpan={5} className={`${cell} text-right`}>Tax ({Number(q.tax_percent)}%)</td>
              <td className={`${cell} text-right`}>{money(q.tax_amount, d)}</td>
            </tr>
          )}
          <tr className="font-bold">
            <td colSpan={5} className={`${cell} text-right`}>Total ({q.currency})</td>
            <td className={`${cell} text-right`}>{money(q.total, d)}</td>
          </tr>
        </tfoot>
      </table>
      <dl className="grid grid-cols-2 gap-x-6">
        {([['Payment', q.payment_term], ['Shipping terms', q.shipping_term], ['Destination', q.port], ['Delivery', q.delivery_note], ['Principal', q.principal]] as const)
          .filter(([, v]) => v)
          .map(([label, value]) => (
            <div key={label} className="flex gap-2">
              <dt className="font-semibold">{label}:</dt>
              <dd>{value}</dd>
            </div>
          ))}
      </dl>
      {q.terms && (
        <section>
          <h3 className="font-semibold">Terms and conditions</h3>
          <p className="whitespace-pre-line">{q.terms}</p>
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

/** Preview on paper-white; Print saves it as PDF through the browser. */
export function QuotationPrint({ id, open, onClose }: { id: number; open: boolean; onClose: () => void }) {
  const doc = useQuery({ queryKey: ['quotation-doc', id], enabled: open, queryFn: async () => ((await api.request('GET', `/v1/quotations/${id}/document`)) as { data: QuotationDoc }).data })

  return (
    <PrintDialog open={open} title="Quotation" onClose={onClose}>
      {doc.data ? <QuotationDocument doc={doc.data} /> : <p>Loading…</p>}
    </PrintDialog>
  )
}
