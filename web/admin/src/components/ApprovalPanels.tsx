import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api'
import { fieldErrors } from '../lib/crud'
import { IconButton } from './IconButton'
import { FormField, message } from './PartyPanels'
import { toast } from './Toast'

export const inspectionTypes = [
  { value: 'pre_shipment', label: 'Pre-shipment' },
  { value: 'factory_acceptance', label: 'Factory acceptance' },
  { value: 'incoming', label: 'Incoming goods' },
  { value: 'site', label: 'Site' },
]

export const inspectionResults = [
  { value: 'passed', label: 'Passed' },
  { value: 'failed', label: 'Failed' },
  { value: 'conditional', label: 'Passed with conditions' },
]

interface CheckLine {
  description: string
  qty_inspected: string
  qty_accepted: string
  qty_rejected: string
  remark: string
}

interface InspectionDetail {
  id: number
  status: string
  result: string | null
  editable: boolean
  findings: string | null
  completed_on: string | null
  lines: { description: string; qty_inspected: string | null; qty_accepted: string | null; qty_rejected: string | null; remark: string | null }[]
}

const blank = (): CheckLine => ({ description: '', qty_inspected: '', qty_accepted: '', qty_rejected: '', remark: '' })
const text = (v: string | null) => (v === null ? '' : String(Number(v)))

/** Turns the typed checklist into the request's `lines`; empty quantities are sent as null. */
export function checklistBody(lines: CheckLine[]) {
  const n = (v: string) => (v.trim() === '' ? null : v)

  return lines.filter((l) => l.description.trim() !== '').map((l) => ({ description: l.description, qty_inspected: n(l.qty_inspected), qty_accepted: n(l.qty_accepted), qty_rejected: n(l.qty_rejected), remark: n(l.remark) }))
}

