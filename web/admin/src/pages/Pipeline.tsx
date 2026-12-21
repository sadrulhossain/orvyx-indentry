import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../api'
import { changeStage, stages } from '../components/CrmPanels'
import { toast } from '../components/Toast'
import { message } from '../components/PartyPanels'

interface PipelineLead {
  id: number
  code: string
  title: string
  stage: string
  company_name: string | null
  buyer: { name: string } | null
  sales_person: { id: number; name: string } | null
  expected_value: string | null
  currency: { code: string } | null
  expected_close_on: string | null
  overdue_follow_up?: boolean
}

/** Leads grouped by stage; the select on a card moves it (a lost lead asks for a reason). */
export function PipelinePage() {
  const queryClient = useQueryClient()
  const [person, setPerson] = useState('')
  const leads = useQuery({
    queryKey: ['pipeline', person],
    queryFn: async () => ((await api.request('GET', `/v1/leads?per_page=100&sort=-created_at${person ? `&sales_person_id=${person}` : ''}`)) as { data: PipelineLead[] }).data,
  })
  const people = useQuery({
    queryKey: ['sales-person-options'],
    queryFn: async () => ((await api.request('GET', '/v1/sales-persons?per_page=100')) as { data: { id: number; name: string }[] }).data,
  })
  const move = useMutation({
    mutationFn: ({ lead, stage }: { lead: PipelineLead; stage: string }) => {
      const reason = stage === 'lost' ? window.prompt('Why was this lead lost?') : undefined

      if (stage === 'lost' && !reason) return Promise.reject(new Error('cancelled'))

      return changeStage(lead.id, stage, reason ?? undefined)
    },
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['pipeline'] }),
    onError: (e) => e instanceof Error && e.message === 'cancelled' ? undefined : toast.error(message(e, 'Could not move the lead')),
  })

  return (
    <section className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-semibold">Pipeline</h1>
        <label className="flex items-center gap-2 text-sm text-ink-muted">
          Sales person
          <select className="field" value={person} onChange={(e) => setPerson(e.target.value)}>
            <option value="">Everyone</option>
            {people.data?.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </label>
      </div>
      <div className="grid gap-3 md:grid-cols-3 xl:grid-cols-6">
        {stages.map((s) => {
          const column = (leads.data ?? []).filter((l) => l.stage === s.value)

          return (
            <div key={s.value} className="card space-y-2 p-3" aria-label={`${s.label} leads`}>
              <h2 className="font-semibold">
                {s.label} <span className="text-sm text-ink-muted">({column.length})</span>
              </h2>
              {column.length === 0 && <p className="text-sm text-ink-muted">None</p>}
              {column.map((l) => (
                <article key={l.id} className="space-y-1 rounded border border-line p-2 text-sm">
                  <p className="font-semibold">
                    {l.code} {l.title}
                  </p>
                  <p className="text-ink-muted">{[l.buyer?.name ?? l.company_name, l.sales_person?.name].filter(Boolean).join(' · ')}</p>
                  {l.expected_value && (
                    <p>
                      {l.currency?.code} {Number(l.expected_value).toLocaleString()}
                      {l.expected_close_on ? ` by ${l.expected_close_on}` : ''}
                    </p>
                  )}
                  {l.overdue_follow_up && <p className="font-semibold text-danger">Follow-up overdue</p>}
                  <select className="field" aria-label={`Stage of ${l.code}`} value={l.stage} onChange={(e) => move.mutate({ lead: l, stage: e.target.value })}>
                    {stages.map((o) => (
                      <option key={o.value} value={o.value}>
                        {o.label}
                      </option>
                    ))}
                  </select>
                </article>
              ))}
            </div>
          )
        })}
      </div>
    </section>
  )
}
