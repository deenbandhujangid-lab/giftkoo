// Super admin: brands employees can choose + the brand voucher codes kept in stock.
//   /admin/brands      -> list of brands, add / edit a brand   (Brands)
//   /admin/brands/:id  -> add voucher codes for one brand       (BrandStock)

import { useState, type ChangeEvent, type FormEvent } from 'react'
import { Link, useParams } from 'react-router-dom'
import { del, post, put } from '../../api'
import { COUNTRIES } from '../../countries'
import { Badge, LoadState, PageTitle, money, showDate, useAction, useLoad } from '../../ui'

const EMPTY = { id: 0, name: '', category: '', country: 'India', color: '#7256df', terms: '', status: 'active' }

export default function Brands() {
  const { data, error, reload } = useLoad('/admin/brands')
  const [form, setForm] = useState(EMPTY)
  const set = (field: string, value: string) => setForm({ ...form, [field]: value })

  const [save, saving] = useAction(() => (form.id ? put('/admin/brands/' + form.id, form) : post('/admin/brands', form)), () => {
    setForm(EMPTY)
    reload()
  })

  const submit = (event: FormEvent) => {
    event.preventDefault()
    save()
  }

  return (
    <>
      <PageTitle title="Brands & Stock" subtitle="Brands employees can choose, and the voucher codes available for each." />
      <LoadState data={data} error={error} />
      {data && (
        <div className="grid-side">
          <div className="card">
            <h2>Brands</h2>
            {data.brands.length === 0 ? (
              <div className="empty">No brands yet. Add the first brand on the right.</div>
            ) : (
              <div className="table-wrap">
                <table className="table">
                  <thead><tr><th>Brand</th><th>Country</th><th className="right">In stock</th><th className="right">Stock value</th><th className="right">Given out</th><th>Status</th><th></th></tr></thead>
                  <tbody>
                    {data.brands.map((b: any) => (
                      <tr key={b.id}>
                        <td><b>{b.name}</b><small>{b.category}</small></td>
                        <td>{b.country}</td>
                        <td className="right">{b.available > 0 ? b.available : <span className="badge badge-red">Out of stock</span>}</td>
                        <td className="right">{money(b.available_value)}</td>
                        <td className="right">{b.issued}</td>
                        <td><Badge status={b.status} /></td>
                        <td className="right nowrap">
                          <span className="actions end">
                            <Link className="btn btn-small btn-primary" to={'/admin/brands/' + b.id}>Manage stock</Link>
                            <button className="btn btn-small" onClick={() => setForm({ id: b.id, name: b.name, category: b.category, country: b.country, color: b.color, terms: b.terms ?? '', status: b.status })}>Edit</button>
                          </span>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>

          <div className="card">
            <h2>{form.id ? 'Edit brand' : 'New brand'}</h2>
            <form onSubmit={submit}>
              <label>Brand name
                <input type="text" value={form.name} onChange={(e) => set('name', e.target.value)} maxLength={120} required />
              </label>
              <div className="form-row">
                <label>Category
                  <input type="text" value={form.category} onChange={(e) => set('category', e.target.value)} maxLength={120} placeholder="Shopping, Food, Travel…" />
                </label>
                <label>Card colour
                  <input type="color" value={form.color} onChange={(e) => set('color', e.target.value)} />
                </label>
              </div>
              <label>Country <small>(people search brands by country on the website)</small>
                <select value={form.country} onChange={(e) => set('country', e.target.value)}>
                  {COUNTRIES.map((name) => <option key={name} value={name}>{name}</option>)}
                </select>
              </label>
              <label>How to use / terms <small>(shown to the employee and in the email)</small>
                <textarea value={form.terms} onChange={(e) => set('terms', e.target.value)} maxLength={2000} />
              </label>
              <label>Status
                <select value={form.status} onChange={(e) => set('status', e.target.value)}>
                  <option value="active">Active</option>
                  <option value="inactive">Inactive (hidden from employees)</option>
                </select>
              </label>
              <div className="actions">
                <button className="btn btn-primary" disabled={saving}>{form.id ? 'Save changes' : 'Add brand'}</button>
                {form.id > 0 && <button type="button" className="btn" onClick={() => setForm(EMPTY)}>Cancel</button>}
              </div>
            </form>
          </div>
        </div>
      )}
    </>
  )
}

export function BrandStock() {
  const { id } = useParams()
  const { data, error, reload } = useLoad(`/admin/brands/${id}/stock`)
  const [text, setText] = useState('')
  const [problems, setProblems] = useState<string[]>([])

  const [add, adding] = useAction(() => post(`/admin/brands/${id}/codes`, { text }), (result) => {
    setProblems(result.problems)
    setText('')
    reload()
  })
  const [remove, removing] = useAction((codeId: number) => del('/admin/codes/' + codeId), reload)

  /** A chosen CSV file is simply put into the text box, so it can be checked before adding. */
  const chooseFile = async (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0]
    if (file) setText(await file.text())
    event.target.value = ''
  }

  const submit = (event: FormEvent) => {
    event.preventDefault()
    add()
  }

  if (!data) return <LoadState data={data} error={error} />

  return (
    <>
      <PageTitle title={`${data.brand.name} — voucher stock`} subtitle="Brand voucher codes you bought from the brand / supplier. One is given out on every redemption." />
      <p><Link to="/admin/brands">← All brands</Link></p>
      <div className="grid-2">
        <div>
          <div className="card">
            <h2>Stock by value</h2>
            {data.summary.length === 0 ? (
              <div className="empty">No codes added yet. Employees cannot choose this brand until stock is added.</div>
            ) : (
              <table className="table">
                <thead><tr><th>Value</th><th className="right">Available</th><th className="right">Expired</th><th className="right">Given to employees</th></tr></thead>
                <tbody>
                  {data.summary.map((s: any) => (
                    <tr key={s.amount}><td><b>{money(s.amount)}</b></td><td className="right">{s.available}</td><td className="right">{s.expired ?? 0}</td><td className="right">{s.issued}</td></tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>

          <div className="card">
            <h2>Codes <span className="muted small">(latest 300 — only the last 4 characters are shown)</span></h2>
            {data.codes.length === 0 ? (
              <div className="empty">Empty.</div>
            ) : (
              <div className="table-wrap">
                <table className="table">
                  <thead><tr><th>Code</th><th>Value</th><th>Valid till</th><th>Status</th><th></th></tr></thead>
                  <tbody>
                    {data.codes.map((c: any) => (
                      <tr key={c.id}>
                        <td className="mono">••••{c.code_end}</td>
                        <td>{money(c.amount)}</td>
                        <td>{showDate(c.expires_at, false)}</td>
                        <td><Badge status={c.expired ? 'expired' : c.status} /></td>
                        <td className="right">
                          {c.status === 'available' && (
                            <button className="btn btn-small btn-danger" disabled={removing} onClick={() => window.confirm('Remove this code from stock?') && remove(c.id)}>Remove</button>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>

        <div className="card">
          <h2>Add voucher codes</h2>
          <div className="hint">
            One voucher per line: <code>amount,code,pin,expiry</code><br />
            PIN and expiry are optional. Expiry format <code>YYYY-MM-DD</code>.<br />
            Example: <code>500,AMZN-1234-5678,4521,2027-12-31</code>
          </div>
          <form onSubmit={submit}>
            <label>Paste codes
              <textarea className="mono tall" value={text} onChange={(e) => setText(e.target.value)} placeholder="500,CODE-0001,1234,2027-12-31" required />
            </label>
            <label>or load them from a CSV file in the same format
              <input type="file" accept=".csv,.txt" onChange={chooseFile} />
            </label>
            <button className="btn btn-primary" disabled={adding}>Add to stock</button>
          </form>
          {problems.length > 0 && (
            <div className="alert alert-error mt">
              {problems.length} line(s) were not added:
              <ul>{problems.slice(0, 20).map((p) => <li key={p}>{p}</li>)}</ul>
            </div>
          )}
        </div>
      </div>
    </>
  )
}
