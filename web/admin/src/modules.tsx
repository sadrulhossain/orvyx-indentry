import { api } from './api'
import type { CrudConfig } from './components/CrudPage'
import { masterData } from './masterData'
import { ItemPricesPanel, ItemSpecsPanel, PriceLinesPanel, TemplateFieldsPanel } from './components/CataloguePanels'
import { AssignmentPanel, ContactsPanel, FactoriesPanel, PrincipalImages } from './components/PartyPanels'

/** "faqs.view" -> row "faqs", column "view". */
export function permissionOption(name: string) {
  const [group = name, ...action] = name.split('.')

  return { value: name, label: action.join('.') || name, group }
}

/**
 * Admin modules are data. Each entry becomes a route (`path`, gated by `${key}.view`) and a CrudPage.
 * Sidebar entries come from the API (/me/menus), so a module also needs its menu row seeded.
 */
const refOptions = (list: string) => ({ endpoint: `/v1/master/${list}?all=1`, map: (r: { id: number; label: string }) => ({ value: r.id, label: r.label }) })
const status = (values: string[]) => values.map((v) => ({ value: v, label: v[0]!.toUpperCase() + v.slice(1) }))
const templateOption = (r: { id: number; code: string; name: string }) => ({ value: r.id, label: `${r.code} ${r.name}` })
const principalOption = (r: { id: number; code: string; name: string }) => ({ value: r.id, label: `${r.code} ${r.name}` })

