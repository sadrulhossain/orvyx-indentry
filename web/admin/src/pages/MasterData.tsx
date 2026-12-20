import { NavLink } from 'react-router'
import { useAuth } from '../auth/store'
import { CrudPage, type CrudConfig } from '../components/CrudPage'
import { masterData } from '../masterData'

/** One master data list with the sub-navigation of its module (the lists share one menu entry). */
export function MasterDataPage({ config }: { config: CrudConfig }) {
  const can = useAuth((s) => s.can)
  const siblings = masterData.filter((c) => c.key === config.key)

  return (
    <div className="space-y-4">
      {can(`${config.key}.view`) && (
        <nav aria-label={config.key === 'currencies' ? 'Currencies' : 'Master data'} className="flex flex-wrap gap-1 border-b border-line">
          {siblings.map((c) => (
            <NavLink
              key={c.path}
              to={c.path}
              className={({ isActive }) => `-mb-px border-b-2 px-3 py-2 ${isActive ? 'border-primary-600 font-semibold text-primary-700' : 'border-transparent text-ink-muted hover:text-ink'}`}
            >
              {c.title}
            </NavLink>
          ))}
        </nav>
      )}
      <CrudPage key={config.path} config={config} />
    </div>
  )
}
