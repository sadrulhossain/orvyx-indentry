import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { ApiError } from '@indentry/api-client'
import { api } from '../api'
import { downloadFile } from '../lib/download'
import { checkImage, uploadFile } from '../lib/upload'
import { fieldErrors } from '../lib/crud'
import { FormField as BaseField, type FieldOption, type FieldType } from './FormField'
import { IconButton } from './IconButton'
import { toast } from './Toast'

/** Small sub-lists shown inside the buyer and principal forms. Each saves at once; the permission checks live in the API. */

interface Contact {
  id: number
  name: string
  designation: string | null
  phone: string | null
  email: string | null
  is_primary: boolean
}

/** A field bound to a draft object. */
export function FormField({ label, name, type, values, errors, options, onChange }: { label: string; name: string; type?: FieldType; values: Record<string, unknown>; errors: Record<string, string>; options?: FieldOption[]; onChange: (name: string, value: unknown) => void }) {
  return <BaseField label={label} name={name} type={type} value={values[name]} error={errors[name]} options={options} onChange={(v) => onChange(name, v)} />
}

export const message = (error: unknown, fallback: string) => (error instanceof ApiError && error.status === 422 ? (Object.values(error.details ?? {})[0]?.[0] ?? error.message) : fallback)

/** Contact persons of a buyer or principal (`party` is `buyers` or `principals`); one is the primary. */
export function ContactsPanel({ party, id, canEdit }: { party: 'buyers' | 'principals'; id: number; canEdit: boolean }) {
  const queryClient = useQueryClient()
  const key = ['contacts', party, id]
  const [draft, setDraft] = useState<Record<string, unknown>>({ name: '', designation: '', phone: '', email: '' })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const list = useQuery({ queryKey: key, queryFn: async () => ((await api.request('GET', `/v1/${party}/${id}/contacts`)) as { data: Contact[] }).data })
  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: key })
    void queryClient.invalidateQueries({ queryKey: ['crud', `/v1/${party}`] })
  }

  const add = useMutation({
    mutationFn: () => api.request('POST', `/v1/${party}/${id}/contacts`, { body: draft }),
    onSuccess: () => {
      setDraft({ name: '', designation: '', phone: '', email: '' })
      setErrors({})
      refresh()
    },
    onError: (e) => {
      setErrors(fieldErrors(e))
      toast.error(message(e, 'Could not add the contact'))
    },
  })
  const makePrimary = useMutation({ mutationFn: (c: Contact) => api.request('PATCH', `/v1/contacts/${c.id}`, { body: { is_primary: true } }), onSuccess: refresh, onError: () => toast.error('Could not change the primary contact') })
  const remove = useMutation({ mutationFn: (c: Contact) => api.request('DELETE', `/v1/contacts/${c.id}`), onSuccess: refresh, onError: () => toast.error('Could not remove the contact') })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Contact persons</legend>
      {list.data?.length === 0 && <p className="text-sm text-ink-muted">No contact persons yet.</p>}
      <ul>
        {list.data?.map((c) => (
          <li key={c.id} className="flex items-center gap-2">
            <span className="min-w-0 flex-1 truncate">
              {c.name}
              {c.designation ? `, ${c.designation}` : ''} <span className="text-sm text-ink-muted">{[c.phone, c.email].filter(Boolean).join(' · ')}</span>
            </span>
            {c.is_primary ? <span className="text-sm font-semibold text-primary-700">Primary</span> : canEdit && <IconButton type="button" variant="row" icon="check" label={`Make ${c.name} primary`} onClick={() => makePrimary.mutate(c)} />}
            {canEdit && <IconButton type="button" variant="row-danger" icon="trash" label={`Remove ${c.name}`} onClick={() => window.confirm(`Remove ${c.name}?`) && remove.mutate(c)} />}
          </li>
        ))}
      </ul>
      {canEdit && (
        <div className="grid gap-2 sm:grid-cols-2">
          {(['name', 'designation', 'phone', 'email'] as const).map((f) => (
            <FormField key={f} label={f[0]!.toUpperCase() + f.slice(1)} name={f} values={draft} errors={errors} onChange={(n, v) => setDraft((d) => ({ ...d, [n]: v }))} />
          ))}
          <div className="sm:col-span-2">
            <IconButton showText type="button" variant="secondary" icon="plus" label="Add contact" disabled={add.isPending} onClick={() => add.mutate()} />
          </div>
        </div>
      )}
    </fieldset>
  )
}

