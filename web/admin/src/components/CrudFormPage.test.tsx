import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { CrudFormPage, type CrudConfig } from './CrudPage'

vi.mock('../api', () => ({ api: { request: vi.fn() } }))

const config: CrudConfig = {
  key: 'things',
  path: '/things',
  title: 'Things',
  noun: 'Thing',
  endpoint: '/v1/things',
  columns: [],
  fields: [{ name: 'name', label: 'Name', required: true }],
}

afterEach(cleanup)

describe('CrudFormPage', () => {
  it('loads the record on its own page, saves it and returns to the list', async () => {
    useAuth.getState().setUser({ id: 1, name: 'A', email: 'a@x.test', is_superadmin: false, roles: [], permissions: ['things.update'] })
    vi.mocked(api.request).mockResolvedValue({ data: { id: 7, name: 'Old' } } as never)
    render(
      <QueryClientProvider client={new QueryClient()}>
        <MemoryRouter initialEntries={['/things/7/edit']}>
          <Routes>
            <Route path="/things" element={<p>the list</p>} />
            <Route path="/things/:id/edit" element={<CrudFormPage config={config} />} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>,
    )

    const name = await screen.findByDisplayValue('Old')
    expect(screen.queryByRole('dialog')).toBeNull()
    fireEvent.change(name, { target: { value: 'New' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))

    await waitFor(() => expect(screen.getByText('the list')).toBeTruthy())
    expect(api.request).toHaveBeenCalledWith('PATCH', '/v1/things/7', { body: { name: 'New' } })
  })
})
