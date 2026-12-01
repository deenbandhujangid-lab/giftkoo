// Brand list used on the home page and on the redeem page.
//   - brands come from the API a page at a time:  /api/brands?q=...&country=...&page=...
//   - the next page loads by itself when the user scrolls to the end of the list
//   - search by brand name and by country

import { useEffect, useRef, useState, type ReactNode } from 'react'
import { get, query } from '../../api'

/** One voucher value of a brand that is in stock. max_qty = how many can be taken at once. */
export type BrandOption = { amount: number; max_qty: number }
export type Brand = { id: number; name: string; category: string; country: string; color: string; terms: string | null; options: BrandOption[] }

export function BrandLogo({ brand }: { brand: Brand }) {
  return <div className="brand-logo" style={{ background: brand.color }}>{brand.name.charAt(0).toUpperCase()}</div>
}

/**
 * <BrandList options={(brand) => ...what to show under the brand name...} />
 * pickedId = brand that is selected right now (redeem page), shown with a coloured border.
 */
export default function BrandList({ options, pickedId }: { options: (brand: Brand) => ReactNode; pickedId?: number }) {
  const [typed, setTyped] = useState('')       // text in the search box
  const [search, setSearch] = useState('')     // text really searched (a moment after typing stops)
  const [country, setCountry] = useState('')
  const [page, setPage] = useState(1)

  const [brands, setBrands] = useState<Brand[]>([])
  const [countries, setCountries] = useState<string[]>([])
  const [hasMore, setHasMore] = useState(false)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const listEnd = useRef<HTMLDivElement>(null)

  // Wait until typing stops, then search from page 1.
  useEffect(() => {
    const timer = setTimeout(() => { setSearch(typed.trim()); setPage(1) }, 350)
    return () => clearTimeout(timer)
  }, [typed])

  // Load one page. Page 1 replaces the list, later pages are added to it.
  useEffect(() => {
    let stale = false // true when a newer search has started: this answer is then ignored
    setLoading(true)
    get('/brands' + query({ q: search, country, page }))
      .then((data) => {
        if (stale) return
        setBrands((old) => (page === 1 ? data.brands : [...old, ...data.brands.filter((b: Brand) => !old.some((o) => o.id === b.id))]))
        setHasMore(data.has_more)
        setCountries(data.countries)
        setError('')
        setLoading(false)
      })
      .catch((ex) => {
        if (stale) return
        setError(ex.message)
        setLoading(false)
      })
    return () => { stale = true }
  }, [search, country, page])

  // When the end of the list comes into view, load the next page.
  useEffect(() => {
    if (!hasMore || loading || !listEnd.current) return
    const watcher = new IntersectionObserver((entries) => { if (entries[0].isIntersecting) setPage((p) => p + 1) }, { rootMargin: '300px' })
    watcher.observe(listEnd.current)
    return () => watcher.disconnect()
  }, [hasMore, loading])

  const chooseCountry = (value: string) => {
    setCountry(value)
    setPage(1)
  }

  return (
    <>
      <div className="brand-search">
        <input type="search" placeholder="Search brand name" value={typed} onChange={(e) => setTyped(e.target.value)} aria-label="Search brand name" />
        <select value={country} onChange={(e) => chooseCountry(e.target.value)} aria-label="Country">
          <option value="">All countries</option>
          {countries.map((name) => <option key={name} value={name}>{name}</option>)}
        </select>
      </div>

      {error && <div className="alert alert-error">{error}</div>}
      {!loading && !error && brands.length === 0 && (
        <div className="card empty">{search || country ? 'No brands match your search.' : 'Brands will be listed here soon.'}</div>
      )}

      <div className="brand-grid">
        {brands.map((brand) => (
          <div className={'brand-card' + (pickedId === brand.id ? ' picked' : '')} key={brand.id}>
            <BrandLogo brand={brand} />
            <h3>{brand.name}</h3>
            <div className="muted small">{[brand.category, brand.country].filter(Boolean).join(' · ')}</div>
            <div className="chips">{options(brand)}</div>
          </div>
        ))}
      </div>

      <div ref={listEnd} className="list-end">{loading ? 'Loading brands…' : hasMore ? '' : brands.length > 12 ? 'You have seen all brands.' : ''}</div>
    </>
  )
}
