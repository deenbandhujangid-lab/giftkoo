// Voucher email templates — used by both panels. `base` is '/admin' or '/company'.
// Super admin: templates for all companies or one company, can edit everything.
// Company:     can use Giftkoo templates (read only) and create / edit its own.

import { useState, type FormEvent } from 'react'
import { post, put } from '../../api'
import { Badge, LoadState, PageTitle, useAction, useLoad } from '../../ui'

const EMPTY = { id: 0, name: '', subject: '', body: '', company_id: '' }

export default function Templates({ base }: { base: '/admin' | '/company' }) {
  const isAdmin = base === '/admin'
  const { data, error, reload } = useLoad(base + '/templates')
  const [form, setForm] = useState<typeof EMPTY | null>(null) // null = show a new template with the default text
  const current = form ?? { ...EMPTY, body: data?.defaultBody ?? '' }
  const set = (field: string, value: string) => setForm({ ...current, [field]: value })

  const done = () => { setForm(null); reload() }
  const [save, saving] = useAction(() => (current.id ? put(`${base}/templates/${current.id}`, current) : post(base + '/templates', current)), done)
  const [toggle, toggling] = useAction((id: number) => post(`${base}/templates/${id}/toggle`), reload)

  const submit = (event: FormEvent) => {
    event.preventDefault()
    save()
  }

  return (
    <>
      <PageTitle title="Email Templates" subtitle="The wording of the voucher email employees receive. Code, PIN and redeem button are always added automatically." />
      <LoadState data={data} error={error} />
      {data && (
        <div className="grid-side">
          <div className="card">
            <h2>Templates</h2>
            {data.templates.length === 0 && <div className="empty">No templates yet. The default Giftkoo email is used.</div>}
            {data.templates.length > 0 && (
              <div className="table-wrap">
                <table className="table">
                  <thead><tr><th>Name</th><th>Subject</th><th>{isAdmin ? 'Available to' : 'Created by'}</th><th>Status</th><th></th></tr></thead>
                  <tbody>
                    {data.templates.map((t: any) => (
                      <tr key={t.id}>
                        <td><b>{t.name}</b></td>
                        <td>{t.subject}</td>
                        <td>
                          {isAdmin ? <>{t.company_name ?? 'All companies'}<small>{t.owner === 'company' ? 'created by company' : 'Giftkoo template'}</small></> : t.owner === 'company' ? 'Your company' : 'Giftkoo'}
                        </td>
                        <td><Badge status={t.status} /></td>
                        <td className="right nowrap">
                          {t.can_edit ? (
                            <span className="actions end">
                              <button className="btn btn-small" onClick={() => setForm({ id: t.id, name: t.name, subject: t.subject, body: t.body, company_id: String(t.company_id ?? '') })}>Edit</button>
                              <button className="btn btn-small" disabled={toggling} onClick={() => toggle(t.id)}>{t.status === 'active' ? 'Disable' : 'Enable'}</button>
                            </span>
                          ) : (
                            <span className="muted small">Read only</span>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>

          <div className="card">
            <h2>{current.id ? 'Edit template' : 'New template'}</h2>
            <form onSubmit={submit}>
              <label>Template name
                <input type="text" value={current.name} onChange={(e) => set('name', e.target.value)} maxLength={120} placeholder="Diwali wishes" required />
              </label>
              {isAdmin && (
                <label>Available to
                  <select value={current.company_id} onChange={(e) => set('company_id', e.target.value)}>
                    <option value="">All companies</option>
                    {data.companies.map((c: any) => <option key={c.id} value={c.id}>Only {c.name}</option>)}
                  </select>
                </label>
              )}
              <label>Email subject
                <input type="text" value={current.subject} onChange={(e) => set('subject', e.target.value)} maxLength={200} placeholder="A gift for you from {{company_name}}" required />
              </label>
              <label>Message
                <textarea className="tall" value={current.body} onChange={(e) => set('body', e.target.value)} maxLength={5000} required />
              </label>
              <div className="hint">
                You can use these words — they are replaced for each employee:
                {Object.entries(data.placeholders).map(([key, label]) => (
                  <div key={key}><code>{`{{${key}}}`}</code> {String(label)}</div>
                ))}
              </div>
              <div className="actions">
                <button className="btn btn-primary" disabled={saving}>{current.id ? 'Save changes' : 'Create template'}</button>
                {current.id > 0 && <button type="button" className="btn" onClick={() => setForm(null)}>Cancel</button>}
              </div>
            </form>
            <p className="muted small mt">Tip: use “Send Voucher → Preview” to see exactly how the email will look.</p>
          </div>
        </div>
      )}
    </>
  )
}