export const modules: CrudConfig[] = [
  ...masterData,
  {
    key: 'buyers',
    path: '/buyers',
    title: 'Buyers',
    noun: 'Buyer',
    endpoint: '/v1/buyers',
    search: true,
    csv: { export: true },
    attachments: 'buyer',
    rowLabel: (r) => `${r.code} ${r.name}`,
    filters: [
      { name: 'status', label: 'Status', options: status(['prospect', 'active', 'inactive']) },
      { name: 'assigned', label: 'Sales person', options: [{ value: 'no', label: 'Not assigned' }, { value: 'yes', label: 'Assigned' }] },
    ],
    columns: [
      { key: 'code', header: 'Code', sortable: true },
      { key: 'name', header: 'Name', sortable: true },
      { key: 'category', header: 'Category', render: (r) => (r.category as { name: string } | null)?.name ?? '' },
      { key: 'country', header: 'Country', render: (r) => (r.country as { code: string } | null)?.code ?? '' },
      { key: 'sales_person', header: 'Sales person', render: (r) => (r.sales_person as { name: string } | null)?.name ?? '' },
      { key: 'status', header: 'Status', sortable: true },
    ],
    fields: [
      { name: 'code', label: 'Code', required: true, hint: 'Unique. Letters, numbers and - _ / . only.' },
      { name: 'name', label: 'Name', required: true },
      { name: 'buyer_category_id', label: 'Category', type: 'select', optionsFrom: refOptions('buyer_categories') },
      { name: 'country_id', label: 'Country', type: 'select', optionsFrom: refOptions('countries') },
      { name: 'status', label: 'Status', type: 'select', required: true, initial: 'active', options: status(['prospect', 'active', 'inactive']) },
      { name: 'address', label: 'Address', type: 'textarea' },
      { name: 'notes', label: 'Notes', type: 'textarea' },
    ],
    panels: (row, can) => (
      <>
        <ContactsPanel party="buyers" id={row.id} canEdit={can('buyers.update')} />
        <FactoriesPanel id={row.id} canEdit={can('buyers.update')} />
        <AssignmentPanel id={row.id} canAssign={can('buyers.assign')} />
      </>
    ),
  },
  {
    key: 'principals',
    path: '/principals',
    title: 'Principals',
    noun: 'Principal',
    endpoint: '/v1/principals',
    search: true,
    csv: { export: true },
    attachments: 'principal',
    rowLabel: (r) => `${r.code} ${r.name}`,
    filters: [
      { name: 'status', label: 'Status', options: status(['active', 'inactive']) },
      { name: 'pi_required', label: 'PI', options: [{ value: '1', label: 'PI required' }, { value: '0', label: 'No PI' }] },
    ],
    columns: [
      { key: 'code', header: 'Code', sortable: true },
      { key: 'name', header: 'Name', sortable: true },
      { key: 'country', header: 'Country', render: (r) => (r.country as { code: string } | null)?.code ?? '' },
      { key: 'rating', header: 'Rating', sortable: true },
      { key: 'pi_required', header: 'PI', render: (r) => (r.pi_required ? 'Required' : 'No') },
      {
        key: 'bb_permission_expires_on',
        header: 'BB permission expires',
        sortable: true,
        render: (r) => (
          <span className={r.bb_permission_expiry ? 'font-semibold text-danger' : ''}>
            {String(r.bb_permission_expires_on ?? '')}
            {r.bb_permission_expiry === 'expired' ? ' (expired)' : r.bb_permission_expiry === 'expiring' ? ' (expires soon)' : ''}
          </span>
        ),
      },
    ],
    fields: [
      { name: 'code', label: 'Code', required: true, hint: 'Unique. Letters, numbers and - _ / . only.' },
      { name: 'name', label: 'Name', required: true },
      { name: 'country_id', label: 'Country', type: 'select', optionsFrom: refOptions('countries') },
      { name: 'rating', label: 'Rating (1 to 5)', type: 'number' },
      { name: 'status', label: 'Status', type: 'select', required: true, initial: 'active', options: status(['active', 'inactive']) },
      { name: 'address', label: 'Address', type: 'textarea' },
      { name: 'pi_required', label: 'A proforma invoice is required', type: 'checkbox', initial: true },
      { name: 'default_pi_format', label: 'Default PI format', type: 'select', initial: 'standard', options: status(['standard', 'compact', 'detailed']) },
      { name: 'bb_permission_number', label: 'Bangladesh Bank permission number' },
      { name: 'bb_permission_expires_on', label: 'Permission expires on', type: 'date', hint: 'A warning shows before this date.' },
      { name: 'notes', label: 'Notes', type: 'textarea' },
    ],
    panels: (row, can) => (
      <>
        <ContactsPanel party="principals" id={row.id} canEdit={can('principals.update')} />
        <PrincipalImages row={row} canEdit={can('principals.update')} />
      </>
    ),
  },
  {
    key: 'sales_persons',
    path: '/sales-persons',
    title: 'Sales persons',
    noun: 'Sales person',
    endpoint: '/v1/sales-persons',
    search: true,
    csv: { export: true },
    rowLabel: (r) => `${r.code} ${r.name}`,
    filters: [{ name: 'active', label: 'Status', options: [{ value: '1', label: 'Active' }, { value: '0', label: 'Inactive' }] }],
    columns: [
      { key: 'code', header: 'Code', sortable: true },
      { key: 'name', header: 'Name', sortable: true },
      { key: 'user', header: 'User', render: (r) => (r.user as { email: string } | null)?.email ?? '' },
      { key: 'buyers_count', header: 'Buyers' },
      { key: 'active', header: 'Active', render: (r) => (r.active ? 'Yes' : 'No') },
    ],
    fields: [
      { name: 'code', label: 'Code', required: true, hint: 'Unique.' },
      { name: 'name', label: 'Name', required: true },
      { name: 'user_id', label: 'Login user', type: 'select', hint: 'Optional. One user can be one sales person.', optionsFrom: { endpoint: '/v1/users?per_page=100', map: (u: { id: number; name: string; email: string }) => ({ value: u.id, label: `${u.name} (${u.email})` }) } },
      { name: 'phone', label: 'Phone' },
      { name: 'email', label: 'Email' },
      { name: 'active', label: 'Active', type: 'checkbox', initial: true },
    ],
  },
  {
    key: 'item_templates',
    path: '/item-templates',
    title: 'Item templates',
    noun: 'Item template',
    endpoint: '/v1/item-templates',
    search: true,
    rowLabel: (r) => `${r.code} ${r.name}`,
    filters: [{ name: 'active', label: 'Status', options: [{ value: '1', label: 'Active' }, { value: '0', label: 'Inactive' }] }],
    columns: [
      { key: 'code', header: 'Code', sortable: true },
      { key: 'name', header: 'Name', sortable: true },
      { key: 'category', header: 'Category', render: (r) => (r.category as { name: string } | null)?.name ?? '' },
      { key: 'attribute_fields_count', header: 'Spec fields' },
      { key: 'items_count', header: 'Items' },
      { key: 'active', header: 'Active', render: (r) => (r.active ? 'Yes' : 'No') },
    ],
    fields: [
      { name: 'code', label: 'Code', required: true, hint: 'Unique. Letters, numbers and - _ / . only.' },
      { name: 'name', label: 'Name', required: true },
      { name: 'item_category_id', label: 'Category', type: 'select', optionsFrom: refOptions('item_categories') },
      { name: 'default_unit_id', label: 'Default unit', type: 'select', optionsFrom: refOptions('units') },
      { name: 'default_hazard_class_id', label: 'Default hazard class', type: 'select', optionsFrom: refOptions('hazard_classes') },
      { name: 'description', label: 'Description', type: 'textarea' },
      { name: 'active', label: 'Active', type: 'checkbox', initial: true },
    ],
    panels: (row, can) => <TemplateFieldsPanel id={row.id} canEdit={can('item_templates.update')} />,
  },
  {
    key: 'items',
    path: '/items',
    title: 'Items',
    noun: 'Item',
    endpoint: '/v1/items',
    search: true,
    csv: { export: true },
    attachments: 'item',
    rowLabel: (r) => `${r.code} ${r.name}`,
    filters: [
      { name: 'active', label: 'Status', options: [{ value: '1', label: 'Active' }, { value: '0', label: 'Inactive' }] },
    ],
    columns: [
      { key: 'code', header: 'Code', sortable: true },
      { key: 'name', header: 'Name', sortable: true },
      { key: 'template', header: 'Template', render: (r) => (r.template as { name: string } | null)?.name ?? '' },
      { key: 'principal', header: 'Principal', render: (r) => (r.principal as { name: string } | null)?.name ?? '' },
      { key: 'unit', header: 'Unit', render: (r) => (r.unit as { code: string } | null)?.code ?? '' },
      { key: 'active', header: 'Active', render: (r) => (r.active ? 'Yes' : 'No') },
    ],
    fields: [
      { name: 'code', label: 'Code', required: true, hint: 'Unique. Letters, numbers and - _ / . only.' },
      { name: 'name', label: 'Name', required: true },
      { name: 'item_template_id', label: 'Template', type: 'select', hint: 'Decides which spec fields the item has. Changing it clears the specs.', optionsFrom: { endpoint: '/v1/item-templates?per_page=100', map: templateOption } },
      { name: 'item_category_id', label: 'Category', type: 'select', optionsFrom: refOptions('item_categories') },
      { name: 'principal_id', label: 'Principal', type: 'select', optionsFrom: { endpoint: '/v1/principals?per_page=100', map: principalOption } },
      { name: 'unit_id', label: 'Unit', type: 'select', optionsFrom: refOptions('units') },
      { name: 'hazard_class_id', label: 'Hazard class', type: 'select', optionsFrom: refOptions('hazard_classes') },
      { name: 'packing_type_id', label: 'Packing type', type: 'select', optionsFrom: refOptions('packing_types') },
      { name: 'warranty_period_id', label: 'Warranty', type: 'select', optionsFrom: refOptions('warranty_periods') },
      { name: 'hs_code', label: 'HS code', hint: 'Digits and dots, e.g. 8445.10.' },
      { name: 'description', label: 'Description', type: 'textarea' },
      { name: 'active', label: 'Active', type: 'checkbox', initial: true },
    ],
    panels: (row, can) => (
      <>
        <ItemSpecsPanel key={`${row.id}-${String(row.item_template_id)}`} row={row} canEdit={can('items.update')} />
        <ItemPricesPanel id={row.id} />
      </>
    ),
  },
  {
    key: 'price_lists',
    path: '/price-lists',
    title: 'Price lists',
    noun: 'Price list',
    endpoint: '/v1/price-lists',
    search: true,
    rowLabel: (r) => `${r.code} ${r.name}`,
    rowCanEdit: (r) => r.status === 'draft',
    rowCanDelete: (r) => r.status === 'draft',
    filters: [
      { name: 'type', label: 'Type', options: [{ value: 'purchase', label: 'Purchase' }, { value: 'sales', label: 'Sales' }] },
      { name: 'status', label: 'Status', options: status(['draft', 'active', 'archived']) },
      { name: 'current', label: 'Today', options: [{ value: '1', label: 'In force today' }] },
    ],
    columns: [
      { key: 'code', header: 'Code', sortable: true },
      { key: 'name', header: 'Name', sortable: true },
      { key: 'type', header: 'Type' },
      { key: 'principal', header: 'Principal', render: (r) => (r.principal as { name: string } | null)?.name ?? '' },
      { key: 'currency', header: 'Currency', render: (r) => (r.currency as { code: string }).code },
      { key: 'valid_from', header: 'Valid from', sortable: true },
      { key: 'valid_to', header: 'Valid to', sortable: true, render: (r) => String(r.valid_to ?? 'Open') },
      { key: 'status', header: 'Status', sortable: true, render: (r) => `${String(r.status)}${r.current ? ' (in force)' : ''}` },
      { key: 'lines_count', header: 'Prices' },
    ],
    fields: [
      { name: 'code', label: 'Code', required: true, hint: 'Unique. Letters, numbers and - _ / . only.' },
      { name: 'name', label: 'Name', required: true },
      { name: 'type', label: 'Type', type: 'select', required: true, initial: 'purchase', options: [{ value: 'purchase', label: 'Purchase (from a principal)' }, { value: 'sales', label: 'Sales (to buyers)' }] },
      { name: 'principal_id', label: 'Principal', type: 'select', when: (v) => v.type === 'purchase', optionsFrom: { endpoint: '/v1/principals?per_page=100', map: principalOption } },
      { name: 'currency_id', label: 'Currency', type: 'select', required: true, optionsFrom: refOptions('currencies') },
      { name: 'valid_from', label: 'Valid from', type: 'date', required: true },
      { name: 'valid_to', label: 'Valid to', type: 'date', hint: 'Leave empty for no end date.' },
      { name: 'notes', label: 'Notes', type: 'textarea' },
    ],
    rowActions: [
      {
        label: 'Activate',
        icon: 'check',
        permission: 'price_lists.update',
        show: (r) => r.status === 'draft',
        confirm: (r) => `Activate ${String(r.code)}? Its prices become current and it can no longer be edited.`,
        run: (r) => api.request('POST', `/v1/price-lists/${r.id}/activate`),
        done: 'Price list activated',
      },
      {
        label: 'Archive',
        icon: 'x',
        permission: 'price_lists.update',
        show: (r) => r.status === 'active',
        confirm: (r) => `Archive ${String(r.code)}? Its prices are no longer offered.`,
        run: (r) => api.request('POST', `/v1/price-lists/${r.id}/archive`),
        done: 'Price list archived',
      },
      {
        label: 'Duplicate as a new draft',
        icon: 'plus',
        permission: 'price_lists.create',
        run: (r) => api.request('POST', `/v1/price-lists/${r.id}/duplicate`),
        done: 'Draft created',
      },
    ],
    panels: (row, can) => <PriceLinesPanel row={row} canEdit={can('price_lists.update')} />,
  },
  {
    key: 'users',
    path: '/users',
    title: 'Users',
    noun: 'User',
    endpoint: '/v1/users',
    search: true,
    filters: [{ name: 'status', label: 'Status', options: [{ value: 'active', label: 'Active' }, { value: 'suspended', label: 'Suspended' }] }],
    csv: { export: true, import: ['name', 'email', 'password'] },
    attachments: 'user',
    labels: (r) => ({ code: `USER:${r.id}`, title: String(r.name), lines: [String(r.email)] }),
    rowLabel: (r) => String(r.email),
    // The API refuses to edit or delete a superadmin; the buttons are simply not offered.
    rowCanEdit: (r) => !r.is_superadmin,
    rowCanDelete: (r) => !r.is_superadmin,
    rowActions: [
      {
        label: 'Suspend',
        icon: 'x',
        permission: 'users.update',
        show: (r) => !r.is_superadmin && r.status === 'active',
        confirm: (r) => `Suspend ${String(r.email)}? They are signed out everywhere and cannot sign in until reactivated.`,
        run: (r) => api.request('PATCH', `/v1/users/${r.id}/status`, { body: { status: 'suspended' } }),
        done: 'User suspended',
      },
      {
        label: 'Reactivate',
        icon: 'check',
        permission: 'users.update',
        show: (r) => r.status === 'suspended',
        run: (r) => api.request('PATCH', `/v1/users/${r.id}/status`, { body: { status: 'active' } }),
        done: 'User reactivated',
      },
      {
        label: 'Sign out everywhere',
        icon: 'log-out',
        permission: 'users.update',
        confirm: (r) => `Sign ${String(r.email)} out of every device?`,
        run: (r) => api.request('DELETE', `/v1/users/${r.id}/sessions`),
        done: 'Signed out everywhere',
      },
    ],
    columns: [
      { key: 'name', header: 'Name', sortable: true },
      { key: 'email', header: 'Email', sortable: true },
      { key: 'status', header: 'Status', render: (r) => (r.is_superadmin ? 'superadmin' : String(r.status)) },
      { key: 'roles', header: 'Roles', render: (r) => (Array.isArray(r.roles) ? r.roles.join(', ') : '') },
    ],
    fields: [
      { name: 'name', label: 'Name', required: true },
      { name: 'email', label: 'Email', required: true },
      { name: 'password', label: 'Password', type: 'password', hint: 'At least 12 characters. When editing, leave blank to keep the current one.' },
      { name: 'roles', label: 'Roles', type: 'checkgroup', optionsFrom: { endpoint: '/v1/roles', map: (role: { name: string }) => ({ value: role.name, label: role.name }) } },
    ],
  },
  {
    // The matrix: one row per module, one column per action, built from /v1/permissions ("faqs.view" -> row faqs, column view).
    key: 'roles',
    path: '/roles',
    title: 'Roles',
    noun: 'Role',
    endpoint: '/v1/roles',
    rowLabel: (r) => String(r.name),
    columns: [
      { key: 'name', header: 'Name' },
      { key: 'permissions', header: 'Permissions', render: (r) => (Array.isArray(r.permissions) ? r.permissions.length : 0) },
    ],
    fields: [
      { name: 'name', label: 'Name', required: true, hint: 'Lowercase letters, numbers, dashes and underscores.' },
      { name: 'permissions', label: 'Permissions', type: 'checkgroup', optionsFrom: { endpoint: '/v1/permissions', map: permissionOption } },
    ],
  },
  {
    // The tree, depth-first; drag reorders within the same parent. Seeded rows keep their path and permission and cannot be deleted;
    // custom rows (added here) can change both and be deleted.
    key: 'menus',
    path: '/menus',
    title: 'Menus',
    noun: 'Menu entry',
    endpoint: '/v1/menus',
    rowCanDelete: (r) => r.custom === true,
    reorder: { endpoint: '/v1/menus/reorder', group: (r) => r.parent_id ?? null },
    rowLabel: (r) => String(r.title),
    columns: [
      { key: 'title', header: 'Title', render: (r) => <span style={{ paddingLeft: `${Number(r.depth ?? 0) * 1.5}rem` }}>{String(r.title)}</span> },
      { key: 'path', header: 'Path' },
      { key: 'permission_name', header: 'Permission' },
      { key: 'active', header: 'Visible', render: (r) => (r.active ? 'Yes' : 'Hidden') },
    ],
    fields: [
      {
        name: 'parent_id',
        label: 'Group',
        type: 'select',
        hint: 'Leave empty for a top-level entry.',
        when: (_v, row) => row === null,
        optionsFrom: { endpoint: '/v1/menus', filter: (m: { permission_name: string | null }) => m.permission_name === null, map: (m: { id: number; title: string }) => ({ value: m.id, label: m.title }) },
      },
      { name: 'title', label: 'Title', required: true },
      { name: 'icon', label: 'Icon', type: 'icon', hint: 'Shown beside the menu entry in the sidebar.' },
      { name: 'active', label: 'Visible in the sidebar', type: 'checkbox', initial: true, hint: 'Hiding an entry hides its children too; the pages stay protected by permissions.' },
      {
        name: 'permission_name',
        label: 'Permission',
        type: 'select',
        hint: 'Who sees the link. Empty makes a group. You can only pick permissions you hold.',
        when: (_v, row) => row === null || row.custom === true,
        optionsFrom: { endpoint: '/v1/permissions', map: (name: string) => ({ value: name, label: name }) },
      },
      { name: 'path', label: 'Path', hint: 'For example /reports. Needed with a permission.', when: (_v, row) => row === null || row.custom === true },
    ],
  },
  {
    // Which notifications exist is decided by the code; wording and channels are edited here.
    key: 'notification_templates',
    path: '/notification-templates',
    title: 'Notification templates',
    noun: 'Template',
    endpoint: '/v1/notification-templates',
    canCreate: false,
    canDelete: false,
    rowLabel: (r) => String(r.key),
    columns: [
      { key: 'key', header: 'Key' },
      { key: 'subject', header: 'Subject' },
      { key: 'channels', header: 'Sent as', render: (r) => [r.in_app && 'in-app', r.email && 'email'].filter(Boolean).join(', ') || 'off' },
    ],
    fields: [
      { name: 'subject', label: 'Subject', required: true },
      { name: 'body', label: 'Message', type: 'textarea', required: true, hint: 'Words in braces, such as {name}, are filled in when it is sent.' },
      { name: 'in_app', label: 'Show in the app', type: 'checkbox' },
      { name: 'email', label: 'Send by email', type: 'checkbox' },
    ],
  },
  {
    // One series per document type, seeded from the API. Format and counter are edited here; the counter only goes up.
    key: 'number_series',
    path: '/number-series',
    title: 'Number series',
    noun: 'Series',
    endpoint: '/v1/number-series',
    canCreate: false,
    canDelete: false,
    rowLabel: (r) => String(r.label),
    columns: [
      { key: 'label', header: 'Document' },
      { key: 'prefix', header: 'Prefix' },
      { key: 'year_reset', header: 'Yearly reset', render: (r) => (r.year_reset ? 'Yes' : 'No') },
      { key: 'next_preview', header: 'Next number' },
    ],
    fields: [
      { name: 'prefix', label: 'Prefix', hint: 'Letters, numbers and - _ / . only, up to 20 characters.' },
      { name: 'year_reset', label: 'Start again at 1 each year', type: 'checkbox', hint: 'The year is then part of the number, for example QT-2026-0001.' },
      { name: 'padding', label: 'Digits', type: 'number', required: true, hint: 'Numbers are padded with zeros to this length (1 to 10).' },
      { name: 'next_number', label: 'Next number', type: 'number', required: true, hint: 'It can be raised, never lowered, so a number is never used twice.' },
    ],
  },
]
