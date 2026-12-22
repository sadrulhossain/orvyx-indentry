import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { toast } from '../components/Toast'
import { downloadFile, queryString } from '../lib/download'
import { money } from '../lib/quotation'

type Row = Record<string, string | number>

interface Report {
  key: 'sales' | 'commission' | 'receivables'
  title: string
  permission: string
  /** The grouping choices; none for a report with fixed groups. */
  groups?: { value: string; label: string }[]
  /** Columns after the group label: key, header, whether it is money. */
  columns: [string, string, boolean][]
  labelHeader: (by: string) => string
  dated: boolean
  file: string
}

export const reports: Report[] = [
  {
    key: 'sales',
    title: 'Sales',
    permission: 'reports.view',
    groups: [{ value: 'month', label: 'Month' }, { value: 'buyer', label: 'Buyer' }, { value: 'sales_person', label: 'Sales person' }, { value: 'principal', label: 'Principal' }],
    columns: [['currency', 'Currency', false], ['orders', 'Orders', false], ['total', 'Total', true]],
    labelHeader: (by) => ({ month: 'Month', buyer: 'Buyer', sales_person: 'Sales person', principal: 'Principal' })[by] ?? 'Group',
    dated: true,
    file: 'sales-report.csv',
  },
  {
    key: 'commission',
    title: 'Commission statement',
    permission: 'commission_statement.view',
    groups: [{ value: 'principal', label: 'Principal' }, { value: 'sales_person', label: 'Sales person' }],
    columns: [['currency', 'Currency', false], ['accrued', 'Accrued', true], ['invoiced', 'Invoiced', true], ['paid_invoices', 'On paid invoices', true], ['sales_share', 'Sales share', true], ['sales_earned', 'Share earned', true]],
    labelHeader: (by) => (by === 'sales_person' ? 'Sales person' : 'Principal'),
    dated: true,
    file: 'commission-statement.csv',
  },
  {
    key: 'receivables',
    title: 'Commission receivable',
    permission: 'commission_statement.view',
    columns: [['currency', 'Currency', false], ['not_due', 'Not due', true], ['d1_30', '1 to 30 days', true], ['d31_60', '31 to 60 days', true], ['d61_plus', 'Over 60 days', true], ['total', 'Total', true]],
    labelHeader: () => 'Principal',
    dated: false,
    file: 'receivables.csv',
  },
]

/** The reports the user may see, one at a time: pick a report, a grouping and a date range, read the table or download it as CSV. */
export function ReportsPage() {
  const can = useAuth((s) => s.can)
  const allowed = reports.filter((r) => can(r.permission))
  const [key, setKey] = useState<Report['key']>(allowed[0]?.key ?? 'sales')
  const [by, setBy] = useState('')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const report = allowed.find((r) => r.key === key) ?? allowed[0]
  const grouping = by && report?.groups?.some((g) => g.value === by) ? by : report?.groups?.[0]?.value
  const params = { by: report?.groups ? grouping : undefined, from: report?.dated ? from : undefined, to: report?.dated ? to : undefined }

  const query = useQuery({
    queryKey: ['report', report?.key, params],
    enabled: report !== undefined,
    queryFn: async () => ((await api.request('GET', `/v1/reports/${report!.key}${queryString(params)}`)) as { data: Row[]; meta?: { from?: string; to?: string; as_of?: string } }),
  })

  if (!report) return <p>You cannot view reports.</p>

  const exportCsv = () => downloadFile(`/v1/reports/${report.key}`, report.file, { ...params, format: 'csv' }).catch(() => toast.error('Could not download the report'))
  const rows = query.data?.data ?? []

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-semibold">Reports</h1>
        <IconButton showText variant="secondary" icon="download" label="Download CSV" onClick={exportCsv} />
      </header>
      <div className="card grid gap-3 p-3 sm:grid-cols-2 lg:grid-cols-4">
        <FormField label="Report" name="report" type="select" options={allowed.map((r) => ({ value: r.key, label: r.title }))} value={report.key} onChange={(v) => { setKey(v as Report['key']); setBy('') }} />
        {report.groups && <FormField label="Group by" name="by" type="select" options={report.groups} value={grouping} onChange={(v) => setBy(String(v))} />}
        {report.dated && <FormField label="From" name="from" type="date" value={from} onChange={(v) => setFrom(String(v))} />}
        {report.dated && <FormField label="To" name="to" type="date" value={to} onChange={(v) => setTo(String(v))} />}
      </div>
      {query.isError && <p role="alert" className="text-danger">Could not load the report.</p>}
      <p className="text-sm text-ink-muted">
        {query.data?.meta?.from ? `${query.data.meta.from} to ${query.data.meta.to}. ` : ''}
        {query.data?.meta?.as_of ? `As of ${query.data.meta.as_of}. ` : ''}
        {query.data && rows.length === 0 ? 'Nothing to report for these choices.' : ''}
      </p>
      {rows.length > 0 && (
        <div className="card overflow-x-auto">
          <table className="w-full text-left">
            <thead className="border-b border-line bg-surface-muted text-ink-muted">
              <tr>
                <th className="px-2 py-2">{report.labelHeader(grouping ?? '')}</th>
                {report.columns.map(([k, header, isMoney]) => (
                  <th key={k} className={`px-2 py-2 ${isMoney ? 'text-right' : ''}`}>
                    {header}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {rows.map((r) => (
                <tr key={`${r.label}-${r.currency}`} className="border-b border-line">
                  <td className="px-2 py-1">{r.label}</td>
                  {report.columns.map(([k, , isMoney]) => (
                    <td key={k} className={`px-2 py-1 ${isMoney ? 'text-right' : ''}`}>
                      {isMoney ? money(r[k], 2) : r[k]}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  )
}
