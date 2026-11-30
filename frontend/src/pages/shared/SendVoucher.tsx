// Send Giftkoo vouchers — used by both panels. `base` is '/admin' or '/company'.
//
// Flow: fill form (manual or bulk CSV) -> Preview (server checks everything, nothing is saved)
//       -> Confirm -> vouchers created, wallet debited, emails sent.

import { useState, type ChangeEvent, type FormEvent } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { post } from '../../api'
import { EmailFrame, LoadState, PageTitle, downloadCsv, money, parseCsv, useAction, useLoad, useNotify } from '../../ui'

type Recipient = { name: string; email: string; amount: string | number }

/** Turn CSV rows into recipients. Columns: name, email, amount — a header row is optional. */
function readRecipients(text: string): Recipient[] {
  const rows = parseCsv(text)
  if (!rows.length) return []
  let columns = { name: 0, email: 1, amount: 2 }
  const header = rows[0].map((cell) => cell.toLowerCase())
  if (header.includes('email')) {
    columns = { name: header.indexOf('name'), email: header.indexOf('email'), amount: header.indexOf('amount') }
    rows.shift()
  }
  return rows.map((cells) => ({ name: cells[columns.name] ?? '', email: cells[columns.email] ?? '', amount: cells[columns.amount] ?? '' }))
}

