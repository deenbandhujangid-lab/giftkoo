// Public home page: what Giftkoo is + brands that can be redeemed.

import { Link } from 'react-router-dom'
import { LoadState, money, useLoad } from '../../ui'

export type Brand = { id: number; name: string; category: string; color: string; terms: string | null; amounts: number[] }

export function BrandLogo({ brand }: { brand: Brand }) {
  return <div className="brand-logo" style={{ background: brand.color }}>{brand.name.charAt(0).toUpperCase()}</div>
}

export default function Home() {
  const { data, error } = useLoad('/brands')

  return (
    <>
      <section className="hero">
        <div>
          <h1>One Giftkoo voucher. Your choice of brand.</h1>
          <p>Received a Giftkoo voucher from your company? Enter your code and PIN and exchange it for a voucher of the brand you love.</p>
          <Link className="btn" to="/redeem">Redeem Giftkoo voucher</Link>
        </div>
      </section>

      <section className="steps">
        <div className="card step"><b>1</b><h3>Get your voucher</h3><p className="muted">Your company emails you a Giftkoo code and PIN.</p></div>
        <div className="card step"><b>2</b><h3>Login &amp; enter code</h3><p className="muted">Sign up on Giftkoo and enter the code and PIN.</p></div>
        <div className="card step"><b>3</b><h3>Pick a brand</h3><p className="muted">Choose a brand and value. Details reach your email instantly.</p></div>
      </section>

      <h2 id="brands">Brands you can choose</h2>
      <LoadState data={data} error={error} />
      {data && data.brands.length === 0 && <div className="card empty">Brands will be listed here soon.</div>}
      <div className="brand-grid">
        {data?.brands.map((brand: Brand) => (
          <div className="brand-card" key={brand.id}>
            <BrandLogo brand={brand} />
            <h3>{brand.name}</h3>
            <div className="muted small">{brand.category}</div>
            <div className="chips">
              {brand.amounts.length === 0 && <span className="chip chip-off">Currently out of stock</span>}
              {brand.amounts.map((amount) => <span className="chip" key={amount}>{money(amount)}</span>)}
            </div>
          </div>
        ))}
      </div>
    </>
  )
}
