// Employee redeem page (/redeem) — brands first, Giftkoo voucher at the end:
//   1. choose a brand, a value and how many                                  (step "choose")
//   2. enter the Giftkoo voucher code + PIN -> balance is checked -> confirm   (step "pay")
//   3. a success message — the brand voucher codes go to the registered email only   (done)
// The Giftkoo voucher is not saved in the account: code + PIN are entered every time.
// It works as long as the Giftkoo voucher has enough balance and has not expired.

import { useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { post } from '../../api'
import { useAuth } from '../../auth'
import { money, showDate, useAction } from '../../ui'
import BrandList, { type Brand, type BrandOption } from './BrandList'

export default function Redeem() {
  const { user } = useAuth()
  const [pick, setPick] = useState<{ brand: Brand; option: BrandOption } | null>(null)
  const [qty, setQty] = useState(1)
  const [step, setStep] = useState<'choose' | 'pay'>('choose')
  const [card, setCard] = useState({ code: '', pin: '' })                                   // Giftkoo voucher code + PIN typed by the user
  const [checked, setChecked] = useState<{ balance: number; expires_at: string } | null>(null) // filled after "Check balance"
  const [done, setDone] = useState<{ brand: string; count: number; total: number; balance_left: number; email_status: string } | null>(null)

  const [check, checking] = useAction(() => post('/employee/check-voucher', card), (data) => setChecked(data.voucher))
  const [redeem, busy] = useAction(
    () => post('/employee/redeem', { ...card, brand_id: pick!.brand.id, amount: pick!.option.amount, qty }),
    (data) => {
      setDone({ ...data, brand: pick!.brand.name })
      setPick(null)
      setQty(1)
      setStep('choose')
      setCard({ code: '', pin: '' })
      setChecked(null)
    },
  )

  const total = pick ? pick.option.amount * qty : 0

  // ---------------------------------------------------------------- success message (codes are only in the email)
  if (done) {
    return (
      <div className="card narrow success">
        <div className="success-mark">✓</div>
        <h1>Redeemed successfully</h1>
        <p className="success-lead">
          Your {done.count === 1 ? `${done.brand} voucher` : `${done.count} ${done.brand} vouchers`} worth <b>{money(done.total)}</b> {done.count === 1 ? 'is' : 'are'} on the way to
        </p>
        <p className="success-email">{user!.email}</p>
        {done.email_status === 'sent' ? (
          <p className="muted">The email has the voucher code and how to use it. It usually arrives in a few minutes — please check your spam folder too.</p>
        ) : (
          <div className="alert alert-error">We could not send the email right now. Your voucher is safe — open My Account and click “Email me again”.</div>
        )}
        <div className="success-balance">
          {done.balance_left > 0
            ? <>Balance left in your Giftkoo voucher: <b>{money(done.balance_left)}</b><small>Use the same code and PIN again before it expires.</small></>
            : <>Your Giftkoo voucher is now fully used.</>}
        </div>
        <div className="actions center">
          <button className="btn btn-primary" onClick={() => setDone(null)}>Redeem more</button>
          <Link className="btn" to="/account">Go to My Account</Link>
        </div>
      </div>
    )
  }

  // ---------------------------------------------------------------- step 2: pay with Giftkoo voucher code + PIN
  if (step === 'pay' && pick) {
    const typeCard = (field: 'code' | 'pin', value: string) => {
      setCard({ ...card, [field]: value })
      setChecked(null) // code or PIN changed: balance must be checked again
    }
    const submitCheck = (event: FormEvent) => {
      event.preventDefault()
      check()
    }
    const enough = checked !== null && checked.balance >= total

    return (
      <div className="narrow">
        <div className="card">
          <h2>Your selection</h2>
          <div className="code-box">
            <div><span>Brand</span><b>{pick.brand.name}</b></div>
            <div><span>Value × quantity</span><b>{money(pick.option.amount)} × {qty}</b></div>
            <div><span>Total</span><b>{money(total)}</b></div>
          </div>
          {pick.brand.terms && <p className="mt muted small pre-line"><b>How to use:</b>{'\n'}{pick.brand.terms}</p>}
        </div>

        <div className="card">
          <h2>Pay with Giftkoo voucher</h2>
          <p className="muted">Enter the code and PIN from your Giftkoo voucher email.</p>
          <form onSubmit={submitCheck} autoComplete="off" className="form-row pay-form">
            <label>Giftkoo voucher code
              <input type="text" className="mono" placeholder="GK-XXXX-XXXX-XXXX" value={card.code} onChange={(e) => typeCard('code', e.target.value)} required />
            </label>
            <label>PIN
              <input type="password" className="mono" inputMode="numeric" maxLength={6} placeholder="6 digit PIN" value={card.pin} onChange={(e) => typeCard('pin', e.target.value)} required />
            </label>
            <button className="btn" disabled={checking || busy}>{checking ? 'Checking…' : 'Check balance'}</button>
          </form>

          {checked && (
            <div className="code-box">
              <div><span>Giftkoo voucher balance</span><b>{money(checked.balance)}</b></div>
              <div><span>Valid till</span><b>{showDate(checked.expires_at, false)}</b></div>
              {enough && <div><span>Balance after this</span><b>{money(checked.balance - total)}</b></div>}
              {enough && <div><span>Voucher will be emailed to</span><b>{user!.email}</b></div>}
            </div>
          )}
          {checked && !enough && <div className="alert alert-error mt">Balance is less than the total of {money(total)}. Go back and choose a smaller value or quantity.</div>}
          {enough && <p className="mt muted">Once confirmed, this cannot be changed or cancelled.</p>}

          <div className="actions mt">
            {enough && <button className="btn btn-primary" onClick={() => redeem()} disabled={busy}>{busy ? 'Please wait…' : `Confirm & get ${qty === 1 ? 'voucher' : qty + ' vouchers'}`}</button>}
            <button className="btn" onClick={() => setStep('choose')} disabled={busy}>Back</button>
          </div>
        </div>
      </div>
    )
  }

  // ---------------------------------------------------------------- step 1: choose brand, value and quantity
  const choose = (brand: Brand, option: BrandOption) => {
    setPick({ brand, option })
    setQty(1)
  }
  const goToPay = () => {
    setStep('pay')
    window.scrollTo(0, 0)
  }

  return (
    <>
      <div className="hint">Choose a brand below. You will enter your Giftkoo voucher code and PIN on the next step.</div>

      <h2>Choose a brand and value</h2>
      <p className="muted">You can use a Giftkoo voucher in parts — whatever is left can be used later with the same code and PIN, until it expires.</p>
      <BrandList
        pickedId={pick?.brand.id}
        options={(brand) => (
          <>
            {brand.options.length === 0 && <span className="chip chip-off">Out of stock</span>}
            {brand.options.map((option) => (
              <button
                key={option.amount}
                type="button"
                className={'chip chip-pick' + (pick?.brand.id === brand.id && pick.option.amount === option.amount ? ' picked' : '')}
                onClick={() => choose(brand, option)}
              >
                {money(option.amount)}
              </button>
            ))}
          </>
        )}
      />

      {pick && (
        <div className="card select-bar">
          <div>
            <b>{pick.brand.name} · {money(pick.option.amount)}</b>
            <small className="muted">up to {pick.option.max_qty} at a time</small>
          </div>
          <div className="qty" aria-label="Quantity">
            <button type="button" className="btn" onClick={() => setQty(qty - 1)} disabled={qty <= 1} aria-label="Less">−</button>
            <span>{qty}</span>
            <button type="button" className="btn" onClick={() => setQty(qty + 1)} disabled={qty >= pick.option.max_qty} aria-label="More">+</button>
          </div>
          <div className="select-total">
            <small className="muted">Total</small>
            <b>{money(total)}</b>
          </div>
          <button className="btn btn-primary" onClick={goToPay}>Continue</button>
        </div>
      )}
    </>
  )
}
