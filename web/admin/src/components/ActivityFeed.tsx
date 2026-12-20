import { useQuery } from '@tanstack/react-query'
import { api } from '../api'
import { useAuth } from '../auth/store'
import type { AuditEntry } from '../pages/AuditLog'

/** "a@x.test updated User Rafi". */
export function activityText(e: Pick<AuditEntry, 'user' | 'event' | 'auditable_type' | 'auditable'>): string {
  const type = e.auditable_type?.replace(/([a-z])([A-Z])/g, '$1 $2').toLowerCase()

  return [e.user ?? 'System', e.event.replace(/_/g, ' '), type, e.auditable].filter(Boolean).join(' ')
}

/**
 * Recent changes from the audit log: everything, or one record's history with `type` (model short name) and `id`.
 * Renders nothing without audit.view.
 */
export function ActivityFeed({ type, id, limit = 10 }: { type?: string; id?: number; limit?: number }) {
  const allowed = useAuth((s) => s.can('audit.view'))
  const feed = useQuery({
    queryKey: ['activity', type, id, limit],
    enabled: allowed,
    queryFn: async () =>
      ((await api.request('GET', '/v1/audit-logs', { query: { per_page: limit, auditable_type: type, auditable_id: id } })) as { data: AuditEntry[] }).data,
  })

  if (!allowed) return null

  return (
    <section className="card p-4" aria-label="Recent activity">
      <h2 className="mb-2 text-lg font-semibold">Recent activity</h2>
      {feed.isError && <p className="text-danger">Could not load the activity.</p>}
      {feed.data?.length === 0 && <p className="text-ink-muted">Nothing yet.</p>}
      <ul className="divide-y divide-line">
        {feed.data?.map((e) => (
          <li key={e.id} className="flex flex-wrap justify-between gap-x-3 py-1.5">
            <span>{activityText(e)}</span>
            <time className="text-sm text-ink-muted" dateTime={e.created_at}>
              {new Date(e.created_at).toLocaleString()}
            </time>
          </li>
        ))}
      </ul>
    </section>
  )
}
