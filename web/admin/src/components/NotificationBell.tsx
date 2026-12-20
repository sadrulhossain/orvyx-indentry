import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { Icon } from './Icon'

interface Notice {
  id: string
  subject: string
  body: string
  url: string | null
  read_at: string | null
  created_at: string
}

/** The header bell: own notifications, checked once a minute. */
export function NotificationBell() {
  const userId = useAuth((s) => s.user?.id)
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const ref = useRef<HTMLDivElement>(null)
  const key = ['notifications', userId]
  const list = useQuery({
    queryKey: key,
    refetchInterval: 60_000,
    queryFn: async () => (await api.request('GET', '/v1/me/notifications')) as { data: Notice[]; unread: number },
  })
  const unread = list.data?.unread ?? 0

  useEffect(() => {
    if (!open) return
    const close = (e: MouseEvent | KeyboardEvent) => {
      if (e instanceof KeyboardEvent ? e.key === 'Escape' : !ref.current?.contains(e.target as Node)) setOpen(false)
    }
    document.addEventListener('mousedown', close)
    document.addEventListener('keydown', close)

    return () => {
      document.removeEventListener('mousedown', close)
      document.removeEventListener('keydown', close)
    }
  }, [open])

  async function mark(path: string) {
    await api.request('POST', path).catch(() => undefined)
    await queryClient.invalidateQueries({ queryKey: key })
  }

  return (
    <div ref={ref} className="relative">
      <button type="button" className="btn btn-ghost relative size-9 !p-0" aria-haspopup="true" aria-expanded={open} aria-label={unread ? `Notifications, ${unread} unread` : 'Notifications'} onClick={() => setOpen((v) => !v)}>
        <Icon name="bell" className="size-5" />
        {unread > 0 && <span className="absolute -top-0.5 -right-0.5 min-w-4 rounded-full bg-danger-solid px-1 text-[10px] leading-4 font-semibold text-white">{unread > 99 ? '99+' : unread}</span>}
      </button>
      {open && (
        <div className="card absolute right-0 z-30 mt-2 max-h-96 w-80 max-w-[calc(100vw-2rem)] overflow-y-auto p-1 shadow-lg">
          <div className="flex items-center justify-between border-b border-line px-3 py-2">
            <p className="font-semibold">Notifications</p>
            {unread > 0 && (
              <button type="button" className="text-sm text-link underline" onClick={() => void mark('/v1/me/notifications/read-all')}>
                Mark all read
              </button>
            )}
          </div>
          {list.data?.data.length === 0 && <p className="px-3 py-3 text-sm text-ink-muted">Nothing yet.</p>}
          <ul>
            {list.data?.data.map((n) => (
              <li key={n.id}>
                <button
                  type="button"
                  className={`w-full rounded-lg px-3 py-2 text-left hover:bg-primary-50 ${n.read_at ? 'text-ink-muted' : ''}`}
                  onClick={() => {
                    if (!n.read_at) void mark(`/v1/me/notifications/${n.id}/read`)
                    // Only paths inside this app are followed.
                    if (n.url?.startsWith('/') && !n.url.startsWith('//')) {
                      setOpen(false)
                      void navigate(n.url)
                    }
                  }}
                >
                  <span className={`block ${n.read_at ? '' : 'font-semibold'}`}>{n.subject}</span>
                  <span className="block text-sm">{n.body}</span>
                  <span className="block text-xs text-ink-muted">{new Date(n.created_at).toLocaleString()}</span>
                </button>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  )
}
