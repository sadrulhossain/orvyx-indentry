import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { ActivityFeed } from '../components/ActivityFeed'
import { BarChart } from '../components/BarChart'
import { Icon } from '../components/Icon'

/** Dashboard card order: key => [label, admin path, icon]. The API only returns counts the user may see. */
const CARDS: Record<string, [string, string, string]> = {
  users: ['Users', '/users', 'users'],
  roles: ['Roles', '/roles', 'shield'],
  leads_open: ['Open leads', '/leads', 'users'],
  quotations_open: ['Open quotations', '/quotations', 'file-text'],
  orders_open: ['Open orders', '/orders', 'list'],
  shipments_in_transit: ['Shipments in transit', '/shipments', 'list'],
  shipments_overdue: ['Shipments overdue', '/shipments', 'bell'],
  invoices_unpaid: ['Unpaid commission invoices', '/commission-invoices', 'file-text'],
}

/** `2026-12-07` as a calendar date, with no timezone shift. */
const day = (iso: string, options: Intl.DateTimeFormatOptions) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-GB', options)

/** `2026-12` as a month name. */
const monthName = (ym: string, month: 'long' | 'short') => new Date(`${ym}-01T00:00:00`).toLocaleDateString('en-GB', { month, year: 'numeric' })

export function Dashboard() {
  const name = useAuth((s) => s.user?.name)
  const counts = useQuery({
    queryKey: ['dashboard'],
    queryFn: async () => (await api.request('GET', '/v1/dashboard')) as { data: Record<string, number>; series?: { changes_by_day?: { date: string; count: number }[]; orders_by_month?: { month: string; count: number }[]; receivable?: { currency: string; amount: string }[] } },
  })

  const changes = counts.data?.series?.changes_by_day
  const orders = counts.data?.series?.orders_by_month
  const receivable = counts.data?.series?.receivable

  return (
    <section className="space-y-6">
      <header className="rounded-2xl bg-gradient-to-br from-primary-600 to-primary-800 p-4 sm:p-6 text-white shadow-lg">
        <h1 className="text-2xl font-bold">Dashboard</h1>
        <p className="mt-1 text-white/85">Welcome back, {name}. Here is what is happening in your workspace.</p>
      </header>

      {counts.isError && (
        <p role="alert" className="text-danger">
          Could not load the counts.
        </p>
      )}

      <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
        {Object.entries(CARDS)
          .filter(([key]) => counts.data && key in counts.data.data)
          .map(([key, [label, path, icon]]) => (
            <Link key={key} to={path} className="card group p-4 transition hover:-translate-y-0.5 hover:border-primary-400 hover:shadow-md">
              <span className="flex size-10 items-center justify-center rounded-lg bg-primary-100 text-primary-600 transition group-hover:bg-primary-600 group-hover:text-white">
                <Icon name={icon} className="size-5" />
              </span>
              <p className="mt-3 text-3xl font-bold" data-testid={`count-${key}`}>
                {counts.data?.data[key]}
              </p>
              <p className="text-ink-muted">{label}</p>
            </Link>
          ))}
      </div>

      {receivable && receivable.length > 0 && (
        <p className="card p-4" data-testid="receivable">
          Commission still owed to us: {receivable.map((r) => `${r.currency} ${Number(r.amount).toLocaleString(undefined, { minimumFractionDigits: 2 })}`).join(' · ')}
        </p>
      )}

      {orders && (
        <BarChart
          title="Orders in the last 6 months"
          valueLabel="Orders"
          variant="columns"
          data={orders.map((o) => ({ label: monthName(o.month, 'long'), short: monthName(o.month, 'short'), value: o.count }))}
        />
      )}

      {changes && (
        <BarChart
          title="Changes in the last 14 days"
          valueLabel="Changes"
          data={changes.map((c) => ({ label: day(c.date, { day: 'numeric', month: 'long' }), short: day(c.date, { day: 'numeric', month: 'short' }), value: c.count }))}
        />
      )}

      <ActivityFeed />
    </section>
  )
}
