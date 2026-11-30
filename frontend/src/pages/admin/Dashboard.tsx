// Super admin dashboard: the whole business on one screen.

import { Link } from 'react-router-dom'
import { Badge, LoadState, PageTitle, money, showDate, useLoad } from '../../ui'

export default function AdminDashboard() {
  const { data, error } = useLoad('/admin/dashboard')
  const title = <PageTitle title="Dashboard" subtitle="Companies, wallets, vouchers and redemptions at a glance." />
  if (!data) return <>{title}<LoadState data={data} error={error} /></>

  const s = data.stats
  const tiles = [
    ['Active companies', s.companies],
    ['Total wallet balance', money(s.walletBalance)],
    ['Total recharged', money(s.recharged)],
    ['Vouchers sent', `${s.vouchersSent} · ${money(s.vouchersValue)}`],
    ['Redeemed for brands', money(s.redeemed)],
    ['Not yet redeemed by employees', money(s.notRedeemed)],
    ['Brand stock available', money(s.brandStock)],
    ['Registered employees', s.employees],
  ]

  return (
    <>
      {title}
      {!data.smtpReady && (
        <div className="alert alert-error">
          SMTP is not configured, so emails are <b>not really being sent</b>. They are saved in the <Link to="/admin/emails">Email Log</Link>. Fill the <code>mail</code> settings in <code>backend/config.js</code> to send real emails.
        </div>
      )}
      {data.smtpReady && data.emailProblems > 0 && (
        <div className="alert alert-error">{data.emailProblems} email(s) were not delivered in the last 7 days. <Link to="/admin/emails">Open Email Log</Link></div>
      )}

      <div className="stats">
        {tiles.map(([label, value]) => (
          <div className="stat" key={label}><small>{label}</small><strong>{value}</strong></div>
        ))}
      </div>

      <div className="card">
        <div className="card-head">
          <h2>Companies</h2>
          <div className="actions">
            <Link className="btn" to="/admin/recharge">Recharge wallet</Link>
            <Link className="btn btn-primary" to="/admin/companies">Manage companies</Link>
          </div>
        </div>
        {data.companies.length === 0 ? (
          <div className="empty">No companies yet. Create the first one from “Manage companies”.</div>
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead><tr><th>Company</th><th>Email</th><th className="right">Wallet balance</th><th className="right">Vouchers sent</th><th>Status</th></tr></thead>
              <tbody>
                {data.companies.map((c: any) => (
                  <tr key={c.id}>
                    <td><b>{c.name}</b></td>
                    <td>{c.email}</td>
                    <td className="right"><b>{money(c.wallet_balance)}</b></td>
                    <td className="right">{c.vouchers}</td>
                    <td><Badge status={c.status} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      <div className="grid-2">
        <div className="card">
          <div className="card-head"><h2>Latest vouchers sent</h2><Link to="/admin/vouchers">View all</Link></div>
          {data.vouchers.length === 0 && <div className="empty">Nothing sent yet.</div>}
          <table className="table">
            <tbody>
              {data.vouchers.map((v: any) => (
                <tr key={v.id}>
                  <td>{v.recipient_email}<small>{v.company_name ?? 'Giftkoo direct'} · {showDate(v.created_at)}</small></td>
                  <td className="right">{money(v.amount)}</td>
                  <td className="right"><Badge status={v.status} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <div className="card">
          <div className="card-head"><h2>Latest redemptions</h2><Link to="/admin/redemptions">View all</Link></div>
          {data.redemptions.length === 0 && <div className="empty">No redemptions yet.</div>}
          <table className="table">
            <tbody>
              {data.redemptions.map((r: any) => (
                <tr key={r.id}>
                  <td><b>{r.brand_name}</b><small>{r.email} · {showDate(r.created_at)}</small></td>
                  <td className="right">{money(r.amount)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </>
  )
}
