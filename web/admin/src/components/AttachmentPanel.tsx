import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { ApiError } from '@indentry/api-client'
import { api } from '../api'
import { downloadFile } from '../lib/download'
import { uploadFile } from '../lib/upload'
import { IconButton } from './IconButton'
import { toast } from './Toast'

interface Attachment {
  id: number
  name: string
  size: number
}

export function fileSize(bytes: number): string {
  return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

/** The files of one record (`type` is a key of the API's config/attachments.php). */
export function AttachmentPanel({ type, id, canEdit }: { type: string; id: number; canEdit: boolean }) {
  const queryClient = useQueryClient()
  const [progress, setProgress] = useState<number | null>(null)
  const key = ['attachments', type, id]
  const files = useQuery({
    queryKey: key,
    queryFn: async () => ((await api.request('GET', `/v1/attachments/${type}/${id}`)) as { data: Attachment[] }).data,
  })
  const refresh = () => queryClient.invalidateQueries({ queryKey: key })

  async function add(file: File) {
    setProgress(0)
    try {
      await uploadFile(`/v1/attachments/${type}/${id}`, file, setProgress, { field: 'file' })
      await refresh()
    } catch (error) {
      toast.error(error instanceof ApiError ? (error.details?.file?.[0] ?? error.message) : 'Upload failed')
    } finally {
      setProgress(null)
    }
  }

  async function remove(attachment: Attachment) {
    if (!window.confirm(`Delete "${attachment.name}"?`)) return
    try {
      await api.request('DELETE', `/v1/attachments/${attachment.id}`)
      await refresh()
    } catch {
      toast.error('Could not delete the file')
    }
  }

  return (
    <fieldset className="space-y-2">
      <legend className="font-semibold">Files</legend>
      {files.isError && <p className="text-danger">Could not load the files.</p>}
      {files.data?.length === 0 && <p className="text-sm text-ink-muted">No files yet.</p>}
      <ul>
        {files.data?.map((a) => (
          <li key={a.id} className="flex items-center gap-2">
            <span className="min-w-0 flex-1 truncate">{a.name}</span>
            <span className="text-sm text-ink-muted">{fileSize(a.size)}</span>
            <IconButton type="button" variant="row" icon="download" label={`Download ${a.name}`} onClick={() => void downloadFile(`/v1/attachments/${a.id}`, a.name).catch(() => toast.error('Download failed'))} />
            {canEdit && <IconButton type="button" variant="row-danger" icon="trash" label={`Delete ${a.name}`} onClick={() => void remove(a)} />}
          </li>
        ))}
      </ul>
      {canEdit && (
        <input
          type="file"
          aria-label="Add a file"
          disabled={progress !== null}
          onChange={(e) => {
            const file = e.target.files?.[0]
            e.target.value = ''
            if (file) void add(file)
          }}
        />
      )}
      {progress !== null && <progress className="w-full" max={1} value={progress} />}
    </fieldset>
  )
}
