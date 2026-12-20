// Compile-time checks only (run by `pnpm typecheck`); never imported, never executed.
import { createClient } from './index'

export async function typeChecks() {
  const api = createClient({ baseUrl: 'http://api.example.test/api' })

  // Inferred: path params, body and response come from the spec.
  const health = await api.get('/v1/health')
  void health

  const user = await api.get('/v1/users/{user}', { path: { user: 1 } })
  const email: string = user.data.email
  void email

  await api.patch('/v1/users/{user}', { path: { user: 1 }, body: { name: 'New' } })

  // @ts-expect-error unknown path
  await api.get('/v1/nope')

  // @ts-expect-error path params are required
  await api.get('/v1/users/{user}')

  // @ts-expect-error wrong param type
  await api.get('/v1/users/{user}', { path: { user: 'one' } })

  // @ts-expect-error body field has the wrong type
  await api.patch('/v1/users/{user}', { path: { user: 1 }, body: { name: 3 } })

  // @ts-expect-error GET-only path
  await api.delete('/v1/health')
}
