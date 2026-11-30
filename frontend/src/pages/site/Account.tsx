// Employee account: Giftkoo vouchers, redeemed brand vouchers, profile, password.

import { useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { post, put } from '../../api'
import { useAuth } from '../../auth'
import { Badge, LoadState, money, showDate, useAction, useLoad } from '../../ui'

/** Change password form — also used on the company Profile page. */
export function ChangePassword() {
  const empty = { current: '', new: '' }
  const [form, setForm] = useState(empty)
  const [save, busy] = useAction(() => put('/auth/password', form), () => setForm(empty))

  const submit = (event: FormEvent) => {
    event.preventDefault()
    save()
  }

  return (
    <div className="card">
      <h2>Change password</h2>
      <form onSubmit={submit}>
        <label>Current password
          <input type="password" value={form.current} onChange={(e) => setForm({ ...form, current: e.target.value })} required />
        </label>
        <label>New password <small>(minimum 8 characters)</small>
          <input type="password" value={form.new} onChange={(e) => setForm({ ...form, new: e.target.value })} minLength={8} required />
        </label>
        <button className="btn btn-primary" disabled={busy}>Change password</button>
      </form>
    </div>
  )
}

export default function Account() {
  const { user, setUser } = useAuth()
  const vouchers = useLoad('/employee/vouchers')
  const redemptions = useLoad('/employee/redemptions')
  const [profile, setProfile] = useState({ name: user!.name, mobile: user!.mobile })

  const [saveProfile, savingProfile] = useAction(() => put('/auth/profile', profile), (data) => setUser(data.user))
  const [resend, resending] = useAction((id: number) => post(`/employee/redemptions/${id}/resend`))

  const submitProfile = (event: FormEvent) => {
    event.preventDefault()
    saveProfile()
  }

  return (
    <>
      <div className="card">
        <div className="card-head">
          <h2>My Giftkoo vouchers</h2>
          <Link className="btn btn-primary" to="/redeem">+ Add voucher code</Link>
        </div>
        <LoadState data={vouchers.data} error={vouchers.error} />
        {vouchers.data?.vouchers.length === 0 && <div className="empty">No vouchers yet. Click “Add voucher code” and enter the code and PIN from your email.</div>}
        {vouchers.data?.vouchers.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead><tr><th>Voucher</th><th>From</th><th>Value</th><th>Balance</th><th>Valid till</th><th>Status</th><th></th></tr></thead>
              <tbody>
                {vouchers.data.vouchers.map((v: any) => (
                  <tr key={v.id}>
                    <td className="mono">{v.code}<small>{v.occasion}</small></td>
                    <td>{v.from_name}</td>
                    <td>{money(v.amount)}</td>
                    <td><b>{money(v.balance)}</b></td>
                    <td className="nowrap">{showDate(v.expires_at, false)}</td>
                    <td><Badge status={v.expired ? 'expired' : v.status} /></td>
                    <td className="right">
                      {v.status === 'active' && !v.expired && <Link className="btn btn-small btn-primary" to={'/redeem/' + v.id}>Redeem</Link>}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      <div className="card">
        <h2>My brand vouchers</h2>
        <LoadState data={redemptions.data} error={redemptions.error} />
        {redemptions.data?.redemptions.length === 0 && <div className="empty">Brand vouchers you redeem will appear here.</div>}
        {redemptions.data?.redemptions.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead><tr><th>Brand</th><th>Value</th><th>Voucher code</th><th>PIN</th><th>Valid till</th><th>Redeemed on</th><th></th></tr></thead>
              <tbody>
                {redemptions.data.redemptions.map((r: any) => (
                  <tr key={r.id}>
                    <td><b>{r.brand_name}</b></td>
                    <td>{money(r.amount)}</td>
                    <td className="mono">{r.brand_code}</td>
                    <td className="mono">{r.brand_pin || '-'}</td>
                    <td className="nowrap">{showDate(r.brand_expires_at, false)}</td>
                    <td className="nowrap">{showDate(r.created_at)}</td>
                    <td className="right"><button className="btn btn-small" disabled={resending} onClick={() => resend(r.id)}>Email me again</button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      <div className="grid-2">
        <div className="card">
          <h2>Profile</h2>
          <form onSubmit={submitProfile}>
            <label>Full name
              <input type="text" value={profile.name} onChange={(e) => setProfile({ ...profile, name: e.target.value })} required />
            </label>
            <label>Email <small>(vouchers are sent here)</small>
              <input type="email" value={user!.email} disabled />
            </label>
            <label>Mobile number
              <input type="text" value={profile.mobile} onChange={(e) => setProfile({ ...profile, mobile: e.target.value })} required />
            </label>
            <button className="btn btn-primary" disabled={savingProfile}>Save profile</button>
          </form>
        </div>
        <ChangePassword />
      </div>
    </>
  )
}
