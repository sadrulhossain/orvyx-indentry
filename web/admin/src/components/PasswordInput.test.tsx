import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, expect, test } from 'vitest'
import { PasswordInput } from './PasswordInput'

afterEach(cleanup)

test('shows and hides the value, and hides it again once cleared', () => {
  const view = render(<PasswordInput aria-label="Secret" value="abc" onChange={() => {}} />)
  const input = screen.getByLabelText('Secret') as HTMLInputElement
  expect(input.type).toBe('password')

  fireEvent.click(screen.getByRole('button', { name: 'Show password' }))
  expect(input.type).toBe('text')

  view.rerender(<PasswordInput aria-label="Secret" value="" onChange={() => {}} />)
  expect(input.type).toBe('password')
  expect(screen.getByRole('button', { name: 'Show password' })).toBeTruthy()
})