interface Factory {
  id: number
  name: string
  address: string | null
  contact_name: string | null
  contact_phone: string | null
}

/** Factories of a buyer: address and a contact. */
export function FactoriesPanel({ id, canEdit }: { id: number; canEdit: boolean }) {
  const queryClient = useQueryClient()
  const key = ['factories', id]
  const blank = { name: '', address: '', contact_name: '', contact_phone: '' }
  const [draft, setDraft] = useState<Record<string, unknown>>(blank)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const list = useQuery({ queryKey: key, queryFn: async () => ((await api.request('GET', `/v1/buyers/${id}/factories`)) as { data: Factory[] }).data })
  const refresh = () => queryClient.invalidateQueries({ queryKey: key })

  const add = useMutation({
    mutationFn: () => api.request('POST', `/v1/buyers/${id}/factories`, { body: draft }),
    onSuccess: () => {
      setDraft(blank)
      setErrors({})
      void refresh()
    },
    onError: (e) => {
      setErrors(fieldErrors(e))
      toast.error(message(e, 'Could not add the factory'))
    },
  })
  const remove = useMutation({ mutationFn: (f: Factory) => api.request('DELETE', `/v1/factories/${f.id}`), onSuccess: refresh, onError: () => toast.error('Could not remove the factory') })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Factories</legend>
      {list.data?.length === 0 && <p className="text-sm text-ink-muted">No factories yet.</p>}
      <ul>
        {list.data?.map((f) => (
          <li key={f.id} className="flex items-center gap-2">
            <span className="min-w-0 flex-1 truncate">
              {f.name} <span className="text-sm text-ink-muted">{[f.address, f.contact_name, f.contact_phone].filter(Boolean).join(' · ')}</span>
            </span>
            {canEdit && <IconButton type="button" variant="row-danger" icon="trash" label={`Remove ${f.name}`} onClick={() => window.confirm(`Remove ${f.name}?`) && remove.mutate(f)} />}
          </li>
        ))}
      </ul>
      {canEdit && (
        <div className="grid gap-2 sm:grid-cols-2">
          <FormField label="Factory name" name="name" values={draft} errors={errors} onChange={(n, v) => setDraft((d) => ({ ...d, [n]: v }))} />
          <FormField label="Address" name="address" values={draft} errors={errors} onChange={(n, v) => setDraft((d) => ({ ...d, [n]: v }))} />
          <FormField label="Contact name" name="contact_name" values={draft} errors={errors} onChange={(n, v) => setDraft((d) => ({ ...d, [n]: v }))} />
          <FormField label="Contact phone" name="contact_phone" values={draft} errors={errors} onChange={(n, v) => setDraft((d) => ({ ...d, [n]: v }))} />
          <div className="sm:col-span-2">
            <IconButton showText type="button" variant="secondary" icon="plus" label="Add factory" disabled={add.isPending} onClick={() => add.mutate()} />
          </div>
        </div>
      )}
    </fieldset>
  )
}

interface Assignment {
  id: number
  sales_person: { id: number; name: string } | null
  assigned_on: string
  ended_on: string | null
  reason: string | null
  current: boolean
}

