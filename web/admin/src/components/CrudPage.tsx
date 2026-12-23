import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useCallback, useState, type ReactNode } from 'react'
import { ApiError } from '@indentry/api-client'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { api } from '../api'
import { loadUser } from '../auth/oauth'
import { useAuth } from '../auth/store'
import { blank, fieldErrors, payload } from '../lib/crud'
import { moveId } from '../lib/reorder'
import type { Listing } from '../types'
import { BilingualField } from './BilingualField'
import { Forbidden, NotFound } from '../pages/errors'
import { ConfirmDialog, Modal } from './ConfirmDialog'
import { ImagePanel } from './ImagePanel'
import { DataTable, type Column } from './DataTable'
import { FormField, type FieldOption, type FieldType } from './FormField'
import { toast } from './Toast'
import { AttachmentPanel } from './AttachmentPanel'
import { CsvImport } from './CsvImport'
import { LabelSheet, PrintDialog, type Label } from './Print'
import { ListToolbar, type ListFilter } from './ListToolbar'
import { downloadFile } from '../lib/download'
import { IconButton } from './IconButton'

export type Row = Record<string, unknown> & { id: number }

/** An extra button on each row (suspend, sign out...). Shown when the user holds `permission` and `show` allows the row. */
export interface RowAction {
  label: string
  icon: string
  permission: string
  show?: (row: Row) => boolean
  /** Asked before running; omit to run at once. */
  confirm?: (row: Row) => string
  run: (row: Row) => Promise<unknown>
  done?: string
}

export interface CrudField {
  name: string
  label: string
  type?: FieldType
  /** Renders `name` and `name_2nd`, labelled with the locale codes. Text, textarea and richtext only. */
  bilingual?: boolean
  required?: boolean
  hint?: string
  options?: FieldOption[]
  /** Options fetched from the API instead (roles for a user, permissions for a role); `map` turns one item of `data` into an option. */
  optionsFrom?: { endpoint: string; map: (item: never) => FieldOption; /** Keeps only some of the fetched items. */ filter?: (item: never) => boolean }
  /** Field is shown (and sent) only when this returns true; `row` is null on create. */
  when?: (values: Record<string, unknown>, row: Row | null) => boolean
  /** Starting value on create. */
  initial?: unknown
}

/**
 * Everything a module needs to get a list + create/edit/delete screen. Add an object to modules.ts; no new page code.
 * Permissions are `${key}.view|create|update|delete`; buttons the user may not use are not rendered.
 */
export interface CrudConfig {
  key: string
  /** Names the export file and tells lists apart when several share one permission `key` (master data). Defaults to `key`. */
  slug?: string
  path: string
  title: string
  /** Collection endpoint, e.g. `/v1/faqs`; rows live at `${endpoint}/${id}`. */
  endpoint: string
  columns: Column<Row>[]
  fields: CrudField[]
  /** Singular noun for dialogs: "FAQ". */
  noun: string
  /** Text identifying a row in the delete confirmation. */
  rowLabel?: (row: Row) => string
  /** Seeded, edit-only modules (sections) turn these off. */
  canCreate?: boolean
  canDelete?: boolean
  /** Per-row refinements of the permission checks (a superadmin row is not editable, a seeded menu row not deletable). */
  rowCanEdit?: (row: Row) => boolean
  rowCanDelete?: (row: Row) => boolean
  rowActions?: RowAction[]
  /**
   * Rows become draggable. Dropping sends the new order of the rows sharing `group` (all rows when omitted) as
   * `PUT endpoint {ids}`. Needs `${key}.update`.
   */
  /** The rows have an image at `${endpoint}/${id}/image` (POST to replace, DELETE to remove); shown on the edit page. */
  image?: boolean
  /** What that image is called: "Photo". */
  imageLabel?: string
  reorder?: { endpoint: string; group?: (row: Row) => unknown }
  /** The API accepts `?search=` on this list. */
  search?: boolean
  filters?: ListFilter[]
  /** `export`: GET `${endpoint}/export`. `import`: the columns of POST `${endpoint}/import` (needs `${key}.create`). */
  csv?: { export?: boolean; import?: string[] }
  /** Key in the API's config/attachments.php: the edit page lists and uploads the record's files. */
  attachments?: string
  /** Extra sections on the edit page of a saved row (contacts, history...). `can` answers permission checks. */
  panels?: (row: Row, can: (permission: string) => boolean) => ReactNode
  /** New and Edit open this page instead of the generated form page (a record too big for a form: quotations). */
  openPath?: (id: number | 'new') => string
  /** QR labels for the rows on screen. */
  labels?: (row: Row) => Label
}

