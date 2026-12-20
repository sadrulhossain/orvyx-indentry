import { ApiError } from '@indentry/api-client'
import { getValidToken } from '../auth/oauth'
import { config } from './config'

/** `?a=1&b=2` from the filled-in values only. */
export function queryString(query: Record<string, unknown>): string {
  const search = new URLSearchParams()
  for (const [key, value] of Object.entries(query)) {
    if (value !== undefined && value !== null && value !== '') search.set(key, String(value))
  }

  return search.size ? `?${search}` : ''
}

/** Saves an authenticated API file (export, attachment). A plain link cannot carry the bearer token. */
export async function downloadFile(path: string, filename: string, query: Record<string, unknown> = {}): Promise<void> {
  const token = await getValidToken()
  const response = await fetch(config.apiBase().replace(/\/+$/, '') + path + queryString(query), {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  })
  if (!response.ok) throw new ApiError(response.status, 'http_error', response.statusText)

  const url = URL.createObjectURL(await response.blob())
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  URL.revokeObjectURL(url)
}
