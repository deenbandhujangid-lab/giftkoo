// Employee redeem flow:
//   /redeem      -> enter Giftkoo code + PIN
//   /redeem/:id  -> choose brand and value -> confirm -> brand voucher is shown and emailed

import { useState, type FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { post } from '../../api'
import { useAuth } from '../../auth'
import { LoadState, money, showDate, useAction, useLoad } from '../../ui'
import { BrandLogo, type Brand } from './Home'

/** Step 1: code + PIN. */
export function RedeemCode() {
  const navigate = useNavigate()
  const [form, setForm] = useState({ code: '', pin: '' })
  const [unlock, busy] = useAction(() => post('/employee/unlock', form), (data) => navigate('/redeem/' + data.voucherId))

  const submit = (event: FormEvent) => {
    event.preventDefault()
    unlock()
  }

  return (
    <div className="card auth-card">
      <h2>Redeem your Giftkoo voucher</h2>
      <p className="muted">Enter the code and PIN from your voucher email.</p>
      <form onSubmit={submit} autoComplete="off">
        <label>Giftkoo voucher code
          <input type="text" className="mono" placeholder="GK-XXXX-XXXX-XXXX" value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} required autoFocus />
        </label>
        <label>PIN
          <input type="password" className="mono" inputMode="numeric" maxLength={6} placeholder="6 digit PIN" value={form.pin} onChange={(e) => setForm({ ...form, pin: e.target.value })} required />
        </label>
        <button className="btn btn-primary" disabled={busy}>{busy ? 'Checking…' : 'Check voucher'}</button>
      </form>
      <p className="mt muted small">Already added a voucher? See it in <Link to="/account">My Account</Link>.</p>
    </div>
  )
}

/** Shows a brand voucher's code and PIN. */
export function BrandVoucherBox({ redemption }: { redemption: any }) {
  return (
    <div className="code-box">
      <div><span>Brand</span><b>{redemption.brand_name}</b></div>
      <div><span>Value</span><b>{money(redemption.amount)}</b></div>
      <div><span>Voucher code</span><b>{redemption.brand_code}</b></div>
      {redemption.brand_pin && <div><span>PIN</span><b>{redemption.brand_pin}</b></div>}
      {redemption.brand_expires_at && <div><span>Valid till</span><b>{showDate(redemption.brand_expires_at, false)}</b></div>}
    </div>
  )
}

/** Step 2 + 3: choose brand and value, confirm, see the result. */
export function RedeemVoucher() {
  const { id } = useParams()
  const { user } = useAuth()
  const voucher = useLoad('/employee/vouchers/' + id)
  const brands = useLoad('/brands')
  const [pick, setPick] = useState<{ brand: Brand; amount: number } | null>(null)
  const [confirming, setConfirming] = useState(false)
  const [done, setDone] = useState<any>(null)

  const [redeem, busy] = useAction(
    () => post('/employee/redeem', { voucher_id: Number(id), brand_id: pick!.brand.id, amount: pick!.amount }),
    (data) => {
      setDone(data.redemption)
      setPick(null)
      setConfirming(false)
      voucher.reload()
      brands.reload()
    },
  )

  if (!voucher.data || !brands.data) return <LoadState data={null} error={voucher.error || brands.error} />
  const v = voucher.data.voucher

  // ---- result
  if (done) {
    return (
      <div className="card narrow">
        <h2>🎉 Your {done.brand_name} voucher is ready</h2>
        <BrandVoucherBox redemption={done} />
        <p className="mt muted">These details have also been sent to <b>{user!.email}</b> and are saved in My Account.</p>
        <div className="actions">
          {v.status === 'active' && <button className="btn btn-primary" onClick={() => setDone(null)}>Use remaining {money(v.balance)}</button>}
          <Link className="btn" to="/account">Go to My Account</Link>
        </div>
      </div>
    )
  }

  // ---- voucher cannot be used
  if (v.status !== 'active' || v.expired) {
    return (
      <div className="card narrow">
        <h2>Voucher {v.code}</h2>
        <p>This voucher is {v.expired ? `expired (valid till ${showDate(v.expires_at, false)})` : v.status} and cannot be redeemed.</p>
        <Link className="btn" to="/account">Back to My Account</Link>
      </div>
    )
  }

  // ---- confirm
  if (confirming && pick) {
    return (
      <div className="card narrow">
        <h2>Confirm your brand voucher</h2>
        <div className="code-box">
          <div><span>Brand</span><b>{pick.brand.name}</b></div>
          <div><span>Value</span><b>{money(pick.amount)}</b></div>
          <div><span>Giftkoo balance after this</span><b>{money(v.balance - pick.amount)}</b></div>
          <div><span>Will be emailed to</span><b>{user!.email}</b></div>
        </div>
        {pick.brand.terms && <p className="mt muted small pre-line"><b>How to use:</b>{'\n'}{pick.brand.terms}</p>}
        <p className="mt muted">Once confirmed, this cannot be changed or cancelled.</p>
        <div className="actions">
          <button className="btn btn-primary" onClick={() => redeem()} disabled={busy}>{busy ? 'Please wait…' : 'Confirm & get voucher'}</button>
          <button className="btn" onClick={() => setConfirming(false)} disabled={busy}>Back</button>
        </div>
      </div>
    )
  }

  // ---- choose brand + value
  return (
    <>
      <div className="stats">
        <div className="stat stat-main"><small>Available balance</small><strong>{money(v.balance)}</strong></div>
        <div className="stat"><small>Voucher from {v.from_name}</small><strong className="mono stat-small">{v.code}</strong></div>
        <div className="stat"><small>Valid till</small><strong className="stat-small">{showDate(v.expires_at, false)}</strong></div>
      </div>

      <h2>Choose a brand and value</h2>
      <p className="muted">You can use your balance in parts — whatever is left stays in your account for next time.</p>
      <div className="brand-grid">
        {brands.data.brands.map((brand: Brand) => (
          <div className="brand-card" key={brand.id}>
            <BrandLogo brand={brand} />
            <h3>{brand.name}</h3>
            <div className="muted small">{brand.category}</div>
            <div className="chips">
              {brand.amounts.length === 0 && <span className="chip chip-off">Out of stock</span>}
              {brand.amounts.map((amount) =>
                amount <= v.balance ? (
                  <button
                    key={amount}
                    type="button"
                    className={'chip chip-pick' + (pick?.brand.id === brand.id && pick.amount === amount ? ' picked' : '')}
                    onClick={() => setPick({ brand, amount })}
                  >
                    {money(amount)}
                  </button>
                ) : (
                  <span className="chip chip-off" key={amount} title="More than your balance">{money(amount)}</span>
                ),
              )}
            </div>
          </div>
        ))}
      </div>
      <div className="actions mt">
        <button className="btn btn-primary" disabled={!pick} onClick={() => setConfirming(true)}>
          {pick ? `Continue with ${pick.brand.name} ${money(pick.amount)}` : 'Choose a value to continue'}
        </button>
        <Link className="btn" to="/account">Cancel</Link>
      </div>
    </>
  )
}
