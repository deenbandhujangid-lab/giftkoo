// All pages of the site and who may open them.
//
//   /            public website + employee pages   (SiteLayout)
//   /admin/...   super admin panel                 (PanelLayout, role super_admin)
//   /company/... company panel                     (PanelLayout, role company)

import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { AuthProvider, RequireRole } from './auth'
import { PanelLayout, SiteLayout } from './layouts'
import { NoticeProvider } from './ui'

import Home from './pages/site/Home'
import Login, { Register } from './pages/site/Login'
import { RedeemCode, RedeemVoucher } from './pages/site/Redeem'
import Account from './pages/site/Account'

import SendVoucher from './pages/shared/SendVoucher'
import Vouchers from './pages/shared/Vouchers'
import Templates from './pages/shared/Templates'

import AdminDashboard from './pages/admin/Dashboard'
import Companies from './pages/admin/Companies'
import Recharge from './pages/admin/Recharge'
import Brands, { BrandStock } from './pages/admin/Brands'
import { Emails, Employees, Redemptions } from './pages/admin/Lists'

import { CompanyDashboard, Profile, Wallet } from './pages/company/CompanyPages'

export default function App() {
  return (
    <BrowserRouter>
      <NoticeProvider>
        <AuthProvider>
          <Routes>
            <Route element={<SiteLayout />}>
              <Route path="/" element={<Home />} />
              <Route path="/login" element={<Login />} />
              <Route path="/register" element={<Register />} />
              <Route path="/redeem" element={<RequireRole role="employee"><RedeemCode /></RequireRole>} />
              <Route path="/redeem/:id" element={<RequireRole role="employee"><RedeemVoucher /></RequireRole>} />
              <Route path="/account" element={<RequireRole role="employee"><Account /></RequireRole>} />
            </Route>

            <Route path="/admin" element={<RequireRole role="super_admin"><PanelLayout /></RequireRole>}>
              <Route index element={<AdminDashboard />} />
              <Route path="companies" element={<Companies />} />
              <Route path="recharge" element={<Recharge />} />
              <Route path="send" element={<SendVoucher base="/admin" />} />
              <Route path="vouchers" element={<Vouchers base="/admin" />} />
              <Route path="templates" element={<Templates base="/admin" />} />
              <Route path="brands" element={<Brands />} />
              <Route path="brands/:id" element={<BrandStock />} />
              <Route path="redemptions" element={<Redemptions />} />
              <Route path="employees" element={<Employees />} />
              <Route path="emails" element={<Emails />} />
            </Route>

            <Route path="/company" element={<RequireRole role="company"><PanelLayout /></RequireRole>}>
              <Route index element={<CompanyDashboard />} />
              <Route path="send" element={<SendVoucher base="/company" />} />
              <Route path="vouchers" element={<Vouchers base="/company" />} />
              <Route path="wallet" element={<Wallet />} />
              <Route path="templates" element={<Templates base="/company" />} />
              <Route path="profile" element={<Profile />} />
            </Route>

            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </AuthProvider>
      </NoticeProvider>
    </BrowserRouter>
  )
}
