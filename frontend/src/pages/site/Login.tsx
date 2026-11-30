// One login page for super admin, company and employee. After login each role goes to its own area.
// The same file also has the employee sign-up page (Register).

import { useState, type FormEvent } from 'react'
import { Link, Navigate, useLocation } from 'react-router-dom'
import { post } from '../../api'
import { homeFor, useAuth } from '../../auth'
import { useAction } from '../../ui'

export default function Login() {
  const { user, setUser } = useAuth()
  const location = useLocation()
  const [form, setForm] = useState({ email: '', password: '' })

  const [login, busy] = useAction(() => post('/auth/login', form), (data) => setUser(data.user))

  // Logged in (just now, or already): go to the role's home.
  // An employee who was sent here from the redeem page goes back there.
  if (user) {
    const from = location.state?.from
    return <Navigate to={user.role === 'employee' && from ? from : homeFor(user.role)} replace />
  }

  const submit = (event: FormEvent) => {
    event.preventDefault()
    login()
  }

  return (
    <div className="card auth-card">
      <h2>Login to Giftkoo</h2>
      <p className="muted">For employees, companies and Giftkoo admin.</p>
      <form onSubmit={submit}>
        <label>Email
          <input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required autoFocus />
        </label>
        <label>Password
          <input type="password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} required />
        </label>
        <button className="btn btn-primary" disabled={busy}>{busy ? 'Please wait…' : 'Login'}</button>
      </form>
      <p className="mt muted">Have a Giftkoo voucher and no account? <Link to="/register">Sign up</Link></p>
    </div>
  )
}

/** Employee sign up. (Company and admin logins are created by the super admin.) */
export function Register() {
  const { user, setUser } = useAuth()
  const [form, setForm] = useState({ name: '', email: '', mobile: '', password: '' })
  const set = (field: string, value: string) => setForm({ ...form, [field]: value })

  const [justRegistered, setJustRegistered] = useState(false)

  const [register, busy] = useAction(() => post('/auth/register', form), (data) => {
    setJustRegistered(true)
    setUser(data.user)
  })

  // A new employee goes straight to the redeem page to enter the voucher code.
  if (user) return <Navigate to={justRegistered ? '/redeem' : homeFor(user.role)} replace />

  const submit = (event: FormEvent) => {
    event.preventDefault()
    register()
  }

  return (
    <div className="card auth-card">
      <h2>Create your Giftkoo account</h2>
      <p className="muted">Your redeemed brand vouchers will be sent to this email.</p>
      <form onSubmit={submit}>
        <label>Full name
          <input type="text" value={form.name} onChange={(e) => set('name', e.target.value)} required />
        </label>
        <label>Email
          <input type="email" value={form.email} onChange={(e) => set('email', e.target.value)} required />
        </label>
        <label>Mobile number
          <input type="text" value={form.mobile} onChange={(e) => set('mobile', e.target.value)} required />
        </label>
        <label>Password <small>(minimum 8 characters)</small>
          <input type="password" value={form.password} onChange={(e) => set('password', e.target.value)} minLength={8} required />
        </label>
        <button className="btn btn-primary" disabled={busy}>{busy ? 'Please wait…' : 'Sign up'}</button>
      </form>
      <p className="mt muted">Already have an account? <Link to="/login">Login</Link></p>
    </div>
  )
}
