// Company panel pages that only a company has: Dashboard, Wallet History, Profile.
// (Send Voucher, Sent Vouchers and Email Templates are in pages/shared/.)

import { Link } from 'react-router-dom'
import { Badge, LoadState, PageTitle, downloadCsv, money, showDate, useLoad } from '../../ui'
import { ChangePassword } from '../site/Account'

export function CompanyDashboard() {
  const { data, error } = useLoad('/company/dashboard')
  if (!data) return <><PageTitle title="Dashboard" /><LoadState data={data} error={error} /></>

  return (
    <>
      <PageTitle title="Dashboard" subtitle={`Welcome, ${data.company.name}.`} />
      <div className="stats">
        <div className="stat stat-main"><small>Wallet balance</small><strong>{money(data.company.wallet_balance)}</strong></div>
        <div className="stat"><small>Vouchers sent</small><strong>{data.sent.qty}</strong></div>
        <div className="stat"><small>Total value sent</small><strong>{money(data.sent.total)}</strong></div>
        <div className="stat"><small>Redeemed by employees</small><strong>{money(data.sent.used)}</strong></div>
      </div>

      {data.emailProblems > 0 && (
        <div className="alert alert-error">
          {data.emailProblems} voucher email(s) were not delivered. Open <Link to="/company/vouchers">Sent Vouchers</Link> and use “Resend email”.
        </div>
      )}

      <div className="actions mb">
        <Link className="btn btn-primary" to="/company/send">Send a voucher</Link>
        <Link className="btn" to="/company/send?mode=bulk">Bulk upload</Link>
      </div>

      <div className="grid-2">
        <div className="card">
          <div className="card-head"><h2>Latest vouchers</h2><Link to="/company/vouchers">View all</Link></div>
          {data.vouchers.length === 0 && <div className="empty">You have not sent any vouchers yet.</div>}
          <table className="table">
            <tbody>
              {data.vouchers.map((v: any) => (
                <tr key={v.id}>
                  <td>{v.recipient_name || v.recipient_email}<small>{v.recipient_email} · {showDate(v.created_at)}</small></td>
                  <td className="right">{money(v.amount)}</td>
                  <td className="right"><Badge status={v.status} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <div className="card">
          <div className="card-head"><h2>Wallet activity</h2><Link to="/company/wallet">View all</Link></div>
          {data.transactions.length === 0 && <div className="empty">No wallet activity yet. Giftkoo will recharge your wallet.</div>}
          <table className="table">
            <tbody>
              {data.transactions.map((t: any) => (
                <tr key={t.id}>
                  <td>{t.comment || (t.type === 'credit' ? 'Wallet recharge' : 'Vouchers sent')}<small>{showDate(t.created_at)}</small></td>
                  <td className="right nowrap"><b>{t.type === 'credit' ? '+' : '−'}{money(t.amount)}</b></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </>
  )
}

export function Wallet() {
  const { data, error } = useLoad('/company/wallet')

  const exportCsv = () =>
    downloadCsv('giftkoo-wallet.csv', ['Date', 'Type', 'Amount', 'Balance after', 'Details'], data.transactions.map((t: any) => [t.created_at, t.type, t.amount, t.balance_after, t.comment]))

  return (
    <>
      <PageTitle title="Wallet History" subtitle="Recharges added by Giftkoo and amounts used for vouchers." />
      <LoadState data={data} error={error} />
      {data && (
        <>
          <div className="stats">
            <div className="stat stat-main"><small>Current wallet balance</small><strong>{money(data.balance)}</strong></div>
          </div>
          <div className="hint">To add balance, please contact Giftkoo. Your wallet is recharged by the Giftkoo team after payment.</div>
          <div className="card">
            <div className="card-head"><h2>Transactions</h2><button className="btn" onClick={exportCsv}>Export CSV</button></div>
            {data.transactions.length === 0 ? (
              <div className="empty">No transactions yet.</div>
            ) : (
              <div className="table-wrap">
                <table className="table">
                  <thead><tr><th>Date</th><th>Type</th><th>Details</th><th className="right">Amount</th><th className="right">Balance after</th></tr></thead>
                  <tbody>
                    {data.transactions.map((t: any) => (
                      <tr key={t.id}>
                        <td className="nowrap">{showDate(t.created_at)}</td>
                        <td><Badge status={t.type} /></td>
                        <td>{t.comment || '-'}</td>
                        <td className="right nowrap"><b>{t.type === 'credit' ? '+' : '−'}{money(t.amount)}</b></td>
                        <td className="right">{money(t.balance_after)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </>
      )}
    </>
  )
}

export function Profile() {
  const { data, error } = useLoad('/company/profile')
  return (
    <>
      <PageTitle title="Profile" subtitle="Your company details and login password." />
      <LoadState data={data} error={error} />
      {data && (
        <div className="grid-2">
          <div className="card">
            <h2>Company details</h2>
            {data.company.logo && <p><img className="profile-logo" src={data.company.logo} alt="Company logo" /></p>}
            <table className="table">
              <tbody>
                <tr><td className="muted">Company name</td><td><b>{data.company.name}</b></td></tr>
                <tr><td className="muted">Email (login)</td><td>{data.company.email}</td></tr>
                <tr><td className="muted">Contact number</td><td>{data.company.phone}</td></tr>
                <tr><td className="muted">GST number</td><td>{data.company.gst || '-'}</td></tr>
              </tbody>
            </table>
            <p className="muted small mt">To change these details, please contact Giftkoo.</p>
          </div>
          <ChangePassword />
        </div>
      )}
    </>
  )
}
