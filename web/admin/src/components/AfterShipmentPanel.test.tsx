import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, render, screen, waitFor } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { AfterShipmentPanel } from './AfterShipmentPanel'

const request = vi.fn(async (_m: string, path: string) => {
  if (path.startsWith('/v1/serial-records')) return { data: [{ id: 1, shipment_line_id: 5, serial_number: 'SN-100', installation_status: 'installed', installed_on: '2026-12-01', site: 'Unit 1', warranty_ends_on: '2027-12-01', warranty_status: 'active' }] }
  return { data: [] }
})
vi.mock('../api', () => ({ api: { request: (...a: [string, string]) => request(...a) } }))
afterEach(() => {
  cleanup()
  request.mockClear()
})

const lines = [{ id: 5, description: 'Spinning machine', qty: '2.000' }]
const renderPanel = (status: string, can: (p: string) => boolean = () => true) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <AfterShipmentPanel shipmentId={9} status={status} lines={lines} can={can} />
    </QueryClientProvider>,
  )

describe('AfterShipmentPanel', () => {
  it('shows nothing until the shipment is booked', () => {
    const { container } = renderPanel('planned')

    expect(container.textContent).toBe('')
    expect(request).not.toHaveBeenCalled()
  })

  it('lists the serial numbers with installation and warranty, and offers adding them', async () => {
    renderPanel('delivered')

    await waitFor(() => expect(screen.getAllByText('SN-100')[0]).toBeTruthy())
    expect(screen.getByText(/installed on 2026-12-01, Unit 1/)).toBeTruthy()
    expect(screen.getByText(/until 2027-12-01 \(active\)/)).toBeTruthy()
    expect(screen.getByRole('button', { name: /Add serial number/ })).toBeTruthy()
    expect(request).toHaveBeenCalledWith('GET', '/v1/serial-records?shipment_id=9&per_page=100')
  })

  it('keeps the add forms and the sections out of reach without permission', async () => {
    renderPanel('booked', (p) => p === 'serial_records.view')

    await waitFor(() => expect(screen.getAllByText('SN-100')[0]).toBeTruthy())
    expect(screen.queryByRole('button', { name: /Add serial number/ })).toBeNull()
    expect(screen.queryByText('Batches')).toBeNull()
  })
})
