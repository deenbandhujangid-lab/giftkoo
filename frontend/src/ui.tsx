// Small building blocks shared by all pages: formatting, data loading, messages, CSV.

import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react'
import { useLocation } from 'react-router-dom'
import { get } from './api'

// ---------------------------------------------------------------- formatting

/** 245000 -> ₹2,45,000 */
export function money(amount: number | string) {
  return '₹' + Number(amount).toLocaleString('en-IN', { maximumFractionDigits: 2 })
}

/** "2026-11-30 15:20:00" -> "30 Nov 2026, 03:20 pm" */
export function showDate(value: string | null, withTime = true) {
  if (!value) return '-'
  const date = new Date(value.replace(' ', 'T'))
  const day = date.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' })
  return withTime && value.length > 10 ? `${day}, ${date.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' })}` : day
}

const BADGE_COLORS: Record<string, string> = {
  active: 'green', sent: 'green', available: 'green', credit: 'green',
  redeemed: 'blue', issued: 'blue',
  inactive: 'grey', not_sent: 'orange', pending: 'orange', debit: 'orange',
  failed: 'red', cancelled: 'red', locked: 'red', expired: 'red',
}

/** Small coloured status label. */
export function Badge({ status }: { status: string }) {
  const label = status === 'not_sent' ? 'Not sent (no SMTP)' : status.charAt(0).toUpperCase() + status.slice(1).replace('_', ' ')
  return <span className={`badge badge-${BADGE_COLORS[status] ?? 'grey'}`}>{label}</span>
}

export function PageTitle({ title, subtitle }: { title: string; subtitle?: string }) {
  return (
    <div className="page-title">
      <h1>{title}</h1>
      {subtitle && <p>{subtitle}</p>}
    </div>
  )
}

/** Shows an email exactly as the receiver sees it. sandbox = the email cannot run scripts. */
export function EmailFrame({ subject, html }: { subject: string; html: string }) {
  return (
    <div className="email-preview">
      <div className="subject">Subject: {subject}</div>
      <iframe sandbox="" srcDoc={html} title="Email preview" />
    </div>
  )
}

// ---------------------------------------------------------------- loading data

/**
 * Load data for a page:
 *   const { data, reload } = useLoad('/admin/companies')
 * data is null while loading. Call reload() after saving something.
 */
export function useLoad(path: string) {
  const [data, setData] = useState<any>(null)
  const [error, setError] = useState('')

  const reload = useCallback(() => {
    get(path)
      .then((result) => { setData(result); setError('') })
      .catch((ex) => setError(ex.message))
  }, [path])

  useEffect(reload, [reload])
  return { data, error, reload }
}

/** Put at the top of a page body: shows "Loading…" or the error until data arrives. */
export function LoadState({ data, error }: { data: unknown; error: string }) {
  if (error) return <div className="alert alert-error">{error}</div>
  if (!data) return <div className="empty">Loading…</div>
  return null
}

// ---------------------------------------------------------------- success / error messages

type Notice = { type: 'success' | 'error'; text: string } | null
// 'clear' removes the message that is on screen.
type NoticeType = 'success' | 'error' | 'clear'
const NoticeContext = createContext<(type: NoticeType, text: string) => void>(() => {})

/** const notify = useNotify();  notify('success', 'Saved.') */
export const useNotify = () => useContext(NoticeContext)

export function NoticeProvider({ children }: { children: ReactNode }) {
  const [notice, setNotice] = useState<Notice>(null)
  const notify = useCallback((type: NoticeType, text: string) => setNotice(type === 'clear' ? null : { type, text }), [])
  const { pathname } = useLocation()

  // An error belongs to the page it happened on: remove it when the user moves to another page.
  useEffect(() => setNotice((current) => (current?.type === 'error' ? null : current)), [pathname])

  // A success message goes away by itself after a few seconds.
  useEffect(() => {
    if (notice?.type !== 'success') return
    const timer = setTimeout(() => setNotice(null), 8000)
    return () => clearTimeout(timer)
  }, [notice])

  return (
    <NoticeContext.Provider value={notify}>
      {children}
      {notice && (
        <div className={`toast alert alert-${notice.type}`} role="status">
          <span>{notice.text}</span>
          <button className="link-button" onClick={() => setNotice(null)} aria-label="Close message">✕</button>
        </div>
      )}
    </NoticeContext.Provider>
  )
}

/**
 * Run a save action and show the result:
 *   const [save, saving] = useAction(async () => post('/admin/recharge', form), reload)
 * The button can be disabled while `saving` is true, so a double click cannot send twice.
 */
export function useAction(action: (...args: any[]) => Promise<any>, onDone?: (result: any) => void): [(...args: any[]) => Promise<void>, boolean] {
  const notify = useNotify()
  const [busy, setBusy] = useState(false)

  const runAction = async (...args: any[]) => {
    if (busy) return
    setBusy(true)
    notify('clear', '') // an old error should not stay on screen while trying again
    try {
      const result = await action(...args)
      if (result?.message) notify('success', result.message)
      onDone?.(result)
    } catch (ex) {
      notify('error', (ex as Error).message)
    } finally {
      setBusy(false)
    }
  }
  return [runAction, busy]
}

// ---------------------------------------------------------------- CSV

/** Save rows as a .csv file on the user's computer. */
export function downloadCsv(filename: string, header: string[], rows: (string | number | null)[][]) {
  const cell = (value: string | number | null) => {
    let text = String(value ?? '')
    if (/^[=+\-@]/.test(text)) text = "'" + text // stop Excel from running a cell as a formula
    return `"${text.replaceAll('"', '""')}"`
  }
  const csv = [header, ...rows].map((line) => line.map(cell).join(',')).join('\r\n')
  const link = document.createElement('a')
  link.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' })) // ﻿: Excel reads ₹ and names correctly
  link.download = filename
  link.click()
  URL.revokeObjectURL(link.href)
}

/** Read CSV text into rows of cells. Handles "quoted, cells" too. */
export function parseCsv(text: string): string[][] {
  const rows: string[][] = []
  let row: string[] = []
  let cell = ''
  let quoted = false
  const source = text.replace(/^﻿/, '')

  for (let i = 0; i < source.length; i++) {
    const ch = source[i]
    if (quoted) {
      if (ch === '"' && source[i + 1] === '"') { cell += '"'; i++ }
      else if (ch === '"') quoted = false
      else cell += ch
    } else if (ch === '"') quoted = true
    else if (ch === ',') { row.push(cell.trim()); cell = '' }
    else if (ch === '\n' || ch === '\r') {
      if (ch === '\r' && source[i + 1] === '\n') i++
      row.push(cell.trim()); cell = ''
      if (row.some((c) => c !== '')) rows.push(row)
      row = []
    } else cell += ch
  }
  row.push(cell.trim())
  if (row.some((c) => c !== '')) rows.push(row)
  return rows
}
