import type { FieldType } from './components/FormField'

export interface SettingsField {
  /** Dot path into the settings object: `phone`, `social_links.x`, `hours.mon.open`. */
  name: string
  label: string
  type?: Extract<FieldType, 'text' | 'textarea' | 'checkbox' | 'select'>
  options?: { value: string; label: string }[]
  /** Renders `name` and `name_2nd` (top-level text fields only). */
  bilingual?: boolean
  required?: boolean
  hint?: string
}

/** An uploaded image kept by its own endpoint (`POST|DELETE /v1/settings/<name>`), not by the PATCH form. */
export interface SettingsImage {
  name: string
  /** Tailwind size classes for the preview of the current image. */
  preview?: string
  label: string
  hint: string
  /** Also accept an .ico file. */
  ico?: boolean
}

export interface SettingsTab {
  id: string
  label: string
  fields: SettingsField[]
  images?: SettingsImage[]
  /** A repeating group stored as a list of objects (for example bank accounts), edited as add / remove rows. */
  list?: SettingsList
}

export interface SettingsList {
  name: string
  itemLabel: string
  max: number
  fields: SettingsField[]
}

/** The singleton screen: one record, one form, fields grouped into tabs. Edit-only, gated by settings.view / settings.update. */
export interface SingletonConfig {
  key: string
  path: string
  title: string
  endpoint: string
  tabs: SettingsTab[]
}

const DATE_FORMATS = [
  { value: 'd/m/Y', label: '31/12/2026' },
  { value: 'd-m-Y', label: '31-12-2026' },
  { value: 'Y-m-d', label: '2026-12-31' },
  { value: 'm/d/Y', label: '12/31/2026' },
  { value: 'd M Y', label: '31 Dec 2026' },
]

export const settings: SingletonConfig = {
  key: 'settings',
  path: '/settings',
  title: 'Settings',
  endpoint: '/v1/settings',
  tabs: [
    {
      id: 'general',
      label: 'Company',
      images: [
        { name: 'logo', preview: 'max-h-24', label: 'Company logo', hint: 'Shown in this admin and in the header of printed documents. JPEG, PNG or WebP; a wide transparent PNG works best. Until you upload one, the built-in logo is shown.' },
        { name: 'favicon', preview: 'size-16', label: 'Favicon', hint: 'The small icon in the browser tab. An .ico or a square PNG (at least 64 x 64 px). Until you upload one, the built-in icon is shown.', ico: true },
      ],
      fields: [
        { name: 'company_name', label: 'Company name', required: true },
        { name: 'address', label: 'Address', type: 'textarea' },
        { name: 'phone', label: 'Phone' },
        { name: 'email', label: 'Email' },
        { name: 'website', label: 'Website', hint: 'Full URL, https://...' },
      ],
    },
    {
      id: 'regional',
      label: 'Currency and language',
      fields: [
        { name: 'base_currency', label: 'Base currency code', required: true, hint: 'Three capital letters, for example USD, EUR or BDT. Every document saves the rate to this currency.' },
        { name: 'currency_symbol', label: 'Currency symbol', hint: 'Shown before amounts, for example $ or ৳.' },
        {
          name: 'date_format',
          label: 'Date format',
          type: 'select',
          required: true,
          options: DATE_FORMATS,
        },
        { name: 'second_language', label: 'Show the second language', type: 'checkbox', hint: 'Only available when this installation has a second language configured.' },
      ],
    },
    {
      id: 'documents',
      label: 'Document text',
      fields: [
        { name: 'doc_header', label: 'Document header', type: 'textarea', hint: 'Printed under the logo on quotations, invoices and statements. Usually the legal name and address.' },
        { name: 'doc_footer', label: 'Document footer', type: 'textarea', hint: 'Printed at the bottom of every document, for example payment notes or registration numbers.' },
      ],
    },
    {
      id: 'banks',
      label: 'Bank accounts',
      fields: [],
      list: {
        name: 'bank_accounts',
        itemLabel: 'Bank account',
        max: 20,
        fields: [
          { name: 'bank', label: 'Bank', required: true },
          { name: 'branch', label: 'Branch' },
          { name: 'account_name', label: 'Account name', required: true },
          { name: 'account_number', label: 'Account number', required: true },
          { name: 'swift', label: 'SWIFT code' },
          { name: 'currency', label: 'Currency', hint: 'Three capital letters.' },
        ],
      },
    },
  ],
}

/** The API keys the form owns (the top-level part of each field path). */
export function settingsKeys(config: SingletonConfig): string[] {
  const keys = [
    ...config.tabs.flatMap((tab) => tab.fields).flatMap((f) => [f.name.split('.')[0]!, ...(f.bilingual ? [`${f.name}_2nd`] : [])]),
    ...config.tabs.flatMap((tab) => (tab.list ? [tab.list.name] : [])),
  ]

  return [...new Set(keys)]
}