/** Who looks after a buyer, with the full history. Assign when nobody does; transfer (with a reason) otherwise. */
export function AssignmentPanel({ id, canAssign }: { id: number; canAssign: boolean }) {
  const queryClient = useQueryClient()
  const key = ['assignments', id]
  const [to, setTo] = useState('')
  const [reason, setReason] = useState('')
  const history = useQuery({ queryKey: key, queryFn: async () => ((await api.request('GET', `/v1/buyers/${id}/assignments`)) as { data: Assignment[] }).data })
  const people = useQuery({
    queryKey: ['sales-persons', 'pick'],
    enabled: canAssign,
    queryFn: async () => ((await api.request('GET', '/v1/sales-persons?all=1&active=1')) as { data: { id: number; name: string }[] }).data,
  })
  const current = history.data?.find((a) => a.current)

  const save = useMutation({
    mutationFn: () => api.request('POST', `/v1/buyers/${id}/${current ? 'transfer' : 'assignments'}`, { body: { sales_person_id: Number(to), reason: reason || undefined } }),
    onSuccess: () => {
      toast.success(current ? 'Buyer transferred' : 'Buyer assigned')
      setTo('')
      setReason('')
      void queryClient.invalidateQueries({ queryKey: key })
      void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/buyers'] })
    },
    onError: (e) => toast.error(message(e, 'Could not save the assignment')),
  })

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Sales person</legend>
      <p className="text-sm">{current?.sales_person ? `Looked after by ${current.sales_person.name} since ${current.assigned_on}.` : 'Not assigned to anyone.'}</p>
      {canAssign && (
        <div className="grid gap-2 sm:grid-cols-2">
          <FormField
            label={current ? 'Transfer to' : 'Assign to'}
            name="to"
            type="select"
            values={{ to }}
            errors={{}}
            options={(people.data ?? []).filter((p) => p.id !== current?.sales_person?.id).map((p) => ({ value: p.id, label: p.name }))}
            onChange={(_n, v) => setTo(String(v ?? ''))}
          />
          <FormField label={current ? 'Reason (required)' : 'Reason'} name="reason" values={{ reason }} errors={{}} onChange={(_n, v) => setReason(String(v ?? ''))} />
          <div className="sm:col-span-2">
            <IconButton showText type="button" variant="secondary" icon="check" label={current ? 'Transfer' : 'Assign'} disabled={!to || (!!current && !reason) || save.isPending} onClick={() => save.mutate()} />
          </div>
        </div>
      )}
      {history.data && history.data.length > 0 && (
        <table className="w-full text-sm">
          <caption className="sr-only">Assignment history</caption>
          <thead>
            <tr className="text-left text-ink-muted">
              <th>Sales person</th>
              <th>From</th>
              <th>To</th>
              <th>Reason</th>
            </tr>
          </thead>
          <tbody>
            {history.data.map((a) => (
              <tr key={a.id}>
                <td>{a.sales_person?.name}</td>
                <td>{a.assigned_on}</td>
                <td>{a.ended_on ?? 'now'}</td>
                <td>{a.reason}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </fieldset>
  )
}

/** The PI header and signature images of a principal. They are private; "View" downloads through the authorised endpoint. */
export function PrincipalImages({ row, canEdit }: { row: { id: number; pi_header_set?: unknown; pi_signature_set?: unknown }; canEdit: boolean }) {
  return (
    <fieldset className="space-y-3">
      <legend className="font-semibold">Proforma invoice images</legend>
      <PrivateImage principal={row.id} image="pi-header" label="PI header image" initial={Boolean(row.pi_header_set)} canEdit={canEdit} />
      <PrivateImage principal={row.id} image="pi-signature" label="Signature image" initial={Boolean(row.pi_signature_set)} canEdit={canEdit} />
    </fieldset>
  )
}

function PrivateImage({ principal, image, label, initial, canEdit }: { principal: number; image: 'pi-header' | 'pi-signature'; label: string; initial: boolean; canEdit: boolean }) {
  const queryClient = useQueryClient()
  const [set, setSet] = useState(initial)
  const [progress, setProgress] = useState<number | null>(null)
  const path = `/v1/principals/${principal}/${image}`

  async function upload(file: File) {
    const problem = checkImage(file)
    if (problem) return toast.error(problem)
    setProgress(0)
    try {
      await uploadFile(path, file, setProgress)
      setSet(true)
      void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/principals'] })
    } catch (e) {
      toast.error(message(e, 'Could not upload the image'))
    } finally {
      setProgress(null)
    }
  }

  const remove = useMutation({
    mutationFn: () => api.request('DELETE', path),
    onSuccess: () => {
      setSet(false)
      void queryClient.invalidateQueries({ queryKey: ['crud', '/v1/principals'] })
    },
    onError: () => toast.error('Could not remove the image'),
  })

  return (
    <div className="flex flex-wrap items-center gap-2">
      <span className="w-40 text-sm text-ink-muted">{label}</span>
      <span className="text-sm">{set ? 'Uploaded' : 'Not set'}</span>
      {set && <IconButton type="button" variant="row" icon="download" label={`View ${label}`} onClick={() => void downloadFile(path, `${image}.img`).catch(() => toast.error('Download failed'))} />}
      {set && canEdit && <IconButton type="button" variant="row-danger" icon="trash" label={`Remove ${label}`} onClick={() => window.confirm(`Remove the ${label.toLowerCase()}?`) && remove.mutate()} />}
      {canEdit && (
        <input
          type="file"
          aria-label={`Choose ${label}`}
          accept="image/jpeg,image/png,image/webp"
          disabled={progress !== null}
          onChange={(e) => {
            const file = e.target.files?.[0]
            e.target.value = ''
            if (file) void upload(file)
          }}
        />
      )}
    </div>
  )
}
