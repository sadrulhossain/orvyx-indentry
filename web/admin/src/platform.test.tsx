import { describe, expect, it } from 'vitest'
import { ApiError } from '@indentry/api-client'
import { activityText } from './components/ActivityFeed'
import { fileSize } from './components/AttachmentPanel'
import { importFailure } from './components/CsvImport'
import { nextSort } from './components/DataTable'
import { queryString } from './lib/download'

describe('platform helpers', () => {
  it('cycles a column through ascending, descending and off', () => {
    expect(nextSort('', 'name')).toBe('name')
    expect(nextSort('name', 'name')).toBe('-name')
    expect(nextSort('-name', 'name')).toBe('')
    expect(nextSort('-name', 'email')).toBe('email')
  })

  it('builds a query from filled-in values only', () => {
    expect(queryString({ search: 'a b', status: '', page: 2 })).toBe('?search=a+b&page=2')
    expect(queryString({})).toBe('')
  })

  it('reports import row errors, or the file message', () => {
    const rows = [{ line: 2, column: 'email', message: 'Bad' }]
    expect(importFailure(new ApiError(422, 'http_error', 'x', undefined, { data: { imported: 0, errors: rows } })).errors).toEqual(rows)
    expect(importFailure(new ApiError(422, 'validation_failed', 'x', { file: ['Missing columns: email.'] })).message).toBe('Missing columns: email.')
  })

  it('describes activity and file sizes', () => {
    expect(activityText({ user: null, event: 'roles_changed', auditable_type: 'NotificationTemplate', auditable: 'x' })).toBe('System roles changed notification template x')
    expect(fileSize(10)).toBe('1 KB')
    expect(fileSize(3 * 1024 * 1024)).toBe('3.0 MB')
  })
})
