import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../api'
import { fieldErrors } from '../lib/crud'
import { downloadFile } from '../lib/download'
import type { Row } from './CrudPage'
import { CsvImport } from './CsvImport'
import { FormField as BaseField, type FieldOption } from './FormField'
import { IconButton } from './IconButton'
import { FormField, message } from './PartyPanels'
import { toast } from './Toast'

/** Sub-lists inside the item template, item and price list forms. Each saves at once; the permission checks live in the API. */

const typeOptions: FieldOption[] = [
  { value: 'text', label: 'Text' },
  { value: 'number', label: 'Number' },
  { value: 'select', label: 'One of a list' },
  { value: 'bool', label: 'Yes or no' },
]

interface SpecField {
  id: number
  key: string
  label: string
  type: 'text' | 'number' | 'select' | 'bool'
  options: string[] | null
  required: boolean
}

/** The spec fields of an item template. */
export function TemplateFieldsPanel({ id, canEdit }: { id: number; canEdit: boolean }) {
  const queryClient = useQueryClient()
  const key = ['template-fields', id]
  const blank = { key: '', label: '', type: 'text', options: '', required: false }
  const [draft, setDraft] = useState<Record<string, unknown>>(blank)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const list = useQuery({ queryKey: key, queryFn: async () => ((await api.request('GET', `/v1/item-templates/${id}/attributes`)) as { data: SpecField[] }).data })
  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: key })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/item-templates'] })
  }

  const add = useMutation({
    mutationFn: () => {
      const options = draft.type === 'select' ? String(draft.options).split(',').map((o) => o.trim()).filter(Boolean) : null

      return api.request('POST', `/v1/item-templates/${id}/attributes`, { body: { key: draft.key, label: draft.label, type: draft.type, options, required: draft.required } })
    },
    onSuccess: () => {
      setDraft(blank)
      setErrors({})
      refresh()
    },
    onError: (e) => {
      setErrors(fieldErrors(e))
      toast.error(message(e, 'Could not add the field'))
    },
  })
  const remove = useMutation({ mutationFn: (f: SpecField) => api.request('DELETE', `/v1/template-attributes/${f.id}`), onSuccess: refresh, onError: () => toast.error('Could not remove the field') })
  const set = (n: string, v: unknown) => setDraft((d) => ({ ...d, [n]: v }))

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Spec fields</legend>
      {list.data?.length === 0 && <p className="text-sm text-ink-muted">No spec fields yet. Items of this template have nothing to fill in.</p>}
      <ul>
        {list.data?.map((f) => (
          <li key={f.id} className="flex items-center gap-2">
            <span className="min-w-0 flex-1 truncate">
              {f.label}
              {f.required ? ' *' : ''} <span className="text-sm text-ink-muted">{[f.key, f.type, f.options?.join(' / ')].filter(Boolean).join(' · ')}</span>
            </span>
            {canEdit && <IconButton type="button" variant="row-danger" icon="trash" label={`Remove ${f.label}`} onClick={() => window.confirm(`Remove ${f.label}?`) && remove.mutate(f)} />}
          </li>
        ))}
      </ul>
      {canEdit && (
        <div className="grid gap-2 sm:grid-cols-2">
          <FormField label="Key" name="key" values={draft} errors={errors} onChange={set} />
          <FormField label="Label" name="label" values={draft} errors={errors} onChange={set} />
          <FormField label="Type" name="type" type="select" options={typeOptions} values={draft} errors={errors} onChange={set} />
          {draft.type === 'select' && <FormField label="Options (comma separated)" name="options" values={draft} errors={errors} onChange={set} />}
          <FormField label="Required" name="required" type="checkbox" values={draft} errors={errors} onChange={set} />
          <div className="sm:col-span-2">
            <IconButton showText type="button" variant="secondary" icon="plus" label="Add field" disabled={add.isPending} onClick={() => add.mutate()} />
          </div>
        </div>
      )}
    </fieldset>
  )
}

