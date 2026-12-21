import { IconButton } from './IconButton'

export interface ApprovalState {
  required: boolean
  reasons: string[]
  state: 'none' | 'pending' | 'approved' | 'rejected' | 'stale'
  request_id?: number | null
  decision_note?: string | null
}

/** A draft that trips a rule may be sent only once the latest request is approved and the quotation is unchanged since. */
export function approvalAllowsSend(approval: ApprovalState | undefined): boolean {
  return !approval?.required || approval.state === 'approved'
}

/** Says where a draft quotation stands with its approval, and offers "Request approval" when it can be asked for. */
export function ApprovalBanner({ approval, status, canRequest, busy, onRequest }: { approval: ApprovalState | undefined; status: string; canRequest: boolean; busy?: boolean; onRequest: () => void }) {
  if (status !== 'draft' || !approval?.required) return null

  const why = approval.reasons.join(', ')
  const askable = approval.state === 'none' || approval.state === 'rejected' || approval.state === 'stale'
  const tone = approval.state === 'approved' ? 'border-success text-success' : approval.state === 'pending' ? 'border-line text-ink' : 'border-danger text-danger'
  const text = {
    none: `This quotation needs approval before it can be sent (${why}).`,
    pending: `Waiting for approval (${why}).`,
    approved: `Approved (${why}). It can be sent.`,
    rejected: `Approval was refused${approval.decision_note ? `: ${approval.decision_note}` : ''}. Change the quotation or ask again.`,
    stale: `It was approved, but the quotation changed since. Ask for approval again (${why}).`,
  }[approval.state]

  return (
    <div role="status" className={`card flex flex-wrap items-center justify-between gap-2 border-l-4 p-3 ${tone}`}>
      <p>{text}</p>
      {askable && canRequest && <IconButton showText type="button" variant="secondary" icon="check" label="Request approval" disabled={busy} onClick={onRequest} />}
    </div>
  )
}
