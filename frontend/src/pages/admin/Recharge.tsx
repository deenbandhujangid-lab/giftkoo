// Super admin: add money to a company wallet + wallet history of all companies.

import { useState, type FormEvent } from 'react'
import { useSearchParams } from 'react-router-dom'
import { post, query } from '../../api'
import { Badge, LoadState, PageTitle, money, showDate, useAction, useLoad } from '../../ui'

export default function Recharge() {
  const [params] = useSearchParams()
  const [filter, setFilter] = useState('')
  const { data, error, reload } = useLoad('/admin/wallet' + query({ company: filter }))
  const [form, setForm] = useState({ company_id: params.get('company') ?? '', amount: '', comment: '' })

  const [recharge, saving] = useAction(() => post('/admin/recharge', form), () => {
    setForm({ ...form, amount: '', comment: '' })
    reload()
  })

  const submit = (event: FormEvent) => {
    event.preventDefault()
    const company = data.companies.find((c: any) => String(c.id) === form.company_id)
    if (window.confirm(`Add ${money(form.amount)} to the wallet of ${company?.name}?`)) recharge()
  }

  return (
    <>
      <PageTitle title="Recharge Wallet" subtitle="Add balance to a company wallet. Companies use this balance to send vouchers." />
      <LoadState data={data} error={error} />
      {data && (
        <div className="grid-side">
          <div className="card">
            <div className="card-head">
              <h2>Wallet history</h2>
              <div className="filter">
                <select value={filter} onChange={(e) => setFilter(e.target.value)} aria-label="Filter by company">
                  <option value="">All companies</option>
                  {data.companies.map((c: any) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
              </div>
            </div>
            {data.transactions.length === 0 ? (
              <div className="empty">No wallet transactions yet.</div>
            ) : (
              <div className="table-wrap">
                <table className="table">
                  <thead><tr><th>Date</th><th>Company</th><th>Type</th><th className="right">Amount</th><th className="right">Balance after</th><th>Comment</th></tr></thead>
                  <tbody>
                    {data.transactions.map((t: any) => (
                      <tr key={t.id}>
                        <td className="nowrap">{showDate(t.created_at)}</td>
                        <td>{t.company_name}</td>
                        <td><Badge status={t.type} /></td>
                        <td className="right nowrap"><b>{t.type === 'credit' ? '+' : '−'}{money(t.amount)}</b></td>
                        <td className="right">{money(t.balance_after)}</td>
                        <td>{t.comment || '-'}<small>by {t.by_name ?? '-'}</small></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>

          <div className="card">
            <h2>New recharge</h2>
            {data.companies.length === 0 ? (
              <p className="muted">Create a company first.</p>
            ) : (
              <form onSubmit={submit}>
                <label>Company
                  <select value={form.company_id} onChange={(e) => setForm({ ...form, company_id: e.target.value })} required>
                    <option value="">Select company</option>
                    {data.companies.map((c: any) => (
                      <option key={c.id} value={c.id}>{c.name} — balance {money(c.wallet_balance)}{c.status !== 'active' ? ' (inactive)' : ''}</option>
                    ))}
                  </select>
                </label>
                <label>Amount (₹)
                  <input type="number" value={form.amount} onChange={(e) => setForm({ ...form, amount: e.target.value })} min={1} step={1} required />
                </label>
                <label>Comment <small>(e.g. payment reference / invoice number)</small>
                  <input type="text" value={form.comment} onChange={(e) => setForm({ ...form, comment: e.target.value })} maxLength={255} />
                </label>
                <button className="btn btn-primary" disabled={saving}>Recharge wallet</button>
              </form>
            )}
          </div>
        </div>
      )}
    </>
  )
}