/** The values of an item's template fields. */
export function ItemSpecsPanel({ row, canEdit }: { row: Row; canEdit: boolean }) {
  const queryClient = useQueryClient()
  const templateId = row.item_template_id as number | null
  const [values, setValues] = useState<Record<string, unknown>>(() => ({ ...((row.specs as Record<string, unknown> | undefined) ?? {}) }))
  const [errors, setErrors] = useState<Record<string, string>>({})
  const fields = useQuery({
    queryKey: ['template-fields', templateId],
    enabled: templateId !== null,
    queryFn: async () => ((await api.request('GET', `/v1/item-templates/${templateId}/attributes`)) as { data: SpecField[] }).data,
  })

  const save = useMutation({
    mutationFn: () => api.request('PUT', `/v1/items/${row.id}/specs`, { body: { specs: values } }),
    onSuccess: () => {
      setErrors({})
      toast.success('Specs saved')
      void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/items'] })
    },
    onError: (e) => {
      setErrors(Object.fromEntries(Object.entries(fieldErrors(e)).map(([k, v]) => [k.replace(/^specs\./, ''), v])))
      toast.error(message(e, 'Could not save the specs'))
    },
  })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Specifications</legend>
      {templateId === null && <p className="text-sm text-ink-muted">Pick an item template and save to fill in its spec fields.</p>}
      {templateId !== null && fields.data?.length === 0 && <p className="text-sm text-ink-muted">This template has no spec fields.</p>}
      <div className="grid gap-2 sm:grid-cols-2">
        {fields.data?.map((f) => (
          <BaseField
            key={f.key}
            label={f.label}
            name={`spec_${f.key}`}
            type={f.type === 'bool' ? 'checkbox' : f.type === 'select' ? 'select' : f.type === 'number' ? 'number' : 'text'}
            options={f.options?.map((o) => ({ value: o, label: o }))}
            required={f.required}
            value={values[f.key] ?? (f.type === 'bool' ? false : '')}
            error={errors[f.key]}
            onChange={(v) => canEdit && setValues((s) => ({ ...s, [f.key]: v }))}
          />
        ))}
      </div>
      {canEdit && !!fields.data?.length && <IconButton showText type="button" variant="secondary" icon="check" label="Save specs" disabled={save.isPending} onClick={() => save.mutate()} />}
    </fieldset>
  )
}

interface PriceLine {
  id: number
  item?: { id: number; code: string; name: string }
  unit: { code: string } | null
  min_qty: string
  unit_price: string
  lead_time_days: number | null
  price_list?: { code: string; name: string; type: string; currency: string | null; principal: string | null; valid_to: string | null }
}

const trim = (n: string) => n.replace(/\.?0+$/, '')

/** Where an item can be bought or sold today: its lines in active price lists. */
export function ItemPricesPanel({ id }: { id: number }) {
  const prices = useQuery({ queryKey: ['item-prices', id], queryFn: async () => ((await api.request('GET', `/v1/items/${id}/prices`)) as { data: PriceLine[] }).data })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Current prices</legend>
      {prices.data?.length === 0 && <p className="text-sm text-ink-muted">No active price list has a price for this item today.</p>}
      <ul>
        {prices.data?.map((p) => (
          <li key={p.id} className="flex flex-wrap items-center gap-x-3">
            <span className="font-semibold">
              {p.price_list?.currency} {trim(p.unit_price)}
            </span>
            <span className="text-sm text-ink-muted">
              from {trim(p.min_qty)} {p.unit?.code ?? ''} · {p.price_list?.code}
              {p.price_list?.principal ? ` · ${p.price_list.principal}` : ''}
              {p.lead_time_days !== null ? ` · ${p.lead_time_days} days` : ''}
              {p.price_list?.valid_to ? ` · until ${p.price_list.valid_to}` : ''}
            </span>
          </li>
        ))}
      </ul>
    </fieldset>
  )
}

