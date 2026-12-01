// Three simple super admin lists: Redemptions, Employees, Email Log.

import { useState, type ReactNode } from 'react'
import { useSearchParams } from 'react-router-dom'
import { get, post, query } from '../../api'
import { Badge, EmailFrame, LoadState, PageTitle, downloadCsv, money, showDate, useAction, useLoad } from '../../ui'

/** Search box used on top of each list. Calls onSearch when the form is submitted. */
function SearchBar({ placeholder, onSearch, children, initial = '' }: { placeholder: string; onSearch: (text: string) => void; children?: ReactNode; initial?: string }) {
  const [text, setText] = useState(initial)
  return (
    <form className="filter" onSubmit={(e) => { e.preventDefault(); onSearch(text) }}>
      <input type="search" value={text} onChange={(e) => setText(e.target.value)} placeholder={placeholder} />
      {children}
      <button className="btn">Search</button>
    </form>
  )
}

// ---------------------------------------------------------------- redemptions

/** Every brand voucher given to an employee. */
export function Redemptions() {
  const [params] = useSearchParams()
  const [q, setQ] = useState(params.get('q') ?? '') // "History" in the voucher list opens /admin/redemptions?q=CODE
  const { data, error, reload } = useLoad('/admin/redemptions' + query({ q }))
  const [resend, busy] = useAction((id: number) => post(`/admin/redemptions/${id}/resend`), reload)

  const exportCsv = async () => {
    const all = await get('/admin/redemptions' + query({ q, all: 1 }))
    downloadCsv(
      'giftkoo-redemptions.csv',
      ['Date', 'Redeemed by', 'Email', 'Mobile', 'Giftkoo voucher', 'Voucher sent to', 'Company', 'Voucher value', 'Voucher balance now', 'Brand', 'Brand value', 'Email status'],
      all.redemptions.map((r: any) => [r.created_at, r.user_name, r.user_email, r.user_mobile, r.voucher_code, r.sent_to, r.company_name ?? 'Giftkoo', r.voucher_amount, r.voucher_balance, r.brand_name, r.amount, r.email_status]),
    )
  }

  return (
    <>
      <PageTitle title="Redemptions" subtitle="History: which Giftkoo voucher was redeemed by which user, and for which brand." />
      <div className="card">
        <div className="card-head">
          <SearchBar placeholder="Search user, Giftkoo code, brand, company" initial={q} onSearch={setQ} />
          <button className="btn" onClick={exportCsv}>Export CSV</button>
        </div>
        <LoadState data={data} error={error} />
        {data?.redemptions.length === 0 && <div className="empty">No redemptions found.</div>}
        {data?.redemptions.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead><tr><th>Date</th><th>Redeemed by</th><th>Giftkoo voucher</th><th>Company</th><th>Brand</th><th className="right">Value</th><th>Email</th><th></th></tr></thead>
              <tbody>
                {data.redemptions.map((r: any) => (
                  <tr key={r.id}>
                    <td className="nowrap">{showDate(r.created_at)}</td>
                    <td>{r.user_name}<small>{r.user_email} · {r.user_mobile}</small></td>
                    <td className="mono nowrap">{r.voucher_code}<small>sent to {r.sent_to}</small></td>
                    <td>{r.company_name ?? 'Giftkoo direct'}</td>
                    <td><b>{r.brand_name}</b></td>
                    <td className="right">{money(r.amount)}</td>
                    <td><Badge status={r.email_status} /></td>
                    <td className="right"><button className="btn btn-small" disabled={busy} title="Send the same brand voucher details again" onClick={() => resend(r.id)}>Resend email</button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </>
  )
}

// ---------------------------------------------------------------- employees

/** People who signed up on the website. */
export function Employees() {
  const [q, setQ] = useState('')
  const { data, error, reload } = useLoad('/admin/employees' + query({ q }))
  const [toggle, toggling] = useAction((id: number) => post(`/admin/employees/${id}/toggle`), reload)
  const [setPassword, saving] = useAction((id: number, password: string) => post(`/admin/employees/${id}/password`, { password }))

  const resetPassword = (employee: any) => {
    const password = window.prompt(`New password for ${employee.email} (minimum 8 characters):`)
    if (password) setPassword(employee.id, password)
  }

  return (
    <>
      <PageTitle title="Employees" subtitle="People who created a Giftkoo account to redeem vouchers." />
      <div className="card">
        <div className="card-head">
          <SearchBar placeholder="Search name, email or mobile" onSearch={setQ} />
        </div>
        <LoadState data={data} error={error} />
        {data?.employees.length === 0 && <div className="empty">No employees found.</div>}
        {data?.employees.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead><tr><th>Employee</th><th>Mobile</th><th className="right">Brand vouchers</th><th className="right">Redeemed</th><th>Joined</th><th>Status</th><th></th></tr></thead>
              <tbody>
                {data.employees.map((u: any) => (
                  <tr key={u.id}>
                    <td><b>{u.name}</b><small>{u.email}</small></td>
                    <td>{u.mobile}</td>
                    <td className="right">{u.vouchers}</td>
                    <td className="right">{money(u.redeemed)}</td>
                    <td className="nowrap">{showDate(u.created_at, false)}</td>
                    <td><Badge status={u.status} /></td>
                    <td className="right nowrap">
                      <span className="actions end">
                        <button className="btn btn-small" disabled={saving} onClick={() => resetPassword(u)}>Reset password</button>
                        <button className="btn btn-small" disabled={toggling} onClick={() => toggle(u.id)}>{u.status === 'active' ? 'Deactivate' : 'Activate'}</button>
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </>
  )
}

// ---------------------------------------------------------------- email log

/** Every email the system created, with its delivery status. */
export function Emails() {
  const [filters, setFilters] = useState({ q: '', status: '' })
  const { data, error } = useLoad('/admin/emails' + query(filters))
  const [open, setOpen] = useState<any>(null)
  const [view] = useAction((id: number) => get('/admin/emails/' + id), (result) => setOpen(result.email))

  return (
    <>
      <PageTitle title="Email Log" subtitle="Recharge, voucher and brand voucher emails with their delivery status." />
      {data && !data.smtpReady && (
        <div className="alert alert-error">
          SMTP is not configured, so emails are <b>not really being sent</b>. They are saved here and you can open them with “View”.
          To send real emails, fill the <code>mail</code> settings in <code>backend/config.js</code> and restart the server.
        </div>
      )}

      {open && (
        <div className="card">
          <div className="card-head">
            <h2>Email to {open.to_email} <Badge status={open.status} /></h2>
            <button className="btn" onClick={() => setOpen(null)}>Close</button>
          </div>
          {open.error && <div className="alert alert-error">{open.error}</div>}
          {open.body ? <EmailFrame subject={open.subject} html={open.body} /> : <div className="empty">The content of successfully sent emails is not stored (it contains voucher codes).</div>}
        </div>
      )}

      <div className="card">
        <div className="card-head">
          <SearchBar placeholder="Search email or subject" onSearch={(q) => setFilters({ ...filters, q })}>
            <select value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })} aria-label="Status">
              <option value="">Any status</option>
              <option value="sent">Sent</option>
              <option value="failed">Failed</option>
              <option value="not_sent">Not sent (no SMTP)</option>
              <option value="problem">All problems</option>
            </select>
          </SearchBar>
        </div>
        <LoadState data={data} error={error} />
        {data?.emails.length === 0 && <div className="empty">No emails found.</div>}
        {data?.emails.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead><tr><th>Date</th><th>To</th><th>Subject</th><th>Type</th><th>Status</th><th></th></tr></thead>
              <tbody>
                {data.emails.map((m: any) => (
                  <tr key={m.id}>
                    <td className="nowrap">{showDate(m.created_at)}</td>
                    <td>{m.to_email}</td>
                    <td>{m.subject}{m.error && <small className="error-text">{m.error}</small>}</td>
                    <td>{m.type.replace('_', ' ')}</td>
                    <td><Badge status={m.status} /></td>
                    <td className="right">{m.has_body ? <button className="btn btn-small" onClick={() => { view(m.id); window.scrollTo(0, 0) }}>View</button> : null}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
      <p className="muted small">“Sent” means the mail server accepted the email. To resend a voucher email use the Resend button on the Giftkoo Vouchers or Redemptions page.</p>
    </>
  )
}
