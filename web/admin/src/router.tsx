import type { ComponentType } from 'react'
import { Navigate, createBrowserRouter } from 'react-router'
import { RequireAuth, RequirePermission } from './auth/guards'
import { CrudFormPage, CrudPage, type CrudConfig } from './components/CrudPage'
import { AppShell } from './layout/AppShell'
import { masterDataHome } from './masterData'
import { modules } from './modules'
import { AuditLogPage } from './pages/AuditLog'
import { CalendarPage } from './pages/Calendar'
import { ApprovalsPage } from './pages/Approvals'
import { OrderEditorPage } from './pages/OrderEditor'
import { ShipmentEditorPage } from './pages/ShipmentEditor'
import { CommissionInvoicePage } from './pages/CommissionInvoice'
import { LedgersPage } from './pages/Ledgers'
import { ReportsHome, ReportsPage, reports } from './pages/Reports'
import { QuotationEditorPage } from './pages/QuotationEditor'
import { PipelinePage } from './pages/Pipeline'
import { MasterDataPage } from './pages/MasterData'
import { Callback, SignedOut } from './pages/auth'
import { Home } from './pages/Home'
import { NotFound } from './pages/errors'
import { ProfilePage } from './pages/Profile'
import { SettingsPage } from './pages/Settings'
import { settings } from './settingsConfig'
import { Showcase } from './showcase'

/** Modules that need more than the plain page; everything else renders CrudPage directly. */
const pages: Record<string, ComponentType<{ config: CrudConfig }>> = { master_data: MasterDataPage, currencies: MasterDataPage }

export const router = createBrowserRouter([
  // Public: the OAuth redirect target, the post-logout page and the theme showcase.
  { path: '/auth/callback', element: <Callback /> },
  { path: '/signed-out', element: <SignedOut /> },
  { path: '/showcase', element: <Showcase /> },

  // Everything else needs a session; each page also needs its permission (403 otherwise).
  {
    element: (
      <RequireAuth>
        <AppShell />
      </RequireAuth>
    ),
    children: [
      {
        index: true,
        element: <Home />,
      },
      ...modules.flatMap((config) => {
        const Page = pages[config.key] ?? CrudPage
        const path = config.path.slice(1)
        const list = {
          path,
          element: (
            <RequirePermission permission={`${config.key}.view`}>
              <Page config={config} />
            </RequirePermission>
          ),
        }
        // Records with their own page (openPath) and lists without a form need no generated form pages.
        if (config.openPath || config.fields.length === 0) return [list]

        const form = (suffix: string, permission: string) => ({
          path: `${path}/${suffix}`,
          element: (
            <RequirePermission permission={permission}>
              <CrudFormPage key={`${config.path}/${suffix}`} config={config} />
            </RequirePermission>
          ),
        })

        return [list, ...(config.canCreate === false ? [] : [form('new', `${config.key}.create`)]), form(':id/edit', `${config.key}.update`)]
      }),
      {
        path: settings.path.slice(1),
        element: (
          <RequirePermission permission={`${settings.key}.view`}>
            <SettingsPage config={settings} />
          </RequirePermission>
        ),
      },
      // The menu entries land on the first list of the module.
      { path: 'master-data', element: <Navigate to={masterDataHome.master_data} replace /> },
      { path: 'currencies', element: <Navigate to={masterDataHome.currencies} replace /> },
      {
        path: 'approvals',
        element: (
          <RequirePermission permission="approvals.view">
            <ApprovalsPage />
          </RequirePermission>
        ),
      },
      {
        path: 'commission-invoices/:id',
        element: (
          <RequirePermission permission="commission_invoices.view">
            <CommissionInvoicePage />
          </RequirePermission>
        ),
      },
      { path: 'reports', element: <ReportsHome /> },
      ...reports.map((r) => ({
        path: `reports/${r.key}`,
        element: (
          <RequirePermission permission={r.permission}>
            <ReportsPage key={r.key} report={r} />
          </RequirePermission>
        ),
      })),
      {
        path: 'ledgers',
        element: (
          <RequirePermission permission="ledgers.view">
            <LedgersPage />
          </RequirePermission>
        ),
      },
      {
        path: 'shipments/:id',
        element: (
          <RequirePermission permission="shipments.view">
            <ShipmentEditorPage />
          </RequirePermission>
        ),
      },
      {
        path: 'orders/:id',
        element: (
          <RequirePermission permission="orders.view">
            <OrderEditorPage />
          </RequirePermission>
        ),
      },
      {
        path: 'quotations/:id',
        element: (
          <RequirePermission permission="quotations.view">
            <QuotationEditorPage />
          </RequirePermission>
        ),
      },
      {
        path: 'pipeline',
        element: (
          <RequirePermission permission="leads.view">
            <PipelinePage />
          </RequirePermission>
        ),
      },
      {
        path: 'calendar',
        element: (
          <RequirePermission permission="calendar.view">
            <CalendarPage />
          </RequirePermission>
        ),
      },
      {
        path: 'audit-log',
        element: (
          <RequirePermission permission="audit.view">
            <AuditLogPage />
          </RequirePermission>
        ),
      },
      // Own profile: any signed-in user, no permission.
      { path: 'profile', element: <ProfilePage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])