/** The checklist of an inspection (what was looked at, and how much was accepted or rejected) and, once it is planned, its result. */
export function InspectionPanel({ id, can }: { id: number; can: (permission: string) => boolean }) {
  const queryClient = useQueryClient()
  const detail = useQuery({ queryKey: ['inspection', id], queryFn: async () => ((await api.request('GET', `/v1/inspections/${id}`)) as { data: InspectionDetail }).data })
  const [lines, setLines] = useState<CheckLine[]>([])
  const [result, setResult] = useState('passed')
  const [findings, setFindings] = useState('')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const d = detail.data
  const canEdit = can('inspections.update') && d?.editable === true

  useEffect(() => {
    if (!d) return
    setLines(d.lines.map((l) => ({ description: l.description, qty_inspected: text(l.qty_inspected), qty_accepted: text(l.qty_accepted), qty_rejected: text(l.qty_rejected), remark: l.remark ?? '' })))
    setFindings(d.findings ?? '')
  }, [d])

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['inspection', id] })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/inspections'] })
  }
  const fail = (e: unknown, fallback: string) => {
    setErrors(fieldErrors(e))
    toast.error(message(e, fallback))
  }
  const save = useMutation({
    mutationFn: () => api.request('PATCH', `/v1/inspections/${id}`, { body: { lines: checklistBody(lines) } }),
    onSuccess: () => {
      setErrors({})
      toast.success('Checklist saved')
      refresh()
    },
    onError: (e) => fail(e, 'Could not save the checklist'),
  })
  const complete = useMutation({
    mutationFn: () => api.request('POST', `/v1/inspections/${id}/complete`, { body: { result, findings: findings || null } }),
    onSuccess: () => {
      setErrors({})
      toast.success(result === 'failed' ? 'Recorded. A follow-up task was created.' : 'Inspection recorded')
      refresh()
    },
    onError: (e) => fail(e, 'Could not record the result'),
  })
  const cancel = useMutation({
    mutationFn: () => api.request('POST', `/v1/inspections/${id}/cancel`),
    onSuccess: () => {
      toast.success('Inspection cancelled')
      refresh()
    },
    onError: (e) => fail(e, 'Could not cancel the inspection'),
  })
  const set = (i: number, patch: Partial<CheckLine>) => setLines((ls) => ls.map((l, x) => (x === i ? { ...l, ...patch } : l)))

  if (!d) return null

  return (
    <fieldset className="space-y-3">
      <legend className="font-semibold">Checklist and result</legend>
      {d.status !== 'planned' && (
        <p>
          {d.status === 'cancelled' ? 'Cancelled.' : `Result: ${inspectionResults.find((r) => r.value === d.result)?.label ?? d.result}, on ${d.completed_on ?? ''}.`}
          {d.findings ? ` Findings: ${d.findings}` : ''}
        </p>
      )}
      <table className="w-full text-left text-sm">
        <thead className="text-ink-muted">
          <tr>
            <th className="pr-2">Checked</th>
            <th className="pr-2">Inspected</th>
            <th className="pr-2">Accepted</th>
            <th className="pr-2">Rejected</th>
            <th className="pr-2">Remark</th>
            <th />
          </tr>
        </thead>
        <tbody>
          {lines.map((l, i) => (
            <tr key={i} className="align-top">
              <td className="pr-2 pb-1">
                <input className="field" aria-label={`What was checked, row ${i + 1}`} value={l.description} disabled={!canEdit} onChange={(e) => set(i, { description: e.target.value })} />
              </td>
              {(['qty_inspected', 'qty_accepted', 'qty_rejected'] as const).map((k) => (
                <td key={k} className="pr-2 pb-1">
                  <input className="field w-24" type="number" aria-label={`${k.replace('qty_', '')} quantity, row ${i + 1}`} value={l[k]} disabled={!canEdit} onChange={(e) => set(i, { [k]: e.target.value })} />
                  {errors[`lines.${i}.${k}`] && <p className="text-xs text-danger">{errors[`lines.${i}.${k}`]}</p>}
                </td>
              ))}
              <td className="pr-2 pb-1">
                <input className="field" aria-label={`Remark, row ${i + 1}`} value={l.remark} disabled={!canEdit} onChange={(e) => set(i, { remark: e.target.value })} />
              </td>
              <td>{canEdit && <IconButton type="button" variant="row-danger" icon="trash" label={`Remove row ${i + 1}`} onClick={() => setLines((ls) => ls.filter((_, x) => x !== i))} />}</td>
            </tr>
          ))}
          {lines.length === 0 && (
            <tr>
              <td colSpan={6} className="text-ink-muted">
                No checklist rows.
              </td>
            </tr>
          )}
        </tbody>
      </table>
      {canEdit && (
        <div className="flex flex-wrap gap-2">
          <IconButton showText type="button" variant="secondary" icon="plus" label="Add row" onClick={() => setLines((ls) => [...ls, blank()])} />
          <IconButton showText type="button" variant="secondary" icon="save" label="Save checklist" disabled={save.isPending} onClick={() => save.mutate()} />
        </div>
      )}
      {canEdit && (
        <div className="grid gap-2 border-t border-line pt-3 sm:grid-cols-2">
          <FormField label="Result" name="result" type="select" options={inspectionResults} values={{ result }} errors={errors} onChange={(_, v) => setResult(String(v))} />
          <FormField label={result === 'passed' ? 'Findings (optional)' : 'Findings (required)'} name="findings" type="textarea" values={{ findings }} errors={errors} onChange={(_, v) => setFindings(String(v))} />
          <div className="flex flex-wrap gap-2 sm:col-span-2">
            <IconButton showText type="button" variant="primary" icon="check" label="Mark done" disabled={complete.isPending} onClick={() => complete.mutate()} />
            <IconButton showText type="button" variant="secondary" icon="x" label="Cancel inspection" disabled={cancel.isPending} onClick={() => window.confirm('Cancel this inspection?') && cancel.mutate()} />
          </div>
        </div>
      )}
    </fieldset>
  )
}

interface InspectionRow {
  id: number
  code: string
  type: string
  status: string
  result: string | null
  scheduled_on: string
}

/** The inspections of a buyer, newest first. */
export function BuyerInspectionsPanel({ id }: { id: number }) {
  const list = useQuery({ queryKey: ['buyer-inspections', id], queryFn: async () => ((await api.request('GET', `/v1/inspections?buyer_id=${id}&per_page=20`)) as { data: InspectionRow[] }).data })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Inspections</legend>
      {list.data?.length === 0 && <p className="text-sm text-ink-muted">No inspections yet.</p>}
      <ul>
        {list.data?.map((i) => (
          <li key={i.id}>
            <Link to="/inspections" className="underline">
              {i.code}
            </Link>{' '}
            <span className="text-sm text-ink-muted">
              {inspectionTypes.find((t) => t.value === i.type)?.label ?? i.type} · {i.scheduled_on} · {i.status}
              {i.result ? ` (${i.result})` : ''}
            </span>
          </li>
        ))}
      </ul>
    </fieldset>
  )
}