/** Where the list was (page, search, filters), carried to the form page and back. */
interface ListState {
  page: number
  query: Record<string, string>
}

/** Forms with rich text or a permission matrix get a wider page. */
function formWidth(fields: CrudField[]): string {
  return fields.some((f) => f.type === 'richtext' || f.type === 'checkgroup') ? 'max-w-5xl' : 'max-w-3xl'
}

export function CrudPage({ config }: { config: CrudConfig }) {
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const restored = (useLocation().state as { list?: ListState } | null)?.list
  const can = useAuth((s) => s.can)
  const [page, setPage] = useState(restored?.page ?? 1)
  const [query, setQuery] = useState<Record<string, string>>(restored?.query ?? {})
  const [importing, setImporting] = useState(false)
  const [labelling, setLabelling] = useState(false)
  // A new search, filter or sort starts again at the first page.
  const setParam = useCallback((name: string, value: string) => {
    setQuery((q) => ({ ...q, [name]: value }))
    setPage(1)
  }, [])
  const [deleting, setDeleting] = useState<Row | null>(null)
  const [acting, setActing] = useState<{ action: RowAction; row: Row } | null>(null)

  const canCreate = config.canCreate !== false && can(`${config.key}.create`)
  const canUpdate = can(`${config.key}.update`)
  const canDelete = config.canDelete !== false && can(`${config.key}.delete`)

  const listKey = ['crud', config.endpoint, page, query]
  const params = Object.fromEntries(Object.entries(query).filter(([, v]) => v !== ''))
  const list = useQuery({
    queryKey: listKey,
    placeholderData: keepPreviousData,
    queryFn: async () => (await api.request('GET', config.endpoint, { query: { page, ...params } })) as Listing<Row>,
  })

  const move = useMutation({
    mutationFn: (ids: number[]) => api.request('PUT', config.reorder!.endpoint, { body: { ids } }),
    onSuccess: () => void refresh(),
    onError: () => toast.error('Could not save the new order'),
  })

  const onDropRow = (from: Row, to: Row) => {
    const group = config.reorder?.group
    if (group && group(from) !== group(to)) return

    const siblings = group ? rows.filter((r) => group(r) === group(from)) : rows
    const ids = siblings.map((r) => r.id)
    const next = moveId(ids, from.id, to.id)
    if (next !== ids) move.mutate(next)
  }

  const rows = list.data?.data ?? []
  // Menu, role and user edits can change the signed-in user's sidebar, so it reloads after every write.
  const refresh = () => Promise.all([queryClient.invalidateQueries({ queryKey: ['crud', config.endpoint] }), queryClient.invalidateQueries({ queryKey: ['menus'] })])

  const remove = useMutation({
    mutationFn: (row: Row) => api.request('DELETE', `${config.endpoint}/${row.id}`),
    onSuccess: () => {
      toast.success(`${config.noun} deleted`)
      setDeleting(null)
      void refresh()
    },
    onError: () => toast.error(`Could not delete the ${config.noun.toLowerCase()}`),
  })

  const act = useMutation({
    mutationFn: ({ action, row }: { action: RowAction; row: Row }) => action.run(row),
    onSuccess: (_, { action }) => {
      toast.success(action.done ?? `${action.label} done`)
      setActing(null)
      void refresh()
    },
    onError: (error, { action }) => {
      setActing(null)
      toast.error(error instanceof ApiError && error.status === 403 ? "You are not allowed to do that" : `Could not ${action.label.toLowerCase()}`)
    },
  })
  const runAction = (action: RowAction, row: Row) => (action.confirm ? setActing({ action, row }) : act.mutate({ action, row }))
  const visibleActions = (row: Row) => (config.rowActions ?? []).filter((a) => can(a.permission) && (a.show?.(row) ?? true))

  const meta = list.data?.meta
  const open = (id: number | 'new') =>
    navigate(config.openPath ? config.openPath(id) : id === 'new' ? `${config.path}/new` : `${config.path}/${id}/edit`, { state: { list: { page, query } } })
  const actions = (row: Row): ReactNode => (
    <span className="inline-flex gap-2">
      {visibleActions(row).map((a) => (
        <IconButton key={a.label} variant="row" icon={a.icon} label={a.label} onClick={() => runAction(a, row)} />
      ))}
      {canUpdate && (config.rowCanEdit?.(row) ?? true) && (
        <IconButton variant="row" icon="pencil" label="Edit" onClick={() => open(row.id)} />
      )}
      {canDelete && (config.rowCanDelete?.(row) ?? true) && (
        <IconButton variant="row-danger" icon="trash" label="Delete" onClick={() => setDeleting(row)} />
      )}
    </span>
  )

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-semibold">{config.title}</h1>
        {canCreate && (
          <IconButton showText variant="primary" icon="plus" label={`New ${config.noun.toLowerCase()}`} onClick={() => open('new')} />
        )}
      </header>

      <ListToolbar
        search={config.search ?? false}
        filters={config.filters}
        values={query}
        onChange={setParam}
        onExport={config.csv?.export ? () => void downloadFile(`${config.endpoint}/export`, `${config.slug ?? config.key}.csv`, params).catch(() => toast.error('Export failed')) : undefined}
        onImport={config.csv?.import && canCreate ? () => setImporting(true) : undefined}
        onLabels={config.labels && rows.length > 0 ? () => setLabelling(true) : undefined}
      />

      {list.isError ? (
        <p role="alert" className="text-danger">
          Could not load {config.title.toLowerCase()}.
        </p>
      ) : (
        <DataTable
          columns={config.columns}
          rows={rows}
          rowKey={(r) => r.id}
          loading={list.isPending}
          actions={canUpdate || canDelete || (config.rowActions?.length ?? 0) > 0 ? actions : undefined}
          onDropRow={config.reorder && canUpdate ? onDropRow : undefined}
          sort={query.sort}
          onSort={(sort) => setParam('sort', sort)}
        />
      )}

      {meta && meta.last_page > 1 && (
        <nav className="flex items-center justify-end gap-3" aria-label="Pagination">
          <IconButton variant="secondary" icon="chevron-left" label="Previous" disabled={page <= 1} onClick={() => setPage(page - 1)} />
          <span className="text-ink-muted">
            {meta.current_page} / {meta.last_page}
          </span>
          <IconButton variant="secondary" icon="chevron-right" label="Next" disabled={page >= meta.last_page} onClick={() => setPage(page + 1)} />
        </nav>
      )}

      {config.csv?.import && (
        <Modal open={importing} title="Import CSV" onClose={() => setImporting(false)}>
          <CsvImport
            endpoint={`${config.endpoint}/import`}
            columns={config.csv.import}
            onDone={() => {
              setImporting(false)
              void refresh()
            }}
          />
        </Modal>
      )}

      {config.labels && labelling && (
        <PrintDialog open title="Labels" onClose={() => setLabelling(false)}>
          <LabelSheet labels={rows.map(config.labels)} />
        </PrintDialog>
      )}

      <ConfirmDialog
        open={acting !== null}
        title={acting?.action.label ?? ""}
        message={acting ? (acting.action.confirm?.(acting.row) ?? "") : ""}
        confirmLabel={acting?.action.label ?? "Confirm"}
        busy={act.isPending}
        onConfirm={() => acting && act.mutate(acting)}
        onCancel={() => setActing(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title={`Delete ${config.noun.toLowerCase()}`}
        message={`Delete ${deleting && config.rowLabel ? `"${config.rowLabel(deleting)}"` : `this ${config.noun.toLowerCase()}`}? This cannot be undone.`}
        confirmLabel="Delete"
        danger
        busy={remove.isPending}
        onConfirm={() => deleting && remove.mutate(deleting)}
        onCancel={() => setDeleting(null)}
      />
    </section>
  )
}

/** The create (`<path>/new`) and edit (`<path>/:id/edit`) page of a module. */
export function CrudFormPage({ config }: { config: CrudConfig }) {
  const { id } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const list = (useLocation().state as { list?: ListState } | null)?.list
  const record = useQuery({
    queryKey: ['crud', config.endpoint, 'row', id],
    enabled: id !== undefined,
    queryFn: async () => ((await api.request('GET', `${config.endpoint}/${id}`)) as { data: Row }).data,
  })
  const back = () => navigate(config.path, { state: { list } })

  if (id !== undefined && record.isError) return <NotFound />
  if (record.data && config.rowCanEdit && !config.rowCanEdit(record.data)) return <Forbidden />

  const done = (saved: Row | undefined) => {
    void queryClient.invalidateQueries({ queryKey: ['crud', config.endpoint] })
    void queryClient.invalidateQueries({ queryKey: ['menus'] })
    void queryClient.invalidateQueries({ queryKey: ['options'] })
    // The signed-in user's own name, roles or permissions may have changed.
    const me = useAuth.getState().user
    if (config.key === 'roles' || (config.key === 'users' && saved?.id === me?.id)) void loadUser().catch(() => undefined)
    // A new record with photo, files or further sections goes on to them; anything else returns to the list.
    if (id === undefined && saved && (config.image || config.attachments || config.panels) && useAuth.getState().can(`${config.key}.update`)) {
      navigate(`${config.path}/${saved.id}/edit`, { replace: true, state: { list } })
    } else back()
  }
  const title = `${id === undefined ? 'New' : 'Edit'} ${config.noun.toLowerCase()}`

  return (
    <section className={`space-y-4 ${formWidth(config.fields)}`}>
      <header className="space-y-1">
        <Link to={config.path} state={{ list }} className="text-sm text-ink-muted underline">
          Back to {config.title.toLowerCase()}
        </Link>
        <h1 className="text-2xl font-semibold">{title}</h1>
      </header>
      <div className="card p-4 sm:p-6">
        {id !== undefined && !record.data ? (
          <p role="status">Loading...</p>
        ) : (
          <CrudForm key={id ?? 'new'} config={config} row={record.data ?? null} onDone={done} onCancel={back} />
        )}
      </div>
    </section>
  )
}

function CrudForm({ config, row, onDone, onCancel }: { config: CrudConfig; row: Row | null; onDone: (saved: Row | undefined) => void; onCancel: () => void }) {
  const queryClient = useQueryClient()
  const can = useAuth((s) => s.can)
  const [values, setValues] = useState<Record<string, unknown>>(() => ({ ...blank(config.fields), ...(row ?? {}) }))
  const [errors, setErrors] = useState<Record<string, string>>({})
  const set = (name: string, value: unknown) => setValues((v) => ({ ...v, [name]: value }))
  const visible = config.fields.filter((f) => !f.when || f.when(values, row))

  const save = useMutation({
    mutationFn: () =>
      row
        ? api.request('PATCH', `${config.endpoint}/${row.id}`, { body: payload(visible, values) })
        : api.request('POST', config.endpoint, { body: payload(visible, values) }),
    onSuccess: (response) => {
      toast.success(`${config.noun} saved`)
      onDone((response as { data?: Row } | undefined)?.data)
    },
    onError: (error) => {
      setErrors(fieldErrors(error))
      toast.error(error instanceof ApiError && error.status === 422 ? 'Please fix the highlighted fields' : `Could not save the ${config.noun.toLowerCase()}`)
    },
  })

  return (
    <form
      className="space-y-3"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        setErrors({})
        save.mutate()
      }}
    >
      {visible.map((f) =>
        f.bilingual ? (
          <BilingualField
            key={f.name}
            label={f.label}
            name={f.name}
            type={f.type === 'textarea' || f.type === 'richtext' ? f.type : 'text'}
            required={f.required}
            values={values}
            errors={errors}
            onChange={set}
          />
        ) : (
          <OptionsField key={f.name} field={f} value={values[f.name]} error={errors[f.name]} onChange={(v) => set(f.name, v)} />
        ),
      )}
      {config.image &&
        (row ? (
          <ImagePanel label={config.imageLabel} endpoint={`${config.endpoint}/${row.id}/image`} image={row.image as { url: string } | null | undefined} onChange={() => void queryClient.invalidateQueries({ queryKey: ['crud', config.endpoint] })} />
        ) : (
          <p className="text-sm text-ink-muted">Save first, then add {config.imageLabel ? `a ${config.imageLabel.toLowerCase()}` : 'an image'}.</p>
        ))}
      {row && config.panels?.(row, can)}
      {config.attachments && row && <AttachmentPanel type={config.attachments} id={row.id} canEdit />}
      <div className="flex justify-end gap-2 pt-2">
        <IconButton showText variant="secondary" icon="x" label="Cancel" onClick={onCancel} />
        <IconButton showText type="submit" variant="primary" icon="save" label="Save" disabled={save.isPending} />
      </div>
    </form>
  )
}

/** A plain field whose options may come from the API. */
function OptionsField({ field, value, error, onChange }: { field: CrudField; value: unknown; error?: string; onChange: (value: unknown) => void }) {
  const remote = field.optionsFrom
  const options = useQuery({
    queryKey: ['options', remote?.endpoint],
    enabled: remote !== undefined,
    staleTime: 60_000,
    queryFn: async () => ((await api.request('GET', remote!.endpoint)) as { data: never[] }).data.filter(remote!.filter ?? (() => true)).map(remote!.map),
  })

  return (
    <FormField
      label={field.label}
      name={field.name}
      type={field.type}
      required={field.required}
      hint={field.hint}
      options={remote ? options.data : field.options}
      value={value}
      error={error}
      onChange={onChange}
    />
  )
}
