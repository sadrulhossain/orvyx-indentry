import type { Column } from './components/DataTable'
import type { CrudConfig, CrudField, Row } from './components/CrudPage'

/**
 * The master data lists (API: /v1/master/<list>, config/master_data.php). Every list is a CrudPage; the lists of one
 * module share its permission prefix (`master_data` or `currencies`) and one sub-navigation (MasterDataPage).
 */
type Module = 'master_data' | 'currencies'

const active: CrudField = { name: 'active', label: 'Active', type: 'checkbox', initial: true }
const yesNo = (v: unknown) => (v ? 'Yes' : 'No')
const activeColumn: Column<Row> = { key: 'active', header: 'Active', render: (r) => yesNo(r.active) }

/** A reference to another list, chosen from its rows (`?all=1` returns up to 1000 without paging). */
function ref(list: string, name: string, label: string, required = false, hint?: string): CrudField {
  return {
    name,
    label,
    type: 'select',
    required,
    hint,
    optionsFrom: { endpoint: `/v1/master/${list}?all=1`, map: (row: { id: number; label: string }) => ({ value: row.id, label: row.label }) },
  }
}

interface ListDef {
  list: string
  module: Module
  title: string
  noun: string
  columns: Column<Row>[]
  fields: CrudField[]
  /** CSV import columns (the export header; a reference is "<name>_code"). */
  csv: string[]
  search?: boolean
}

const code = (max: number, hint?: string): CrudField => ({ name: 'code', label: 'Code', required: true, hint: hint ?? `Up to ${max} characters, unique.` })
const nameField = (label = 'Name'): CrudField => ({ name: 'name', label, required: true })
const text = (key: string, header: string, sortable = true): Column<Row> => ({ key, header, sortable })

