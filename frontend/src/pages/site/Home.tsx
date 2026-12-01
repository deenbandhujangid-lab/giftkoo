// Public home page: what Giftkoo is, how it works, and the brands (searchable, loaded while scrolling).

import { Link } from 'react-router-dom'
import { money } from '../../ui'
import BrandList from './BrandList'

export default function Home() {
  return (
    <>
      <section className="hero">
        <div className="hero-text">
          <span className="eyebrow">Corporate gifting · Worldwide</span>
          <h1>One gift voucher.<br />The brands you love, across the world.</h1>
          <p>Received a Giftkoo voucher from your company? Exchange it for a voucher of the brand you love — in the country you live in.</p>
          <div className="actions">
            <Link className="btn btn-primary btn-large" to="/redeem">Redeem your voucher</Link>
            <a className="btn btn-large" href="#brands">Browse brands</a>
          </div>
        </div>
        <div className="hero-card" aria-hidden="true">
          <small>GIFT VOUCHER</small>
          <strong>Giftkoo</strong>
          <span className="mono">GK-XXXX-XXXX-XXXX</span>
          <em>Redeemable for the brand of your choice</em>
        </div>
      </section>

      <section className="facts">
        <div><b>Global brands</b><span>Shopping, food, travel and more — search by country.</span></div>
        <div><b>Delivered by email</b><span>Your brand voucher reaches your registered email.</span></div>
        <div><b>Secure</b><span>Every voucher is protected by a code and a PIN.</span></div>
        <div><b>Flexible</b><span>Use your balance in parts until the voucher expires.</span></div>
      </section>

      <section className="section">
        <h2 className="section-title">How it works</h2>
        <div className="steps">
          <div className="step"><b>1</b><h3>Receive</h3><p className="muted">Your company emails you a Giftkoo voucher code and PIN.</p></div>
          <div className="step"><b>2</b><h3>Sign up</h3><p className="muted">Create your Giftkoo account with any email address.</p></div>
          <div className="step"><b>3</b><h3>Choose</h3><p className="muted">Pick a brand, value and quantity, then pay with your code and PIN.</p></div>
          <div className="step"><b>4</b><h3>Enjoy</h3><p className="muted">The brand voucher is sent to your email, ready to use.</p></div>
        </div>
      </section>

      <section className="section" id="brands">
        <h2 className="section-title">Brands you can choose</h2>
        <BrandList
          options={(brand) => (
            <>
              {brand.options.length === 0 && <span className="chip chip-off">Currently out of stock</span>}
              {brand.options.map((option) => <span className="chip" key={option.amount}>{money(option.amount)}</span>)}
            </>
          )}
        />
      </section>

      <section className="cta">
        <div>
          <h2>Gifting for your team?</h2>
          <p>Companies send Giftkoo vouchers to employees one by one or in bulk, and track everything from one panel.</p>
        </div>
        <Link className="btn btn-large" to="/login">Company login</Link>
      </section>
    </>
  )
}