/** The price lines of a price list. Only a draft list can change; CSV import and export are here. */
export function PriceLinesPanel({ row, canEdit }: { row: Row; canEdit: boolean }) {
  const queryClient = useQueryClient()
  const id = row.id
  const draftList = row.status === 'draft' && canEdit
  const key = ['price-lines', id]
  const blank = { item_id: '', min_qty: '1', unit_price: '', lead_time_days: '' }
  const [draft, setDraft] = useState<Record<string, unknown>>(blank)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [importing, setImporting] = useState(false)
  const lines = useQuery({ queryKey: key, queryFn: async () => ((await api.request('GET', `/v1/price-lists/${id}/lines`)) as { data: PriceLine[] }).data })
  const items = useQuery({
    queryKey: ['item-options'],
    enabled: draftList,
    queryFn: async () => ((await api.request('GET', '/v1/items?per_page=100&sort=code')) as { data: { id: number; code: string; name: string }[] }).data,
  })
  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: key })
    void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/price-lists'] })
  }

  const add = useMutation({
    mutationFn: () =>
      api.request('POST', `/v1/price-lists/${id}/lines`, {
        body: { item_id: draft.item_id || null, min_qty: draft.min_qty || undefined, unit_price: draft.unit_price, lead_time_days: draft.lead_time_days === '' ? null : draft.lead_time_days },
      }),
    onSuccess: () => {
      setDraft(blank)
      setErrors({})
      refresh()
    },
    onError: (e) => {
      setErrors(fieldErrors(e))
      toast.error(message(e, 'Could not add the price'))
    },
  })
  const remove = useMutation({ mutationFn: (l: PriceLine) => api.request('DELETE', `/v1/price-list-lines/${l.id}`), onSuccess: refresh, onError: (e) => toast.error(message(e, 'Could not remove the price')) })
  const set = (n: string, v: unknown) => setDraft((d) => ({ ...d, [n]: v }))
  const itemOptions: FieldOption[] = (items.data ?? []).map((i) => ({ value: i.id, label: `${i.code} ${i.name}` }))

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Prices</legend>
      {row.status !== 'draft' && <p className="text-sm text-ink-muted">Only a draft list can be edited. Duplicate it to make a new version.</p>}
      {lines.data?.length === 0 && <p className="text-sm text-ink-muted">No prices yet.</p>}
      <ul>
        {lines.data?.map((l) => (
          <li key={l.id} className="flex items-center gap-2">
            <span className="min-w-0 flex-1 truncate">
              {l.item?.code} {l.item?.name} <span className="text-sm text-ink-muted">from {trim(l.min_qty)} {l.unit?.code ?? ''}{l.lead_time_days !== null ? ` · ${l.lead_time_days} days` : ''}</span>
            </span>
            <span className="font-semibold">{trim(l.unit_price)}</span>
            {draftList && <IconButton type="button" variant="row-danger" icon="trash" label={`Remove price of ${l.item?.code}`} onClick={() => window.confirm(`Remove this price of ${l.item?.code}?`) && remove.mutate(l)} />}
          </li>
        ))}
      </ul>
      {draftList && (
        <div className="grid gap-2 sm:grid-cols-2">
          <FormField label="Item" name="item_id" type="select" options={itemOptions} values={draft} errors={errors} onChange={set} />
          <FormField label="From quantity" name="min_qty" type="number" values={draft} errors={errors} onChange={set} />
          <FormField label="Unit price" name="unit_price" type="number" values={draft} errors={errors} onChange={set} />
          <FormField label="Lead time (days)" name="lead_time_days" type="number" values={draft} errors={errors} onChange={set} />
          <div className="flex gap-2 sm:col-span-2">
            <IconButton showText type="button" variant="secondary" icon="plus" label="Add price" disabled={add.isPending} onClick={() => add.mutate()} />
            <IconButton showText type="button" variant="secondary" icon="upload" label="Import CSV" onClick={() => setImporting((v) => !v)} />
          </div>
        </div>
      )}
      {draftList && importing && (
        <CsvImport
          endpoint={`/v1/price-lists/${id}/lines/import`}
          columns={['item_code', 'min_qty', 'unit_price', 'lead_time_days', 'notes']}
          onDone={() => {
            setImporting(false)
            refresh()
          }}
        />
      )}
      <IconButton showText type="button" variant="secondary" icon="download" label="Export CSV" onClick={() => void downloadFile(`/v1/price-lists/${id}/lines/export`, `${String(row.code)}-lines.csv`).catch(() => toast.error('Could not export'))} />
    </fieldset>
  )
}
