// Employee account: redeemed brand vouchers, profile, password.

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
  const redemptions = useLoad('/employee/redemptions')
  const [profile, setProfile] = useState({ name: user!.name, mobile: user!.mobile })

  const [saveProfile, savingProfile] = useAction(() => put('/auth/profile', profile), (data) => setUser(data.user))
  const [resend, resending] = useAction((id: number) => post(`/employee/redemptions/${id}/resend`), redemptions.reload)

  const submitProfile = (event: FormEvent) => {
    event.preventDefault()
    saveProfile()
  }

  return (
    <>
      <div className="card">
        <div className="card-head">
          <h2>My brand vouchers</h2>
          <Link className="btn btn-primary" to="/redeem">Redeem a Giftkoo voucher</Link>
        </div>
        <p className="muted">Voucher codes are sent to <b>{user!.email}</b> — for your safety they are not shown on the website.</p>
        <LoadState data={redemptions.data} error={redemptions.error} />
        {redemptions.data?.redemptions.length === 0 && <div className="empty">Brand vouchers you redeem will appear here.</div>}
        {redemptions.data?.redemptions.length > 0 && (
          <div className="table-wrap">
            <table className="table">
              <thead><tr><th>Brand</th><th>Value</th><th>Redeemed on</th><th>Email</th><th></th></tr></thead>
              <tbody>
                {redemptions.data.redemptions.map((r: any) => (
                  <tr key={r.id}>
                    <td><b>{r.brand_name}</b></td>
                    <td>{money(r.amount)}</td>
                    <td className="nowrap">{showDate(r.created_at)}</td>
                    <td><Badge status={r.email_status} /></td>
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
