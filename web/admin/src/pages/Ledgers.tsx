import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { FormField } from '../components/FormField'
import { money } from '../lib/quotation'

interface Ledger {
  entries: { date: string; ref: string; kind: string; currency: string; debit: string; credit: string; balance: string }[]
  balances: { currency: string; balance: string }[]
}

const kinds: Record<string, string> = { invoice: 'Commission invoice', receipt: 'Money received', share: 'Share earned', payout: 'Paid out' }

/** A running ledger of one principal (what we billed against what they paid) or one sales person (the share earned against what was paid out). */
export function LedgersPage() {
  const can = useAuth((s) => s.can)
  const [side, setSide] = useState<'principals' | 'sales-persons'>('principals')
  const [who, setWho] = useState('')
  const people = useQuery({
    queryKey: ['options', side],
    staleTime: 60_000,
    queryFn: async () => ((await api.request('GET', `/v1/${side === 'principals' ? 'principals' : 'sales-persons'}?per_page=100`)) as { data: { id: number; name: string }[] }).data,
  })
  const ledger = useQuery({
    queryKey: ['ledger', side, who],
    enabled: who !== '',
    queryFn: async () => ((await api.request('GET', `/v1/ledgers/${side}/${who}`)) as { data: Ledger }).data,
  })
  const owed = side === 'principals' ? 'Owed to us' : 'Payable to them'

  if (!can('ledgers.view')) return <p>You cannot view ledgers.</p>

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Ledgers</h1>
      <div className="card grid gap-3 p-3 sm:grid-cols-2">
        <FormField
          label="Ledger of"
          name="side"
          type="select"
          options={[{ value: 'principals', label: 'A principal' }, { value: 'sales-persons', label: 'A sales person' }]}
          value={side}
          onChange={(v) => {
            setSide(v as 'principals' | 'sales-persons')
            setWho('')
          }}
        />
        <FormField label={side === 'principals' ? 'Principal' : 'Sales person'} name="who" type="select" options={(people.data ?? []).map((p) => ({ value: p.id, label: p.name }))} value={who} onChange={(v) => setWho(String(v))} />
      </div>
      {ledger.data && (
        <>
          <p className="text-sm text-ink-muted">{ledger.data.balances.length === 0 ? 'Nothing posted yet.' : ledger.data.balances.map((b) => `${owed} ${b.currency} ${money(b.balance, 2)}`).join(' · ')}</p>
          <div className="card overflow-x-auto">
            <table className="w-full text-left">
              <thead className="border-b border-line bg-surface-muted text-ink-muted">
                <tr>
                  <th className="px-2 py-2">Date</th>
                  <th className="px-2 py-2">Document</th>
                  <th className="px-2 py-2">Entry</th>
                  <th className="px-2 py-2">Currency</th>
                  <th className="px-2 py-2 text-right">Debit</th>
                  <th className="px-2 py-2 text-right">Credit</th>
                  <th className="px-2 py-2 text-right">Balance</th>
                </tr>
              </thead>
              <tbody>
                {ledger.data.entries.map((e) => (
                  <tr key={`${e.kind}-${e.ref}`} className="border-b border-line">
                    <td className="px-2 py-1">{e.date}</td>
                    <td className="px-2 py-1">{e.ref}</td>
                    <td className="px-2 py-1">{kinds[e.kind] ?? e.kind}</td>
                    <td className="px-2 py-1">{e.currency}</td>
                    <td className="px-2 py-1 text-right">{Number(e.debit) > 0 ? money(e.debit, 2) : ''}</td>
                    <td className="px-2 py-1 text-right">{Number(e.credit) > 0 ? money(e.credit, 2) : ''}</td>
                    <td className="px-2 py-1 text-right">{money(e.balance, 2)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}
    </section>
  )
}
