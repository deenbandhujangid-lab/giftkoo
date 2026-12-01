// List of Giftkoo vouchers — used by both panels. `base` is '/admin' or '/company'.
// Super admin sees all companies and can also cancel / unlock. A company sees only its own vouchers.

import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { get, post, query } from '../../api'
import { Badge, LoadState, PageTitle, downloadCsv, money, showDate, useAction, useLoad } from '../../ui'

/** <option> list of all companies (super admin only). */
function CompanyOptions() {
  const { data } = useLoad('/admin/companies')
  return <>{data?.companies.map((c: any) => <option key={c.id} value={c.id}>{c.name}</option>)}</>
}

export default function Vouchers({ base }: { base: '/admin' | '/company' }) {
  const isAdmin = base === '/admin'
  const [params] = useSearchParams()
  const [filters, setFilters] = useState({ q: '', status: '', company: params.get('company') ?? '' })
  const [search, setSearch] = useState('')
  const list = useLoad(base + '/vouchers' + query(filters))

  const [act, busy] = useAction((id: number, action: string) => post(`${base}/vouchers/${id}/${action}`), list.reload)

  const exportCsv = async () => {
    const all = await get(base + '/vouchers' + query({ ...filters, all: 1 }))
    downloadCsv(
      'giftkoo-vouchers.csv',
      ['Code', 'Company', 'Recipient name', 'Recipient email', 'Value', 'Balance', 'Occasion', 'Status', 'Email status', 'Valid till', 'Sent on'],
      all.vouchers.map((v: any) => [v.code, v.company_name ?? 'Giftkoo', v.recipient_name, v.recipient_email, v.amount, v.balance, v.occasion, v.status, v.email_status, v.expires_at, v.created_at]),
    )
  }

  return (
    <>
      <PageTitle title={isAdmin ? 'Giftkoo Vouchers' : 'Sent Vouchers'} subtitle="Every voucher sent, its remaining balance and email status." />
      <div className="card">
        <div className="card-head">
          <form className="filter" onSubmit={(e) => { e.preventDefault(); setFilters({ ...filters, q: search }) }}>
            <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search code, name or email" />
            {isAdmin && (
              <select value={filters.company} onChange={(e) => setFilters({ ...filters, company: e.target.value })}>
                <option value="">All companies</option>
                <CompanyOptions />
              </select>
            )}
            <select value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
              <option value="">Any status</option>
              <option value="active">Active</option>
              <option value="redeemed">Redeemed</option>
              <option value="cancelled">Cancelled</option>
            </select>
            <button className="btn">Search</button>
          </form>
          <div className="actions">
            <button className="btn" onClick={exportCsv}>Export CSV</button>
            <Link className="btn btn-primary" to={base + '/send'}>+ Send voucher</Link>
          </div>
        </div>

        <LoadState data={list.data} error={list.error} />
        {list.data?.vouchers.length === 0 && <div className="empty">No vouchers found.</div>}
        {list.data?.vouchers.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Code</th><th>Recipient</th>{isAdmin && <th>Company</th>}
                  <th className="right">Value</th><th className="right">Balance</th><th>Status</th><th>Email</th><th>Sent on</th><th></th>
                </tr>
              </thead>
              <tbody>
                {list.data.vouchers.map((v: any) => (
                  <tr key={v.id}>
                    <td className="mono nowrap">{v.code}<small>{v.occasion}</small></td>
                    <td>{v.recipient_name || '-'}<small>{v.recipient_email}</small></td>
                    {isAdmin && <td>{v.company_name ?? 'Giftkoo direct'}</td>}
                    <td className="right">{money(v.amount)}</td>
                    <td className="right"><b>{money(v.balance)}</b></td>
                    <td><Badge status={v.expired ? 'expired' : v.status} /> {v.locked ? <Badge status="locked" /> : null}</td>
                    <td><Badge status={v.email_status} /></td>
                    <td className="nowrap">{showDate(v.created_at)}<small>valid till {showDate(v.expires_at, false)}</small></td>
                    <td className="right nowrap">
                      <span className="actions end">
                        {isAdmin && v.balance < v.amount && <Link className="btn btn-small" to={'/admin/redemptions?q=' + v.code} title="Who redeemed this voucher">History</Link>}
                        {v.status === 'active' && (
                          <>
                          <button className="btn btn-small" disabled={busy} title="Send the same voucher email again" onClick={() => act(v.id, 'resend')}>Resend email</button>
                          {isAdmin && v.locked ? <button className="btn btn-small" disabled={busy} onClick={() => act(v.id, 'unlock')}>Unlock</button> : null}
                          {isAdmin && (
                            <button className="btn btn-small btn-danger" disabled={busy} onClick={() => window.confirm('Cancel this voucher? Remaining balance goes back to the company wallet.') && act(v.id, 'cancel')}>
                              Cancel
                            </button>
                          )}
                          </>
                        )}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        {list.data?.vouchers.length === 300 && <p className="muted small mt">Showing the latest 300. Use search/filters or Export CSV to see more.</p>}
      </div>
    </>
  )
}
