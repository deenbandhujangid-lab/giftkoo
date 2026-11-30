// Super admin: create / edit companies. Creating a company also creates its login.

import { useState, type ChangeEvent, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { post, put, query } from '../../api'
import { Badge, LoadState, PageTitle, money, useAction, useLoad, useNotify } from '../../ui'

const EMPTY = { id: 0, name: '', email: '', phone: '', gst: '', status: 'active', password: '', logo: '' }

export default function Companies() {
  const notify = useNotify()
  const [search, setSearch] = useState('')
  const [q, setQ] = useState('')
  const { data, error, reload } = useLoad('/admin/companies' + query({ q }))
  const [form, setForm] = useState(EMPTY)
  const [formNo, setFormNo] = useState(0) // changes after every save, so the form (and its file box) starts empty again
  const [created, setCreated] = useState('') // login details of a new company stay on screen until closed
  const set = (field: string, value: string) => setForm({ ...form, [field]: value })

  const [save, saving] = useAction(
    async () => {
      const result = form.id ? await put('/admin/companies/' + form.id, form) : await post('/admin/companies', form)
      if (!form.id) {
        setCreated(result.message)
        return {} // no small popup: the message is shown in the box above the list
      }
      return result
    },
    () => { setForm(EMPTY); setFormNo(formNo + 1); reload() },
  )

  /** The logo is sent to the server as text ("data:image/png;base64,..."). */
  const chooseLogo = (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0]
    if (!file) return set('logo', '')
    if (file.size > 1024 * 1024) {
      notify('error', 'Logo must be up to 1 MB.')
      event.target.value = ''
      return
    }
    const reader = new FileReader()
    reader.onload = () => set('logo', String(reader.result))
    reader.readAsDataURL(file)
  }

  const submit = (event: FormEvent) => {
    event.preventDefault()
    save()
  }

  return (
    <>
      <PageTitle title="Companies" subtitle="Create companies, manage their login and see wallet balance." />
      {created && (
        <div className="alert alert-success">
          {created} <button className="link-button" onClick={() => setCreated('')}>Close</button>
        </div>
      )}
      <div className="grid-side">
        <div className="card">
          <div className="card-head">
            <h2>All companies {data && `(${data.companies.length})`}</h2>
            <form className="filter" onSubmit={(e) => { e.preventDefault(); setQ(search) }}>
              <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search name or email" />
              <button className="btn">Search</button>
            </form>
          </div>
          <LoadState data={data} error={error} />
          {data?.companies.length === 0 && <div className="empty">No companies found.</div>}
          {data?.companies.length > 0 && (
            <div className="table-wrap">
              <table className="table">
                <thead><tr><th>Company</th><th className="right">Wallet</th><th className="right">Vouchers</th><th>Status</th><th></th></tr></thead>
                <tbody>
                  {data.companies.map((c: any) => (
                    <tr key={c.id}>
                      <td>
                        {c.logo && <img className="company-logo" src={c.logo} alt="" />}
                        <b>{c.name}</b>
                        <small>{c.email}</small>
                        <small>{c.phone}{c.gst && ` · GST ${c.gst}`}</small>
                      </td>
                      <td className="right"><b>{money(c.wallet_balance)}</b></td>
                      <td className="right"><Link to={`/admin/vouchers?company=${c.id}`}>{c.vouchers}</Link></td>
                      <td><Badge status={c.status} /></td>
                      <td className="right nowrap">
                        <span className="actions end">
                          <button className="btn btn-small" onClick={() => setForm({ ...EMPTY, id: c.id, name: c.name, email: c.email, phone: c.phone, gst: c.gst, status: c.status })}>Edit</button>
                          <Link className="btn btn-small" to={`/admin/recharge?company=${c.id}`}>Recharge</Link>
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
          <h2>{form.id ? 'Edit company' : 'New company'}</h2>
          <form onSubmit={submit} key={`${form.id}-${formNo}`}>
            <label>Company name
              <input type="text" value={form.name} onChange={(e) => set('name', e.target.value)} maxLength={150} required />
            </label>
            <label>Company email <small>(used for login and recharge emails)</small>
              <input type="email" value={form.email} onChange={(e) => set('email', e.target.value)} required />
            </label>
            <div className="form-row">
              <label>Contact number
                <input type="text" value={form.phone} onChange={(e) => set('phone', e.target.value)} maxLength={30} required />
              </label>
              <label>GST number <small>(optional)</small>
                <input type="text" value={form.gst} onChange={(e) => set('gst', e.target.value)} maxLength={30} />
              </label>
            </div>
            <label>Logo <small>(optional — PNG / JPG / WEBP, max 1 MB)</small>
              <input type="file" accept=".png,.jpg,.jpeg,.webp" onChange={chooseLogo} />
            </label>
            <label>Login password <small>{form.id ? '(leave empty to keep the current password)' : '(leave empty to create one automatically)'}</small>
              <input type="text" value={form.password} onChange={(e) => set('password', e.target.value)} minLength={8} autoComplete="off" />
            </label>
            <label>Status
              <select value={form.status} onChange={(e) => set('status', e.target.value)}>
                <option value="active">Active</option>
                <option value="inactive">Inactive (company cannot login)</option>
              </select>
            </label>
            <div className="actions">
              <button className="btn btn-primary" disabled={saving}>{form.id ? 'Save changes' : 'Create company'}</button>
              {form.id > 0 && <button type="button" className="btn" onClick={() => setForm(EMPTY)}>Cancel</button>}
            </div>
          </form>
        </div>
      </div>
    </>
  )
}
