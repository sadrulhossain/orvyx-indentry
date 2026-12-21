import { api } from './api'
import type { CrudConfig } from './components/CrudPage'
import { masterData } from './masterData'
import { BuyerOrdersPanel, OrderLink } from './components/OrderPanels'
import { BuyerShipmentsPanel } from './components/ShipmentPanels'
import { InspectionPanel, BuyerInspectionsPanel, inspectionResults, inspectionTypes } from './components/ApprovalPanels'
import { ActivitiesPanel, BuyerQuotationsPanel, LeadItemsPanel, LeadStagePanel, activityTypes, stages } from './components/CrmPanels'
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
const approvalTriggers = [
  { value: 'discount_percent_over', label: 'Discount over (%)' },
  { value: 'margin_percent_under', label: 'Margin under (%)' },
  { value: 'total_over', label: 'Total over (base currency)' },
]
const leadSources = [
  { value: 'referral', label: 'Referral' },
  { value: 'visit', label: 'Visit' },
  { value: 'phone', label: 'Phone' },
  { value: 'email', label: 'Email' },
  { value: 'web', label: 'Web' },
  { value: 'other', label: 'Other' },
]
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
        {can('activities.view') && <ActivitiesPanel owner="buyer" id={row.id} can={can} />}
        {can('quotations.view') && <BuyerQuotationsPanel id={row.id} />}
        {can('inspections.view') && <BuyerInspectionsPanel id={row.id} />}
        {can('orders.view') && <BuyerOrdersPanel id={row.id} />}
        {can('shipments.view') && <BuyerShipmentsPanel id={row.id} />}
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
    key: 'leads',
    path: '/leads',
    title: 'Leads',
    noun: 'Lead',
    endpoint: '/v1/leads',
    search: true,
    csv: { export: true },
    attachments: 'lead',
    rowLabel: (r) => `${r.code} ${r.title}`,
    filters: [
      { name: 'stage', label: 'Stage', options: stages },
      { name: 'source', label: 'Source', options: leadSources },
      { name: 'open', label: 'Open', options: [{ value: '1', label: 'Not won or lost' }] },
      { name: 'overdue', label: 'Follow-up', options: [{ value: '1', label: 'Overdue' }] },
    ],
    columns: [
      { key: 'code', header: 'Code', sortable: true },
      { key: 'title', header: 'Title', sortable: true },
      { key: 'company', header: 'Company', render: (r) => String((r.buyer as { name: string } | null)?.name ?? r.company_name ?? '') },
      { key: 'sales_person', header: 'Sales person', render: (r) => (r.sales_person as { name: string } | null)?.name ?? '' },
      { key: 'stage', header: 'Stage', sortable: true, render: (r) => `${String(r.stage)}${r.overdue_follow_up ? ' (follow-up overdue)' : ''}` },
      { key: 'expected_close_on', header: 'Expected close', sortable: true },
    ],
    fields: [
      { name: 'title', label: 'Title', required: true },
      { name: 'source', label: 'Source', type: 'select', initial: 'other', options: leadSources },
      { name: 'buyer_id', label: 'Existing buyer', type: 'select', hint: 'Leave empty for a new prospect.', optionsFrom: { endpoint: '/v1/buyers?per_page=100', map: templateOption } },
      { name: 'company_name', label: 'Company', hint: 'Used when the lead is converted to a buyer.' },
      { name: 'contact_name', label: 'Contact person' },
      { name: 'phone', label: 'Phone' },
      { name: 'email', label: 'Email' },
      { name: 'sales_person_id', label: 'Sales person', type: 'select', optionsFrom: { endpoint: '/v1/sales-persons?per_page=100', map: (r: { id: number; name: string }) => ({ value: r.id, label: r.name }) } },
      { name: 'expected_value', label: 'Expected value', type: 'number' },
      { name: 'currency_id', label: 'Currency', type: 'select', optionsFrom: refOptions('currencies') },
      { name: 'expected_close_on', label: 'Expected close', type: 'date' },
      { name: 'notes', label: 'Notes', type: 'textarea' },
    ],
    panels: (row, can) => (
      <>
        <LeadStagePanel key={`${row.id}-${String(row.stage)}`} row={row} can={can} />
        <LeadItemsPanel id={row.id} canEdit={can('leads.update')} />
        <ActivitiesPanel owner="lead" id={row.id} can={can} />
      </>
    ),
  },
  {
    key: 'activities',
    path: '/activities',
    title: 'Activities',
    noun: 'Activity',
    endpoint: '/v1/activities',
    search: true,
    rowLabel: (r) => String(r.subject),
    filters: [
      { name: 'state', label: 'State', options: [{ value: 'open', label: 'Open' }, { value: 'overdue', label: 'Overdue' }, { value: 'done', label: 'Done' }] },
      { name: 'type', label: 'Type', options: activityTypes },
      { name: 'mine', label: 'Assigned to', options: [{ value: '1', label: 'Me' }] },
    ],
    columns: [
      { key: 'due_at', header: 'Due', sortable: true, render: (r) => new Date(String(r.due_at)).toLocaleString() },
      { key: 'type', header: 'Type', sortable: true },
      { key: 'subject', header: 'Subject', sortable: true },
      { key: 'with', header: 'For', render: (r) => String((r.lead as { title: string } | null)?.title ?? (r.buyer as { name: string } | null)?.name ?? '') },
      { key: 'sales_person', header: 'Assigned to', render: (r) => (r.sales_person as { name: string } | null)?.name ?? '' },
      { key: 'state', header: 'State', render: (r) => <span className={r.state === 'overdue' ? 'font-semibold text-danger' : ''}>{String(r.state)}</span> },
    ],
    fields: [
      { name: 'type', label: 'Type', type: 'select', required: true, initial: 'call', options: activityTypes },
      { name: 'subject', label: 'Subject', required: true },
      { name: 'due_at', label: 'Due', type: 'datetime', required: true },
      { name: 'lead_id', label: 'Lead', type: 'select', hint: 'A lead, a buyer or both.', optionsFrom: { endpoint: '/v1/leads?per_page=100', map: (r: { id: number; code: string; title: string }) => ({ value: r.id, label: `${r.code} ${r.title}` }) } },
      { name: 'buyer_id', label: 'Buyer', type: 'select', optionsFrom: { endpoint: '/v1/buyers?per_page=100', map: templateOption } },
      { name: 'sales_person_id', label: 'Assigned to', type: 'select', optionsFrom: { endpoint: '/v1/sales-persons?per_page=100', map: (r: { id: number; name: string }) => ({ value: r.id, label: r.name }) } },
      { name: 'outcome', label: 'Outcome', type: 'textarea' },
      { name: 'notes', label: 'Notes', type: 'textarea' },
    ],
    rowActions: [
      {
        label: 'Mark done',
        icon: 'check',
        permission: 'activities.update',
        show: (r) => r.state !== 'done',
        run: (r) => api.request('POST', `/v1/activities/${r.id}/done`),
        done: 'Marked done',
      },
    ],
  },
  {
    key: 'quotations',
    path: '/quotations',
    title: 'Quotations',
    noun: 'Quotation',
    endpoint: '/v1/quotations',
    search: true,
    csv: { export: true },
    openPath: (id) => `/quotations/${id}`,
    rowLabel: (r) => String(r.label),
    rowCanEdit: () => true,
    rowCanDelete: (r) => r.status === 'draft',
    filters: [
      { name: 'status', label: 'Status', options: status(['draft', 'sent', 'accepted', 'rejected', 'expired', 'cancelled']) },
      { name: 'current', label: 'Revisions', options: [{ value: '1', label: 'Newest only' }] },
      { name: 'expiring', label: 'Validity', options: [{ value: '1', label: 'Ending within 7 days' }] },
    ],
    columns: [
      { key: 'code', header: 'Quotation', sortable: true, render: (r) => String(r.label) },
      { key: 'buyer', header: 'Buyer', render: (r) => (r.buyer as { name: string } | null)?.name ?? '' },
      { key: 'quote_date', header: 'Date', sortable: true },
      { key: 'valid_until', header: 'Valid until', sortable: true },
      { key: 'total', header: 'Total', sortable: true, render: (r) => `${(r.currency as { code: string } | null)?.code ?? ''} ${Number(r.total).toLocaleString(undefined, { minimumFractionDigits: 2 })}` },
      { key: 'sales_person', header: 'Sales person', render: (r) => (r.sales_person as { name: string } | null)?.name ?? '' },
      { key: 'status', header: 'Status', sortable: true },
    ],
    fields: [{ name: 'code', label: 'Code' }],
  },
  {
    key: 'inspections',
    path: '/inspections',
    title: 'Inspections',
    noun: 'Inspection',
    endpoint: '/v1/inspections',
    search: true,
    attachments: 'inspection',
    rowLabel: (r) => String(r.code),
    rowCanDelete: (r) => r.status !== 'done',
    filters: [
      { name: 'status', label: 'Status', options: status(['planned', 'done', 'cancelled']) },
      { name: 'type', label: 'Type', options: inspectionTypes },
      { name: 'result', label: 'Result', options: inspectionResults },
      { name: 'upcoming', label: 'When', options: [{ value: '1', label: 'Coming up or overdue' }] },
    ],
    columns: [
      { key: 'code', header: 'Code', sortable: true },
      { key: 'type', header: 'Type', sortable: true, render: (r) => inspectionTypes.find((t) => t.value === r.type)?.label ?? String(r.type) },
      { key: 'buyer', header: 'Buyer', render: (r) => (r.buyer as { name: string } | null)?.name ?? '' },
      { key: 'quotation', header: 'Quotation', render: (r) => (r.quotation as { label: string } | null)?.label ?? '' },
      { key: 'scheduled_on', header: 'Scheduled', sortable: true },
      { key: 'status', header: 'Status', sortable: true },
      { key: 'result', header: 'Result', sortable: true, render: (r) => inspectionResults.find((x) => x.value === r.result)?.label ?? '' },
    ],
    fields: [
      { name: 'type', label: 'Type', type: 'select', required: true, initial: 'pre_shipment', options: inspectionTypes },
      { name: 'buyer_id', label: 'Buyer', type: 'select', required: true, optionsFrom: { endpoint: '/v1/buyers?per_page=100', map: templateOption } },
      { name: 'quotation_id', label: 'Quotation', type: 'select', optionsFrom: { endpoint: '/v1/quotations?per_page=100&current=1', map: (r: { id: number; label: string }) => ({ value: r.id, label: r.label }) } },
      { name: 'principal_id', label: 'Principal', type: 'select', optionsFrom: { endpoint: '/v1/principals?per_page=100', map: templateOption } },
      { name: 'scheduled_on', label: 'Scheduled on', type: 'date', required: true },
      { name: 'inspector_name', label: 'Inspector' },
      { name: 'location', label: 'Location' },
      { name: 'notes', label: 'Notes', type: 'textarea' },
    ],
    panels: (row, can) => <InspectionPanel key={`${row.id}-${String(row.status)}`} id={row.id} can={can} />,
  },
  {
    key: 'approval_rules',
    path: '/approval-rules',
    title: 'Approval rules',
    noun: 'Approval rule',
    endpoint: '/v1/approval-rules',
    search: true,
    rowLabel: (r) => String(r.name),
    filters: [
      { name: 'trigger', label: 'Trigger', options: approvalTriggers },
      { name: 'active', label: 'Active', options: [{ value: '1', label: 'Active' }, { value: '0', label: 'Off' }] },
    ],
    columns: [
      { key: 'name', header: 'Name', sortable: true },
      { key: 'trigger', header: 'Holds a quotation when', sortable: true, render: (r) => String(r.trigger_label) },
      { key: 'threshold', header: 'Threshold', sortable: true, render: (r) => Number(r.threshold).toLocaleString() },
      { key: 'active', header: 'Active', sortable: true, render: (r) => (r.active ? 'Yes' : 'No') },
    ],
    fields: [
      { name: 'name', label: 'Name', required: true },
      { name: 'document_type', label: 'Applies to', type: 'select', required: true, initial: 'quotation', options: [{ value: 'quotation', label: 'Quotation' }] },
      { name: 'trigger', label: 'Holds it when', type: 'select', required: true, initial: 'discount_percent_over', options: approvalTriggers },
      { name: 'threshold', label: 'Threshold', type: 'number', required: true, hint: 'A percentage for discount and margin; an amount in the base currency for the total.' },
      { name: 'active', label: 'Active', type: 'checkbox', initial: true },
    ],
  },
  {
    key: 'orders',
    path: '/orders',
    title: 'Orders',
    noun: 'Order',
    endpoint: '/v1/orders',
    search: true,
    csv: { export: true },
    openPath: (id) => `/orders/${id}`,
    rowLabel: (r) => String(r.code),
    rowCanDelete: (r) => r.status === 'draft',
    filters: [{ name: 'status', label: 'Status', options: status(['draft', 'confirmed', 'in_progress', 'completed', 'cancelled']) }],
    columns: [
      { key: 'code', header: 'Order', sortable: true },
      { key: 'buyer', header: 'Buyer', render: (r) => (r.buyer as { name: string } | null)?.name ?? '' },
      { key: 'buyer_po_ref', header: "Buyer's PO" },
      { key: 'order_date', header: 'Date', sortable: true },
      { key: 'total', header: 'Total', sortable: true, render: (r) => `${(r.currency as { code: string } | null)?.code ?? ''} ${Number(r.total).toLocaleString(undefined, { minimumFractionDigits: 2 })}` },
      { key: 'sales_person', header: 'Sales person', render: (r) => (r.sales_person as { name: string } | null)?.name ?? '' },
      { key: 'status', header: 'Status', sortable: true, render: (r) => String(r.status).replace('_', ' ') },
    ],
    fields: [{ name: 'code', label: 'Code' }],
  },
  {
    key: 'proforma_invoices',
    path: '/proforma-invoices',
    title: 'Proforma invoices',
    noun: 'Proforma invoice',
    endpoint: '/v1/proforma-invoices',
    search: true,
    canCreate: false,
    canDelete: false,
    rowCanEdit: () => false,
    rowLabel: (r) => String(r.code),
    filters: [{ name: 'status', label: 'Status', options: status(['draft', 'issued', 'cancelled']) }],
    columns: [
      { key: 'code', header: 'Code', sortable: true },
      { key: 'order', header: 'Order', render: (r) => <OrderLink order={r.order as { id: number; code: string } | null} /> },
      { key: 'buyer', header: 'Buyer', render: (r) => (r.order as { buyer: string | null } | null)?.buyer ?? '' },
      { key: 'pi_date', header: 'Date', sortable: true },
      { key: 'total', header: 'Total', sortable: true, render: (r) => `${(r.currency as { code: string } | null)?.code ?? ''} ${Number(r.total).toLocaleString(undefined, { minimumFractionDigits: 2 })}` },
      { key: 'status', header: 'Status', sortable: true },
    ],
    fields: [{ name: 'code', label: 'Code' }],
  },
  {
    key: 'purchase_orders',
    path: '/purchase-orders',
    title: 'Purchase orders',
    noun: 'Purchase order',
    endpoint: '/v1/purchase-orders',
    search: true,
    canCreate: false,
    canDelete: false,
    rowCanEdit: () => false,
    rowLabel: (r) => String(r.code),
    filters: [{ name: 'status', label: 'Status', options: status(['draft', 'issued', 'acknowledged', 'cancelled']) }],
    columns: [
      { key: 'code', header: 'Code', sortable: true },
      { key: 'order', header: 'Order', render: (r) => <OrderLink order={r.order as { id: number; code: string } | null} /> },
      { key: 'principal', header: 'Principal', render: (r) => (r.principal as { name: string } | null)?.name ?? '' },
      { key: 'po_date', header: 'Date', sortable: true },
      { key: 'total', header: 'Total', sortable: true, render: (r) => `${(r.currency as { code: string } | null)?.code ?? ''} ${Number(r.total).toLocaleString(undefined, { minimumFractionDigits: 2 })}` },
      { key: 'status', header: 'Status', sortable: true },
    ],
    fields: [{ name: 'code', label: 'Code' }],
  },
  {
    key: 'letters_of_credit',
    path: '/letters-of-credit',
    title: 'Letters of credit',
    noun: 'Letter of credit',
    endpoint: '/v1/letters-of-credit',
    search: true,
    canCreate: false,
    canDelete: false,
    rowCanEdit: () => false,
    rowLabel: (r) => String(r.lc_number),
    filters: [
      { name: 'status', label: 'Status', options: status(['received', 'accepted', 'amendment_requested', 'amended', 'expired', 'closed']) },
      { name: 'expiring', label: 'Expiry', options: [{ value: '1', label: 'Within 14 days' }] },
    ],
    columns: [
      { key: 'lc_number', header: 'LC number', sortable: true },
      { key: 'order', header: 'Order', render: (r) => <OrderLink order={r.order as { id: number; code: string } | null} /> },
      { key: 'issuing_bank', header: 'Issuing bank' },
      { key: 'amount', header: 'Amount', sortable: true, render: (r) => `${(r.currency as { code: string } | null)?.code ?? ''} ${Number(r.amount).toLocaleString(undefined, { minimumFractionDigits: 2 })}` },
      { key: 'expiry_date', header: 'Expires', sortable: true },
      { key: 'latest_shipment_date', header: 'Ship by', sortable: true },
      { key: 'status', header: 'Status', sortable: true, render: (r) => String(r.status).replace('_', ' ') },
    ],
    fields: [{ name: 'lc_number', label: 'LC number' }],
  },
  {
    key: 'shipments',
    path: '/shipments',
    title: 'Shipments',
    noun: 'Shipment',
    endpoint: '/v1/shipments',
    search: true,
    canCreate: false,
    openPath: (id) => `/shipments/${id}`,
    rowLabel: (r) => String(r.code),
    rowCanDelete: (r) => r.status === 'planned' || r.status === 'cancelled',
    filters: [
      { name: 'status', label: 'Status', options: status(['planned', 'booked', 'shipped', 'arrived', 'delivered', 'cancelled']) },
      { name: 'mode', label: 'Mode', options: [{ value: 'sea', label: 'Sea' }, { value: 'air', label: 'Air' }, { value: 'road', label: 'Road' }, { value: 'courier', label: 'Courier' }] },
      { name: 'overdue', label: 'Timing', options: [{ value: '1', label: 'Overdue' }] },
    ],
    columns: [
      { key: 'code', header: 'Shipment', sortable: true },
      { key: 'order', header: 'Order', render: (r) => <OrderLink order={r.order as { id: number; code: string } | null} /> },
      { key: 'buyer', header: 'Buyer', render: (r) => (r.order as { buyer: string | null } | null)?.buyer ?? '' },
      { key: 'mode', header: 'Mode' },
      { key: 'bl_awb_number', header: 'B/L or AWB' },
      { key: 'etd', header: 'ETD', sortable: true },
      { key: 'eta', header: 'ETA', sortable: true, render: (r) => `${r.eta ?? ''}${r.overdue ? ' (overdue)' : ''}` },
      { key: 'status', header: 'Status', sortable: true },
    ],
    fields: [{ name: 'code', label: 'Code' }],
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
