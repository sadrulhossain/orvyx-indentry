import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../api'
import { Link, useNavigate } from 'react-router'
import { fieldErrors } from '../lib/crud'
import type { Row } from './CrudPage'
import type { FieldOption } from './FormField'
import { IconButton } from './IconButton'
import { FormField, message } from './PartyPanels'
import { toast } from './Toast'

/** Sub-lists inside the lead and buyer forms. Each saves at once; the permission checks live in the API. */

export const stages = [
  { value: 'new', label: 'New' },
  { value: 'contacted', label: 'Contacted' },
  { value: 'qualified', label: 'Qualified' },
  { value: 'quoted', label: 'Quoted' },
  { value: 'won', label: 'Won' },
  { value: 'lost', label: 'Lost' },
]

export const activityTypes = [
  { value: 'call', label: 'Call' },
  { value: 'visit', label: 'Visit' },
  { value: 'email', label: 'Email' },
  { value: 'meeting', label: 'Meeting' },
  { value: 'task', label: 'Task' },
]

/** Moves a lead to another stage; losing it asks for a reason. */
export async function changeStage(leadId: number, stage: string, lostReason?: string) {
  return api.request('POST', `/v1/leads/${leadId}/stage`, { body: { stage, lost_reason: lostReason } })
}

/** The stage of a lead, and "Convert to buyer" while it has none. */
export function LeadStagePanel({ row, can }: { row: Row; can: (permission: string) => boolean }) {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [stage, setStage] = useState(String(row.stage))
  const [reason, setReason] = useState(String(row.lost_reason ?? ''))
  const [buyer, setBuyer] = useState(row.buyer as { code: string; name: string } | null)
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/leads'] })

  const save = useMutation({
    mutationFn: () => changeStage(row.id, stage, reason),
    onSuccess: () => {
      toast.success('Stage saved')
      refresh()
    },
    onError: (e) => toast.error(message(e, 'Could not change the stage')),
  })
  const quote = useMutation({
    mutationFn: () => api.request('POST', `/v1/leads/${row.id}/quotation`) as Promise<{ data: { id: number } }>,
    onSuccess: (r) => navigate(`/quotations/${r.data.id}`),
    onError: (e) => toast.error(message(e, 'Could not start a quotation')),
  })
  const convert = useMutation({
    mutationFn: () => api.request('POST', `/v1/leads/${row.id}/convert`) as Promise<{ data: { buyer: { code: string; name: string } } }>,
    onSuccess: (r) => {
      setBuyer(r.data.buyer)
      toast.success('Buyer created')
      void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/buyers'] })
      refresh()
    },
    onError: (e) => toast.error(message(e, 'Could not convert the lead')),
  })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Stage</legend>
      {can('leads.update') && (
        <div className="grid gap-2 sm:grid-cols-2">
          <FormField label="Stage" name="stage" type="select" options={stages} values={{ stage }} errors={{}} onChange={(_, v) => setStage(String(v))} />
          {stage === 'lost' && <FormField label="Reason it was lost" name="reason" values={{ reason }} errors={{}} onChange={(_, v) => setReason(String(v))} />}
          <div className="sm:col-span-2">
            <IconButton showText type="button" variant="secondary" icon="check" label="Save stage" disabled={save.isPending} onClick={() => save.mutate()} />
          </div>
        </div>
      )}
      {buyer ? (
        <p className="text-sm text-ink-muted">
          Buyer: {buyer.code} {buyer.name}
        </p>
      ) : (
        can('leads.convert') &&
        can('buyers.create') && (
          <IconButton
            showText
            type="button"
            variant="secondary"
            icon="plus"
            label="Convert to buyer"
            disabled={convert.isPending}
            onClick={() => window.confirm('Create a buyer from this lead\'s company and contact?') && convert.mutate()}
          />
        )
      )}
      {can('quotations.create') && !!buyer && (
        <IconButton showText type="button" variant="secondary" icon="file-text" label="Create quotation" disabled={quote.isPending} onClick={() => quote.mutate()} />
      )}
    </fieldset>
  )
}

