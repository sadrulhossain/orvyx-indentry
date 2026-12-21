import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApprovalBanner, approvalAllowsSend, type ApprovalState } from './ApprovalBanner'

afterEach(cleanup)

const state = (over: Partial<ApprovalState> = {}): ApprovalState => ({ required: true, reasons: ['Discount over 10%'], state: 'none', ...over })

describe('approvalAllowsSend', () => {
  it('lets a quotation go when no rule applies or the latest request is approved and current', () => {
    expect(approvalAllowsSend(undefined)).toBe(true)
    expect(approvalAllowsSend(state({ required: false, reasons: [] }))).toBe(true)
    expect(approvalAllowsSend(state({ state: 'approved' }))).toBe(true)
  })

  it('holds it while a request is missing, waiting, refused or out of date', () => {
    for (const s of ['none', 'pending', 'rejected', 'stale'] as const) expect(approvalAllowsSend(state({ state: s }))).toBe(false)
  })
})

describe('ApprovalBanner', () => {
  it('shows nothing for a quotation that needs no approval, or is no longer a draft', () => {
    const { container, rerender } = render(<ApprovalBanner approval={state({ required: false })} status="draft" canRequest onRequest={() => {}} />)
    expect(container.innerHTML).toBe('')

    rerender(<ApprovalBanner approval={state()} status="sent" canRequest onRequest={() => {}} />)
    expect(container.innerHTML).toBe('')
  })

  it('asks for approval, and says why', () => {
    const ask = vi.fn()
    render(<ApprovalBanner approval={state()} status="draft" canRequest onRequest={ask} />)

    expect(screen.getByRole('status').textContent).toContain('needs approval before it can be sent (Discount over 10%)')
    fireEvent.click(screen.getByRole('button', { name: /request approval/i }))
    expect(ask).toHaveBeenCalledOnce()
  })

  it('shows the refusal note, and that a changed quotation needs asking again', () => {
    const { rerender } = render(<ApprovalBanner approval={state({ state: 'rejected', decision_note: 'Too deep' })} status="draft" canRequest onRequest={() => {}} />)
    expect(screen.getByRole('status').textContent).toContain('refused: Too deep')

    rerender(<ApprovalBanner approval={state({ state: 'stale' })} status="draft" canRequest onRequest={() => {}} />)
    expect(screen.getByRole('status').textContent).toContain('changed since')
    expect(screen.queryByRole('button', { name: /request approval/i })).not.toBeNull()
  })

  it('offers no button while waiting or once approved, or to someone who may not ask', () => {
    const { rerender } = render(<ApprovalBanner approval={state({ state: 'pending' })} status="draft" canRequest onRequest={() => {}} />)
    expect(screen.getByRole('status').textContent).toContain('Waiting for approval')
    expect(screen.queryByRole('button')).toBeNull()

    rerender(<ApprovalBanner approval={state({ state: 'approved' })} status="draft" canRequest onRequest={() => {}} />)
    expect(screen.getByRole('status').textContent).toContain('It can be sent')
    expect(screen.queryByRole('button')).toBeNull()

    rerender(<ApprovalBanner approval={state()} status="draft" canRequest={false} onRequest={() => {}} />)
    expect(screen.queryByRole('button')).toBeNull()
  })
})
