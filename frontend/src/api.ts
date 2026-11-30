// The one place that talks to the backend. Every page uses these helpers.
//   const data = await get('/admin/companies')
//   await post('/admin/recharge', { company_id: 1, amount: 5000 })
// On an error they throw, and error.message is text that can be shown to the user.

async function request(method: string, path: string, body?: unknown) {
  const response = await fetch('/api' + path, {
    method,
    headers: { 'Content-Type': 'application/json' },
    body: method === 'GET' ? undefined : JSON.stringify(body ?? {}),
  })
  const data = await response.json().catch(() => ({}))

  if (!response.ok) {
    // Login expired while working in a panel: go back to the login page.
    if (response.status === 401 && !path.startsWith('/auth')) {
      window.location.href = '/login'
    }
    throw new Error(data.error || 'Something went wrong. Please try again.')
  }
  return data
}

export const get = (path: string) => request('GET', path)
export const post = (path: string, body?: unknown) => request('POST', path, body)
export const put = (path: string, body?: unknown) => request('PUT', path, body)
export const del = (path: string) => request('DELETE', path)

/** Build "?q=abc&status=active" from an object, skipping empty values. */
export function query(params: Record<string, string | number | undefined>) {
  const search = new URLSearchParams()
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== '') search.set(key, String(value))
  }
  const text = search.toString()
  return text ? '?' + text : ''
}
