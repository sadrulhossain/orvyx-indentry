import { cleanup, render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it } from 'vitest'
import { BarChart, niceMax } from './components/BarChart'
import { qrPath } from './components/QrCode'

describe('charts and QR codes', () => {
  afterEach(cleanup)

  it('rounds the axis up to 1, 2 or 5 times a power of ten', () => {
    expect([0, 1, 3, 7, 12, 100, 101].map(niceMax)).toEqual([1, 1, 5, 10, 20, 100, 200])
  })

  it('names every mark and gives the numbers as a table', () => {
    render(<BarChart title="Stock" variant="bars" data={[{ label: 'Fabric', value: 12 }, { label: 'Trims', value: 3 }]} />)
    expect(screen.getByLabelText('Fabric: 12')).toBeTruthy()
    expect(screen.getByRole('table').textContent).toContain('Trims3')
  })

  it('says so when there is nothing to draw', () => {
    render(<BarChart title="Stock" data={[{ label: 'Fabric', value: 0 }]} />)
    expect(screen.getByText('No data for this period.')).toBeTruthy()
  })

  it('builds a square code with a quiet zone, from any script', () => {
    const short = qrPath('LOT:1')
    expect(short.size).toBe(21 + 8)
    expect(short.path.startsWith('M4 4h1v1h-1z')).toBe(true)
    expect(qrPath('কাপড়'.repeat(10)).size).toBeGreaterThan(short.size)
  })
})
