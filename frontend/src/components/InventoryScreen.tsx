import { apiFetch } from '../http'
import { useEffect, useState } from 'react'
import { ProductCard } from './ProductCard'
import { ProductQuickView } from './ProductQuickView'
import type { Product } from '../types'

const groups = [
  ['WALL_CLOCK', 'Đồng hồ treo tường'],
  ['BULLHORN_CLOCK', 'Đồng hồ vai bò'],
  ['OTHER', 'Khác'],
] as const

type InventoryScreenProps = {
  deviceId: string | null
  userId: number
  focusProductId?: number | null
}

export function InventoryScreen({ deviceId, userId, focusProductId = null }: InventoryScreenProps) {
  const [query, setQuery] = useState('')
  const [group, setGroup] = useState<string | null>(null)
  const [products, setProducts] = useState<Product[]>([])
  const [selected, setSelected] = useState<Product | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const controller = new AbortController()
    const timer = window.setTimeout(async () => {
      setLoading(true)
      setError('')
      const params = new URLSearchParams()
      if (query.trim()) params.set('q', query.trim())
      if (group) params.set('group', group)
      try {
        const response = await apiFetch(`/api/products?${params.toString()}`, {
          credentials: 'include',
          headers: deviceId ? { 'X-Device-Id': deviceId } : {},
          signal: controller.signal,
        })
        if (!response.ok) throw new Error('Không thể tải kho hàng.')
        const body = await response.json() as { data: Product[] }
        setProducts(body.data)
      } catch (fetchError) {
        if (!controller.signal.aborted) setError(fetchError instanceof Error ? fetchError.message : 'Không thể tải kho hàng.')
      } finally {
        if (!controller.signal.aborted) setLoading(false)
      }
    }, 160)

    return () => {
      window.clearTimeout(timer)
      controller.abort()
    }
  }, [deviceId, group, query])

  useEffect(() => {
    if (!focusProductId) return
    const controller = new AbortController()
    apiFetch(`/api/products/${focusProductId}`, { credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {}, signal: controller.signal })
      .then(async (response) => {
        if (response.ok) setSelected((await response.json() as { data: Product }).data)
      })
      .catch(() => undefined)

    return () => controller.abort()
  }, [deviceId, focusProductId])

  return <>
    <section className="search-panel inventory-search"><label htmlFor="inventory-search">Tìm trong kho</label><div className="search-input"><span>⌕</span><input id="inventory-search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Mã, tên, từ khóa…" /></div></section>
    <nav className="category-tabs" aria-label="Nhóm sản phẩm">{groups.map(([value, label]) => <button key={value} className={group === value ? 'active' : ''} type="button" aria-pressed={group === value} onClick={() => setGroup(group === value ? null : value)}>{label}</button>)}</nav>
    {error && <p className="error-text inventory-error">{error}</p>}
    {loading ? <div className="product-list" aria-label="Đang tải kho">{[1, 2, 3].map((item) => <div className="product-card skeleton-card" key={item} />)}</div> : products.length > 0 ? <div className="product-list">{products.map((product) => <ProductCard key={product.id} product={product} deviceId={deviceId} onOpen={setSelected} />)}</div> : <section className="empty-state inventory-empty"><div className="empty-icon">⌁</div><h2>{query ? 'Không tìm thấy sản phẩm' : 'Kho đang sẵn sàng'}</h2><p>{query ? 'Thử mã, tên hoặc từ khóa khác.' : 'Sản phẩm sẽ xuất hiện tại đây khi được nhập vào kho.'}</p></section>}
    <ProductQuickView product={selected} deviceId={deviceId} userId={userId} onClose={() => setSelected(null)} onUpdated={(updated) => { setProducts((items) => items.map((item) => item.id === updated.id ? updated : item)); setSelected(updated) }} />
  </>
}
