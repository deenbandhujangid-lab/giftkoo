// Who is logged in. Any component can call useAuth() to read the user or log in / out.

import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'
import { Navigate, useLocation } from 'react-router-dom'
import { get, post } from './api'

export type Role = 'super_admin' | 'company' | 'employee'
export type User = { id: number; role: Role; name: string; email: string; mobile: string; company_id: number | null; company_name: string | null }

type Auth = {
  user: User | null
  loading: boolean // true until we know whether somebody is logged in
  setUser: (user: User | null) => void
  logout: () => Promise<void>
}

const AuthContext = createContext<Auth>(null!)
export const useAuth = () => useContext(AuthContext)

/** First page after login for each role. */
export function homeFor(role: Role) {
  return { super_admin: '/admin', company: '/company', employee: '/account' }[role]
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null)
  const [loading, setLoading] = useState(true)

  // Ask the server once when the site opens (the login cookie is sent automatically).
  useEffect(() => {
    get('/auth/me')
      .then((data) => setUser(data.user))
      .catch(() => setUser(null))
      .finally(() => setLoading(false))
  }, [])

  const logout = async () => {
    await post('/auth/logout')
    setUser(null)
  }

  return <AuthContext.Provider value={{ user, loading, setUser, logout }}>{children}</AuthContext.Provider>
}

/**
 * Wrap pages that need a login:  <RequireRole role="company"><Page /></RequireRole>
 * Not logged in -> login page.  Logged in with another role -> that role's own home.
 * (This only decides what to SHOW. The real protection is on the server, for every request.)
 */
export function RequireRole({ role, children }: { role: Role; children: ReactNode }) {
  const { user, loading } = useAuth()
  const location = useLocation()

  if (loading) return <div className="empty">Loading…</div>
  if (!user) return <Navigate to="/login" state={{ from: location.pathname }} replace />
  if (user.role !== role) return <Navigate to={homeFor(user.role)} replace />
  return <>{children}</>
}