export default function SendVoucher({ base }: { base: '/admin' | '/company' }) {
  const isAdmin = base === '/admin'
  const navigate = useNavigate()
  const notify = useNotify()
  const [params] = useSearchParams()
  const options = useLoad(base + '/send/options')

  const [mode, setMode] = useState<'manual' | 'bulk'>(params.get('mode') === 'bulk' ? 'bulk' : 'manual')
  const [form, setForm] = useState({ company_id: params.get('company') ?? '', name: '', email: '', amount: '', occasion: '', message: '', template_id: '' })
  const [fileName, setFileName] = useState('')
  const [fileRecipients, setFileRecipients] = useState<Recipient[]>([])
  const [preview, setPreview] = useState<any>(null)
  const [requestId, setRequestId] = useState('')
  const set = (field: string, value: string) => setForm({ ...form, [field]: value })

  /** What is sent to the server — the same data for preview and for the real send. */
  const payload = () => ({
    company_id: form.company_id,
    template_id: form.template_id,
    occasion: form.occasion,
    message: form.message,
    default_amount: form.amount,
    recipients: mode === 'manual' ? [{ name: form.name, email: form.email, amount: form.amount }] : fileRecipients,
  })

  const [showPreview, previewing] = useAction(() => post(base + '/send/preview', payload()), (data) => {
    setPreview(data)
    // One id per preview: if "Confirm" is somehow sent twice, the server sends only once.
    setRequestId(crypto.randomUUID())
  })

  const [send, sending] = useAction(() => post(base + '/send', { ...payload(), request_id: requestId }), () => navigate(base + '/vouchers'))

  const chooseFile = async (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0]
    if (!file) return
    if (!file.name.toLowerCase().endsWith('.csv')) {
      notify('error', 'Only .csv files are supported. In Excel use File > Save As > CSV.')
      event.target.value = ''
      return
    }
    setFileName(file.name)
    setFileRecipients(readRecipients(await file.text()))
  }

  const submit = (event: FormEvent) => {
    event.preventDefault()
    if (mode === 'bulk' && fileRecipients.length === 0) return notify('error', 'Please choose a CSV file with at least one row.')
    showPreview()
  }

  const title = <PageTitle title="Send Voucher" subtitle="Send Giftkoo vouchers to employees by email — one at a time or in bulk." />
  if (!options.data) return <>{title}<LoadState data={null} error={options.error} /></>

  // ------------------------------------------------ preview + confirm
  if (preview) {
    const count = preview.recipients.length
    return (
      <>
        {title}
        <div className="stats">
          <div className="stat"><small>Recipients</small><strong>{count}</strong></div>
          <div className="stat"><small>Total value</small><strong>{money(preview.total)}</strong></div>
          {preview.company ? (
            <>
              <div className="stat"><small>Wallet balance ({preview.company.name})</small><strong>{money(preview.company.wallet_balance)}</strong></div>
              <div className="stat"><small>Balance after sending</small><strong>{money(preview.company.wallet_balance - preview.total)}</strong></div>
            </>
          ) : (
            <div className="stat"><small>Paid by</small><strong className="stat-small">Giftkoo (no wallet)</strong></div>
          )}
        </div>

        {!preview.enough && (
          <div className="alert alert-error">
            Insufficient wallet balance. {money(preview.total - preview.company.wallet_balance)} more is needed.{' '}
            {isAdmin ? 'Recharge the company wallet first.' : 'Please ask Giftkoo to recharge your wallet.'}
          </div>
        )}

        <div className="grid-2">
          <div>
            <div className="card">
              <h2>Recipients</h2>
              <div className="table-wrap">
                <table className="table">
                  <thead><tr><th>Name</th><th>Email</th><th className="right">Value</th></tr></thead>
                  <tbody>
                    {preview.recipients.slice(0, 100).map((r: any) => (
                      <tr key={r.email}><td>{r.name || '-'}</td><td>{r.email}</td><td className="right">{money(r.amount)}</td></tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {count > 100 && <p className="muted small mt">Showing first 100 of {count} recipients.</p>}
            </div>

            {preview.problems.length > 0 && (
              <div className="card">
                <h2>{preview.problems.length} row(s) will be skipped</h2>
                <div className="table-wrap">
                  <table className="table">
                    <thead><tr><th>Row</th><th>Details</th><th>Problem</th></tr></thead>
                    <tbody>
                      {preview.problems.map((p: any) => <tr key={p.line}><td>{p.line}</td><td>{p.text}</td><td>{p.reason}</td></tr>)}
                    </tbody>
                  </table>
                </div>
              </div>
            )}

            <div className="actions">
              {preview.enough && (
                <button className="btn btn-primary" disabled={sending} onClick={() => send()}>
                  {sending ? 'Sending… please wait' : `Confirm & send ${count} voucher(s)`}
                </button>
              )}
              <button className="btn" disabled={sending} onClick={() => setPreview(null)}>Back to form</button>
            </div>
          </div>

          <div className="card">
            <h2>Email preview <span className="muted small">(first recipient)</span></h2>
            <EmailFrame subject={preview.email.subject} html={preview.email.html} />
            <p className="muted small mt">Real code and PIN are generated when you confirm.</p>
          </div>
        </div>
      </>
    )
  }

  // ------------------------------------------------ form
  // Super admin sees all templates; ones made for a single company are only offered for that company.
  const templates = options.data.templates.filter((t: any) => !isAdmin || !t.company_id || String(t.company_id) === form.company_id)

  return (
    <>
      {title}
      <div className="tabs">
        <button className={mode === 'manual' ? 'active' : ''} onClick={() => setMode('manual')}>Manual (one employee)</button>
        <button className={mode === 'bulk' ? 'active' : ''} onClick={() => setMode('bulk')}>Bulk upload (CSV)</button>
      </div>

      <div className="card form-card">
        <form onSubmit={submit}>
          {isAdmin ? (
            <label>Company <small>(voucher value is deducted from this company's wallet)</small>
              <select value={form.company_id} onChange={(e) => setForm({ ...form, company_id: e.target.value, template_id: '' })}>
                <option value="">Giftkoo direct — no company, no wallet deduction</option>
                {options.data.companies.map((c: any) => <option key={c.id} value={c.id}>{c.name} — wallet {money(c.wallet_balance)}</option>)}
              </select>
            </label>
          ) : (
            <div className="hint">Wallet balance: <b>{money(options.data.balance)}</b></div>
          )}

          {mode === 'manual' ? (
            <>
              <div className="form-row">
                <label>Employee name
                  <input type="text" value={form.name} onChange={(e) => set('name', e.target.value)} maxLength={150} />
                </label>
                <label>Employee email
                  <input type="email" value={form.email} onChange={(e) => set('email', e.target.value)} required />
                </label>
              </div>
              <label>Voucher value (₹)
                <input type="number" value={form.amount} onChange={(e) => set('amount', e.target.value)} min={1} max={100000} step={1} required />
              </label>
            </>
          ) : (
            <>
              <div className="hint">
                CSV columns: <code>name, email, amount</code>. Maximum 1000 rows.{' '}
                <button type="button" className="link-button" onClick={() => downloadCsv('giftkoo-bulk-sample.csv', ['name', 'email', 'amount'], [['Rahul Sharma', 'rahul@example.com', 1000], ['Priya Verma', 'priya@example.com', 500]])}>
                  Download sample file
                </button>
                <br />If the <code>amount</code> column is empty, the value below is used for that employee.
              </div>
              <label>Recipient file (.csv)
                <input type="file" accept=".csv" onChange={chooseFile} />
              </label>
              {fileName && <p className="muted small">{fileName}: {fileRecipients.length} row(s) found.</p>}
              <label>Voucher value (₹) <small>(for rows without amount)</small>
                <input type="number" value={form.amount} onChange={(e) => set('amount', e.target.value)} min={1} max={100000} step={1} />
              </label>
            </>
          )}

          <div className="form-row">
            <label>Occasion <small>(optional)</small>
              <input type="text" value={form.occasion} onChange={(e) => set('occasion', e.target.value)} maxLength={120} placeholder="Diwali, Birthday, Great work…" />
            </label>
            <label>Email template
              <select value={form.template_id} onChange={(e) => set('template_id', e.target.value)}>
                <option value="">Default Giftkoo email</option>
                {templates.map((t: any) => <option key={t.id} value={t.id}>{t.name}</option>)}
              </select>
            </label>
          </div>
          <label>Personal message <small>(optional, shown in the email)</small>
            <textarea value={form.message} onChange={(e) => set('message', e.target.value)} maxLength={1000} />
          </label>
          <button className="btn btn-primary" disabled={previewing}>{previewing ? 'Checking…' : 'Preview'}</button>
        </form>
      </div>
    </>
  )
}