interface LeadItem {
  id: number
  item: { code: string; name: string }
  unit: { code: string } | null
  qty: string | null
  note: string | null
}

/** The items a lead asks for. */
export function LeadItemsPanel({ id, canEdit }: { id: number; canEdit: boolean }) {
  const queryClient = useQueryClient()
  const key = ['lead-items', id]
  const blank = { item_id: '', qty: '', note: '' }
  const [draft, setDraft] = useState<Record<string, unknown>>(blank)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const list = useQuery({ queryKey: key, queryFn: async () => ((await api.request('GET', `/v1/leads/${id}/items`)) as { data: LeadItem[] }).data })
  const items = useQuery({
    queryKey: ['item-options'],
    enabled: canEdit,
    queryFn: async () => ((await api.request('GET', '/v1/items?per_page=100&sort=code')) as { data: { id: number; code: string; name: string }[] }).data,
  })
  const refresh = () => queryClient.invalidateQueries({ queryKey: key })

  const add = useMutation({
    mutationFn: () => api.request('POST', `/v1/leads/${id}/items`, { body: { item_id: draft.item_id || null, qty: draft.qty || null, note: draft.note || null } }),
    onSuccess: () => {
      setDraft(blank)
      setErrors({})
      void refresh()
    },
    onError: (e) => {
      setErrors(fieldErrors(e))
      toast.error(message(e, 'Could not add the item'))
    },
  })
  const remove = useMutation({ mutationFn: (i: LeadItem) => api.request('DELETE', `/v1/lead-items/${i.id}`), onSuccess: refresh, onError: () => toast.error('Could not remove the item') })
  const options: FieldOption[] = (items.data ?? []).map((i) => ({ value: i.id, label: `${i.code} ${i.name}` }))
  const set = (n: string, v: unknown) => setDraft((d) => ({ ...d, [n]: v }))

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Items asked for</legend>
      {list.data?.length === 0 && <p className="text-sm text-ink-muted">No items yet.</p>}
      <ul>
        {list.data?.map((i) => (
          <li key={i.id} className="flex items-center gap-2">
            <span className="min-w-0 flex-1 truncate">
              {i.item.code} {i.item.name}{' '}
              <span className="text-sm text-ink-muted">{[i.qty ? `${Number(i.qty)} ${i.unit?.code ?? ''}`.trim() : null, i.note].filter(Boolean).join(' · ')}</span>
            </span>
            {canEdit && <IconButton type="button" variant="row-danger" icon="trash" label={`Remove ${i.item.code}`} onClick={() => window.confirm(`Remove ${i.item.code}?`) && remove.mutate(i)} />}
          </li>
        ))}
      </ul>
      {canEdit && (
        <div className="grid gap-2 sm:grid-cols-2">
          <FormField label="Item" name="item_id" type="select" options={options} values={draft} errors={errors} onChange={set} />
          <FormField label="Quantity" name="qty" type="number" values={draft} errors={errors} onChange={set} />
          <FormField label="Note" name="note" values={draft} errors={errors} onChange={set} />
          <div className="flex items-end">
            <IconButton showText type="button" variant="secondary" icon="plus" label="Add item" disabled={add.isPending} onClick={() => add.mutate()} />
          </div>
        </div>
      )}
    </fieldset>
  )
}

interface ActivityRow {
  id: number
  type: string
  subject: string
  due_at: string
  state: 'open' | 'overdue' | 'done'
  outcome: string | null
  sales_person: { name: string } | null
}

