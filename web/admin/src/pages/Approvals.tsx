import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { IconButton } from '../components/IconButton'
import { message } from '../components/PartyPanels'
import { toast } from '../components/Toast'

interface ApprovalRow {
  id: number
  status: string
  reasons: string[]
  request_note: string | null
  decision_note: string | null
  created_at: string
  decided_at: string | null
  requested_by: number
  requester: { id: number; name: string }
  decider: { id: number; name: string } | null
  quotation: { id: number; label: string; total: string; currency: string | null; buyer: string | null } | null
}

const views = [
  { key: 'pending', label: 'Waiting', query: { status: 'pending' } },
  { key: 'mine', label: 'My requests', query: { mine: '1' } },
  { key: 'all', label: 'History', query: {} },
]

/** Whether this user may decide the request: they can decide, and it is not their own (the API enforces the same; the superadmin is the exception). */
export function canDecide(row: Pick<ApprovalRow, 'status' | 'requested_by'>, userId: number | undefined, can: (permission: string) => boolean, isSuperadmin: boolean): boolean {
  return row.status === 'pending' && can('approvals.decide') && (isSuperadmin || row.requested_by !== userId)
}

/** Requests for approval of quotations: decide them, follow your own, and read what was decided. */
export function ApprovalsPage() {
  const queryClient = useQueryClient()
  const can = useAuth((s) => s.can)
  const me = useAuth((s) => s.user)
  const [view, setView] = useState('pending')
  const [rejecting, setRejecting] = useState<number | null>(null)
  const [note, setNote] = useState('')
  const query = views.find((v) => v.key === view)!.query

  const list = useQuery({
    queryKey: ['approvals', view],
    placeholderData: keepPreviousData,
    queryFn: async () => ((await api.request('GET', '/v1/approvals', { query: { per_page: 50, ...query } })) as { data: ApprovalRow[] }).data,
  })
  const done = () => {
    setRejecting(null)
    setNote('')
    void queryClient.invalidateQueries({ queryKey: ['approvals'] })
  }
  const decide = useMutation({
    mutationFn: ({ id, outcome, text }: { id: number; outcome: 'approved' | 'rejected'; text?: string }) => api.request('POST', `/v1/approvals/${id}/decision`, { body: { outcome, note: text || null } }),
    onSuccess: (_, v) => {
      toast.success(v.outcome === 'approved' ? 'Approved' : 'Rejected')
      done()
    },
    onError: (e) => toast.error(message(e, 'Could not record the decision')),
  })
  const withdraw = useMutation({
    mutationFn: (id: number) => api.request('POST', `/v1/approvals/${id}/withdraw`),
    onSuccess: () => {
      toast.success('Request withdrawn')
      done()
    },
    onError: (e) => toast.error(message(e, 'Could not withdraw the request')),
  })

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-semibold">Approvals</h1>
        <div role="tablist" aria-label="Show" className="flex gap-2">
          {views.map((v) => (
            <button key={v.key} role="tab" aria-selected={view === v.key} type="button" className={`btn ${view === v.key ? 'btn-primary' : 'btn-secondary'}`} onClick={() => setView(v.key)}>
              {v.label}
            </button>
          ))}
        </div>
      </header>
      {list.data?.length === 0 && <p className="card p-4 text-ink-muted">Nothing here.</p>}
      <ul className="space-y-3">
        {list.data?.map((r) => (
          <li key={r.id} className="card space-y-2 p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="font-semibold">
                {r.quotation ? (
                  <Link to={`/quotations/${r.quotation.id}`} className="underline">
                    {r.quotation.label}
                  </Link>
                ) : (
                  'Quotation'
                )}{' '}
                <span className="font-normal text-ink-muted">
                  {r.quotation?.buyer} · {r.quotation?.currency} {Number(r.quotation?.total ?? 0).toLocaleString(undefined, { minimumFractionDigits: 2 })}
                </span>
              </p>
              <span className={r.status === 'rejected' ? 'font-semibold text-danger' : r.status === 'approved' ? 'font-semibold text-success' : 'text-ink-muted'}>{r.status}</span>
            </div>
            <p className="text-sm">
              Asked by {r.requester.name} on {r.created_at.slice(0, 10)}. Why: {r.reasons.join(', ') || '-'}.
              {r.request_note ? ` Note: ${r.request_note}` : ''}
            </p>
            {r.decider && (
              <p className="text-sm">
                {r.status === 'withdrawn' ? 'Withdrawn' : `Decided by ${r.decider.name}`}
                {r.decided_at ? ` on ${r.decided_at.slice(0, 10)}` : ''}.{r.decision_note ? ` ${r.decision_note}` : ''}
              </p>
            )}
            {canDecide(r, me?.id, can, me?.is_superadmin === true) && (
              <div className="flex flex-wrap items-start gap-2">
                <IconButton showText type="button" variant="primary" icon="check" label="Approve" disabled={decide.isPending} onClick={() => decide.mutate({ id: r.id, outcome: 'approved' })} />
                {rejecting === r.id ? (
                  <>
                    <label className="space-y-1 text-sm text-ink-muted">
                      Reason for rejecting
                      <textarea className="field" rows={2} value={note} onChange={(e) => setNote(e.target.value)} />
                    </label>
                    <IconButton showText type="button" variant="secondary" icon="x" label="Confirm reject" disabled={decide.isPending || note.trim() === ''} onClick={() => decide.mutate({ id: r.id, outcome: 'rejected', text: note })} />
                  </>
                ) : (
                  <IconButton showText type="button" variant="secondary" icon="x" label="Reject" onClick={() => setRejecting(r.id)} />
                )}
              </div>
            )}
            {r.status === 'pending' && r.requested_by === me?.id && can('approvals.request') && (
              <IconButton showText type="button" variant="secondary" icon="x" label="Withdraw request" disabled={withdraw.isPending} onClick={() => withdraw.mutate(r.id)} />
            )}
          </li>
        ))}
      </ul>
    </section>
  )
}