const defs: ListDef[] = [
  {
    list: 'item_categories', module: 'master_data', title: 'Item categories', noun: 'Category', csv: ['code', 'name', 'parent_code', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), { key: 'parent', header: 'Parent', render: (r) => (r.parent as { name: string } | null)?.name ?? '' }, activeColumn],
    fields: [code(30), nameField(), ref('item_categories', 'parent_id', 'Parent category', false, 'Leave empty for a top-level category.'), active],
  },
  {
    list: 'buyer_categories', module: 'master_data', title: 'Buyer categories', noun: 'Buyer category', csv: ['code', 'name', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), activeColumn],
    fields: [code(30), nameField(), active],
  },
  {
    list: 'packing_types', module: 'master_data', title: 'Packing types', noun: 'Packing type', csv: ['code', 'name', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), activeColumn],
    fields: [code(30), nameField(), active],
  },
  {
    list: 'hazard_classes', module: 'master_data', title: 'Hazard classes', noun: 'Hazard class', csv: ['code', 'name', 'description', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), activeColumn],
    fields: [code(30, 'For example the UN class number.'), nameField(), { name: 'description', label: 'Description', type: 'textarea' }, active],
  },
  {
    list: 'warranty_periods', module: 'master_data', title: 'Warranty periods', noun: 'Warranty period', csv: ['name', 'months', 'active'],
    columns: [text('name', 'Name'), text('months', 'Months'), activeColumn],
    fields: [nameField(), { name: 'months', label: 'Months', type: 'number', required: true, hint: '0 to 120.' }, active],
  },
  {
    list: 'units', module: 'master_data', title: 'Units', noun: 'Unit', csv: ['code', 'name', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), activeColumn],
    fields: [code(20, 'Only kg, tonne and litre convert into each other; the rest are counted as they are.'), nameField(), active],
  },
  {
    list: 'countries', module: 'master_data', title: 'Countries', noun: 'Country', csv: ['code', 'name', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), activeColumn],
    fields: [{ ...code(2), hint: 'Two capital letters (ISO 3166), for example BD.' }, nameField(), active],
  },
  {
    list: 'ports', module: 'master_data', title: 'Ports', noun: 'Port', csv: ['code', 'name', 'country_code', 'mode', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), { key: 'country', header: 'Country', render: (r) => (r.country as { name: string } | null)?.name ?? '' }, text('mode', 'Mode'), activeColumn],
    fields: [code(10), nameField(), ref('countries', 'country_id', 'Country', true), { name: 'mode', label: 'Mode', type: 'select', initial: 'sea', options: [{ value: 'sea', label: 'Sea' }, { value: 'air', label: 'Air' }, { value: 'land', label: 'Land' }] }, active],
  },
  {
    list: 'payment_terms', module: 'master_data', title: 'Payment terms', noun: 'Payment term', csv: ['code', 'name', 'days', 'description', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), text('days', 'Days'), activeColumn],
    fields: [code(30), nameField(), { name: 'days', label: 'Days', type: 'number', hint: 'Credit days; 0 for payment in advance or at sight.' }, { name: 'description', label: 'Description', type: 'textarea' }, active],
  },
  {
    list: 'shipping_terms', module: 'master_data', title: 'Shipping terms', noun: 'Shipping term', csv: ['code', 'name', 'description', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), activeColumn],
    fields: [code(10, 'For example FOB or CIF.'), nameField(), { name: 'description', label: 'Description', type: 'textarea' }, active],
  },
  {
    list: 'banks', module: 'master_data', title: 'Banks', noun: 'Bank', csv: ['code', 'name', 'swift', 'country_code', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), text('swift', 'SWIFT'), { key: 'country', header: 'Country', render: (r) => (r.country as { name: string } | null)?.name ?? '' }, activeColumn],
    fields: [code(30), nameField(), { name: 'swift', label: 'SWIFT code' }, ref('countries', 'country_id', 'Country'), active],
  },
  {
    list: 'hs_codes', module: 'master_data', title: 'HS codes', noun: 'HS code', csv: ['code', 'description', 'active'],
    columns: [text('code', 'Code'), text('description', 'Description'), activeColumn],
    fields: [{ ...code(15), hint: 'Digits and dots, for example 8445 or 8445.11.' }, { name: 'description', label: 'Description', required: true }, active],
  },
  {
    list: 'currencies', module: 'currencies', title: 'Currencies', noun: 'Currency', csv: ['code', 'name', 'symbol', 'decimals', 'active'],
    columns: [text('code', 'Code'), text('name', 'Name'), text('symbol', 'Symbol', false), text('decimals', 'Decimals', false), activeColumn],
    fields: [{ ...code(3), hint: 'Three capital letters, for example USD.' }, nameField(), { name: 'symbol', label: 'Symbol' }, { name: 'decimals', label: 'Decimals', type: 'number', initial: 2, hint: 'Shown after the point, 0 to 4.' }, active],
  },
  {
    list: 'exchange_rates', module: 'currencies', title: 'Exchange rates', noun: 'Exchange rate', csv: ['rate_date', 'from_currency_code', 'to_currency_code', 'rate'], search: false,
    columns: [
      text('rate_date', 'Date'),
      { key: 'from_currency', header: 'From', render: (r) => (r.from_currency as { code: string } | null)?.code ?? '' },
      { key: 'to_currency', header: 'To', render: (r) => (r.to_currency as { code: string } | null)?.code ?? '' },
      text('rate', 'Rate', false),
    ],
    fields: [
      { name: 'rate_date', label: 'Date', type: 'date', required: true },
      ref('currencies', 'from_currency_id', 'From currency', true),
      ref('currencies', 'to_currency_id', 'To currency', true),
      { name: 'rate', label: 'Rate', required: true, hint: 'Units of the "to" currency for one unit of the "from" currency. Entered by hand; no outside service is used.' },
    ],
  },
]

export const masterData: CrudConfig[] = defs.map((d) => ({
  key: d.module,
  slug: d.list,
  path: d.module === 'currencies' ? `/currencies/${d.list}` : `/master-data/${d.list}`,
  title: d.title,
  noun: d.noun,
  endpoint: `/v1/master/${d.list}`,
  columns: d.columns,
  fields: d.fields,
  search: d.search ?? true,
  csv: { export: true, import: d.csv },
  rowLabel: (r) => String(r.label ?? r.id),
}))

/** Where a module's menu entry lands. */
export const masterDataHome: Record<Module, string> = { master_data: '/master-data/item_categories', currencies: '/currencies/currencies' }