/** Activities on a lead or a buyer: open ones first, mark done, add a new one. */
export function ActivitiesPanel({ owner, id, can }: { owner: 'lead' | 'buyer'; id: number; can: (permission: string) => boolean }) {
  const queryClient = useQueryClient()
  const key = ['activities', owner, id]
  const blank = { type: 'call', subject: '', due_at: '', sales_person_id: '' }
  const [draft, setDraft] = useState<Record<string, unknown>>(blank)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const list = useQuery({
    queryKey: key,
    queryFn: async () => ((await api.request('GET', `/v1/activities?${owner}_id=${id}&per_page=50&sort=-due_at`)) as { data: ActivityRow[] }).data,
  })
  const people = useQuery({
    queryKey: ['sales-person-options'],
    enabled: can('activities.create'),
    queryFn: async () => ((await api.request('GET', '/v1/sales-persons?per_page=100')) as { data: { id: number; name: string }[] }).data,
  })
  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: key })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/activities'] })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/leads'] })
  }

  const add = useMutation({
    mutationFn: () => api.request('POST', '/v1/activities', { body: { ...draft, sales_person_id: draft.sales_person_id || null, due_at: draft.due_at || null, [`${owner}_id`]: id } }),
    onSuccess: () => {
      setDraft(blank)
      setErrors({})
      refresh()
    },
    onError: (e) => {
      setErrors(fieldErrors(e))
      toast.error(message(e, 'Could not add the activity'))
    },
  })
  const done = useMutation({ mutationFn: (a: ActivityRow) => api.request('POST', `/v1/activities/${a.id}/done`), onSuccess: refresh, onError: () => toast.error('Could not mark it done') })
  const set = (n: string, v: unknown) => setDraft((d) => ({ ...d, [n]: v }))
  const rows = [...(list.data ?? [])].sort((a, b) => Number(a.state === 'done') - Number(b.state === 'done') || a.due_at.localeCompare(b.due_at))

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Activities</legend>
      {rows.length === 0 && <p className="text-sm text-ink-muted">No activities yet.</p>}
      <ul>
        {rows.map((a) => (
          <li key={a.id} className="flex items-center gap-2">
            <span className="min-w-0 flex-1 truncate">
              <span className={a.state === 'overdue' ? 'font-semibold text-danger' : a.state === 'done' ? 'text-ink-muted line-through' : ''}>{a.subject}</span>{' '}
              <span className="text-sm text-ink-muted">
                {[a.type, new Date(a.due_at).toLocaleString(), a.sales_person?.name, a.state === 'overdue' ? 'overdue' : null, a.outcome].filter(Boolean).join(' · ')}
              </span>
            </span>
            {a.state !== 'done' && can('activities.update') && <IconButton type="button" variant="row" icon="check" label={`Mark ${a.subject} done`} onClick={() => done.mutate(a)} />}
          </li>
        ))}
      </ul>
      {can('activities.create') && (
        <div className="grid gap-2 sm:grid-cols-2">
          <FormField label="Type" name="type" type="select" options={activityTypes} values={draft} errors={errors} onChange={set} />
          <FormField label="Subject" name="subject" values={draft} errors={errors} onChange={set} />
          <FormField label="Due" name="due_at" type="datetime" values={draft} errors={errors} onChange={set} />
          <FormField label="Assigned to" name="sales_person_id" type="select" options={(people.data ?? []).map((p) => ({ value: p.id, label: p.name }))} values={draft} errors={errors} onChange={set} />
          <div className="sm:col-span-2">
            <IconButton showText type="button" variant="secondary" icon="plus" label="Add activity" disabled={add.isPending} onClick={() => add.mutate()} />
          </div>
        </div>
      )}
    </fieldset>
  )
}

interface QuoteRow {
  id: number
  label: string
  status: string
  valid_until: string
  total: string
  currency: { code: string } | null
}

/** The quotations of a buyer, newest first; each opens the editor. */
export function BuyerQuotationsPanel({ id }: { id: number }) {
  const list = useQuery({ queryKey: ['buyer-quotations', id], queryFn: async () => ((await api.request('GET', `/v1/quotations?buyer_id=${id}&per_page=20&sort=-created_at`)) as { data: QuoteRow[] }).data })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Quotations</legend>
      {list.data?.length === 0 && <p className="text-sm text-ink-muted">No quotations yet.</p>}
      <ul>
        {list.data?.map((q) => (
          <li key={q.id}>
            <Link to={`/quotations/${q.id}`} className="underline">
              {q.label}
            </Link>{' '}
            <span className="text-sm text-ink-muted">
              {q.status} · {q.currency?.code} {Number(q.total).toLocaleString(undefined, { minimumFractionDigits: 2 })} · valid until {q.valid_until}
            </span>
          </li>
        ))}
      </ul>
    </fieldset>
  )
}
