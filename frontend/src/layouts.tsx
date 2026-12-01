// Page frames.
//   PanelLayout -> super admin and company panels (sidebar on the left)
//   SiteLayout  -> public website and employee pages (menu on top)
// <Outlet /> is where the current page is shown.

import { Link, NavLink, Outlet, useNavigate } from 'react-router-dom'
import { homeFor, useAuth } from './auth'

export function Logo() {
  return (
    <span className="logo">
      <span className="logo-mark">G</span>
      <span>Gift<b>koo</b></span>
    </span>
  )
}

const ADMIN_MENU = [
  ['/admin', 'Dashboard'],
  ['/admin/companies', 'Companies'],
  ['/admin/recharge', 'Recharge Wallet'],
  ['/admin/send', 'Send Voucher'],
  ['/admin/vouchers', 'Giftkoo Vouchers'],
  ['/admin/templates', 'Email Templates'],
  ['/admin/brands', 'Brands & Stock'],
  ['/admin/redemptions', 'Redemptions'],
  ['/admin/employees', 'Employees'],
  ['/admin/emails', 'Email Log'],
]

const COMPANY_MENU = [
  ['/company', 'Dashboard'],
  ['/company/send', 'Send Voucher'],
  ['/company/vouchers', 'Sent Vouchers'],
  ['/company/wallet', 'Wallet History'],
  ['/company/templates', 'Email Templates'],
  ['/company/profile', 'Profile'],
]

function useLogout() {
  const { logout } = useAuth()
  const navigate = useNavigate()
  return async () => {
    await logout()
    navigate('/login')
  }
}

export function PanelLayout() {
  const { user } = useAuth()
  const logout = useLogout()
  const isAdmin = user!.role === 'super_admin'

  return (
    <div className="panel">
      <aside className="sidebar">
        <Link className="sidebar-logo" to={homeFor(user!.role)}><Logo /></Link>
        <div className="sidebar-who">
          <strong>{isAdmin ? 'Super Admin' : user!.company_name}</strong>
          <small>{user!.email}</small>
        </div>
        <nav>
          {(isAdmin ? ADMIN_MENU : COMPANY_MENU).map(([to, label]) => (
            // "end" = the Dashboard link is highlighted only on the dashboard itself
            <NavLink key={to} to={to} end={to === '/admin' || to === '/company'}>{label}</NavLink>
          ))}
        </nav>
        <div className="sidebar-bottom">
          <a href="/" target="_blank" rel="noreferrer">View website ↗</a>
          <button className="link-button" onClick={logout}>Logout</button>
        </div>
      </aside>
      <main className="panel-main">
        <Outlet />
      </main>
    </div>
  )
}

export function SiteLayout() {
  const { user } = useAuth()
  const logout = useLogout()

  return (
    <div className="site">
      <header className="site-header">
        <div className="container">
          <Link to="/"><Logo /></Link>
          <nav>
            <a href="/#brands">Brands</a>
            <Link to="/redeem">Redeem Voucher</Link>
            {!user ? (
              <>
                <Link to="/login">Login</Link>
                <Link className="btn btn-primary" to="/register">Sign up</Link>
              </>
            ) : (
              <>
                <Link to={homeFor(user.role)}>{user.role === 'employee' ? 'My Account' : 'Open Panel'}</Link>
                <button className="btn" onClick={logout}>Logout</button>
              </>
            )}
          </nav>
        </div>
      </header>
      <main className="container site-main">
        <Outlet />
      </main>
      <footer className="site-footer">
        <div className="container">
          <span>© {new Date().getFullYear()} Giftkoo · Corporate gift vouchers, worldwide</span>
          <nav><a href="/#brands">Brands</a><Link to="/redeem">Redeem</Link><Link to="/login">Login</Link></nav>
        </div>
      </footer>
    </div>
  )
}
