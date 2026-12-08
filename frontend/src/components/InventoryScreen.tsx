import {LotManager} from './LotManager'
import { Icon } from './Icon'
import { ProductEntry } from './ProductEntry'
import { apiFetch } from '../http'
import { useEffect, useRef, useState } from 'react'
import { ProductCard } from './ProductCard'
import { ProductQuickView } from './ProductQuickView'
import { ProductImageViewer } from './ProductImageViewer'
import type { Product } from '../types'

const groups = [
  ['WALL_CLOCK', 'Đồng hồ treo tường'],
  ['BULLHORN_CLOCK', 'Đồng hồ vai bò'],
  ['OTHER', 'Khác'],
] as const

type InventoryScreenProps = {
  canSell:boolean
  refreshVersion: number
  deviceId: string | null
  userId: number
  role: string
  userName: string
  focusProductId?: number | null
}

export function InventoryScreen({ canSell, refreshVersion, deviceId, userId, role, userName, focusProductId = null }: InventoryScreenProps) {
  const [query, setQuery] = useState('')
  const [advancedOpen,setAdvancedOpen]=useState(false)
  const [advanced,setAdvanced]=useState<Record<string,string>>({})
  const [work,setWork]=useState('')
  const [sort, setSort] = useState('')
  const sentinel=useRef<HTMLDivElement>(null)
  const paging=useRef(false)
  const dataset=useRef('')
  const [hasMore,setHasMore]=useState(false)
  const [retry,setRetry]=useState(0)
  const [page, setPage] = useState(1)
  const [group, setGroup] = useState<string | null>(null)
  const [products, setProducts] = useState<Product[]>([])
  const [selected, setSelected] = useState<Product | null>(null)
  const [imageProduct, setImageProduct] = useState<Product | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const controller = new AbortController()
    const timer = window.setTimeout(async () => {
      const key=JSON.stringify([advanced,deviceId,group,query,sort,work,refreshVersion])
      if(dataset.current!==key){
        dataset.current=key
        setProducts([])
        setHasMore(false)
        if(page!==1){setPage(1);return}
      }
      paging.current=true
      setLoading(true)
      setError('')
      const params = new URLSearchParams()
      if (query.trim()) params.set('q', query.trim())
      const [field,direction] = sort.split(':')
      if (field) {params.set('sort',field);params.set('direction',direction)}
      params.set('page',String(page))
      Object.entries(advanced).forEach(([key,value])=>{if(value)params.set(key,value)})
      if(work) params.set('work',work)
      if (group) params.set('group', group)
      try {
        const response = await apiFetch(`/api/products?${params.toString()}`, {
          credentials: 'include',
          headers: deviceId ? { 'X-Device-Id': deviceId } : {},
          signal: controller.signal,
        })
        if (!response.ok) throw new Error('Không thể tải kho hàng.')
        const body = await response.json() as { data: Product[] }
        if(controller.signal.aborted)return
        setProducts(previous=>page===1?body.data:[...previous,...body.data.filter(item=>!previous.some(existing=>existing.id===item.id))])
        setHasMore(body.data.length===50)
      } catch (fetchError) {
        if (!controller.signal.aborted) setError(fetchError instanceof Error ? fetchError.message : 'Không thể tải kho hàng.')
      } finally {
        if (!controller.signal.aborted) {paging.current=false;setLoading(false)}
      }
    }, 160)

    return () => {
      window.clearTimeout(timer)
      controller.abort()
    }
  }, [advanced, deviceId, group, query, sort, work, page, refreshVersion, retry])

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

  useEffect(()=>{
    const node=sentinel.current
    if(!node||loading||error||!hasMore||selected||imageProduct)return
    const observer=new IntersectionObserver(entries=>{
      if(entries[0]?.isIntersecting&&!paging.current){
        paging.current=true
        setPage(current=>current+1)
      }
    },{rootMargin:'300px'})
    observer.observe(node)
    return ()=>observer.disconnect()
  },[loading,error,hasMore,selected,imageProduct])

  return <>
    <section className="stock-filters" aria-label="Tìm và lọc sản phẩm">
      <div className="search-input">
        <Icon name="search"/>
        <input id="inventory-search" aria-label="Tìm trong kho" type="search" enterKeyHint="search"
          value={query} placeholder="Tìm trong kho theo mã, tên…"
          onChange={event => {setPage(1);setQuery(event.target.value)}} />
        <button type="button" className="advanced-search-toggle" aria-label="Tìm kiếm nâng cao" title="Tìm kiếm nâng cao" aria-expanded={advancedOpen} aria-controls="advanced-search" onClick={()=>setAdvancedOpen(!advancedOpen)}>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
          {Object.values(advanced).some(Boolean)&&<i/>}
        </button>
      </div>
      {advancedOpen&&<section id="advanced-search" className="advanced-search"><div className="product-edit-form">
        {(['rod_count','hammer_count'] as const).map(field=><label key={field}>{field==='rod_count'?'Số côn':'Số búa'}<select value={advanced[field]??''} onChange={e=>{setPage(1);setAdvanced({...advanced,[field]:e.target.value})}}><option value="">Tất cả</option>{Array.from({length:20},(_,i)=><option key={i} value={i+1}>{i+1}</option>)}</select></label>)}
        <label>Vị trí<select value={advanced.location_code??''} onChange={e=>{setPage(1);setAdvanced({...advanced,location_code:e.target.value})}}><option value="">Tất cả</option>{Object.entries({STORE:'Cửa hàng',CASE_WORK:'Kho làm vỏ',SERVICE_QUEUE:'Kho chờ bảo dưỡng',TRANSIT:'Đang vận chuyển',OTHER:'Khác'}).map(([key,label])=><option key={key} value={key}>{label}</option>)}</select></label>
        {['min_price','max_price'].map(field=><label key={field}>{field==='min_price'?'Giá thu từ (₫)':'Giá thu đến (₫)'}<input type="number" min="0" inputMode="numeric" value={advanced[field]??''} onChange={e=>{setPage(1);setAdvanced({...advanced,[field]:e.target.value})}}/></label>)}
        <button type="button" onClick={()=>{setAdvanced({});setPage(1)}}>Xóa bộ lọc nâng cao</button>
      </div></section>}
      <nav className="stock-groups" aria-label="Nhóm sản phẩm">
        <button type="button" aria-pressed={!group} onClick={()=>{setGroup(null);setPage(1)}}>Tất cả</button>
        {groups.map(([value,label]) => <button key={value} type="button" aria-label={label} aria-pressed={group === value}
          onClick={()=>{setGroup(group === value ? null : value);setPage(1)}}>{label.replace('Đồng hồ ', '')}</button>)}
      </nav>
      <div className="stock-selects">
    <label >Hiển thị<select value={work} onChange={e=>{setWork(e.target.value);setPage(1)}}><option value="">Tất cả trong kho</option><option value="held">Hàng tôi giữ</option>{['OWNER','ACCOUNTANT'].includes(role)&&<option value="incomplete">Thiếu thông tin</option>}</select></label>
    <label >Sắp xếp <select value={sort} onChange={e=>{setSort(e.target.value);setPage(1)}}><option value="">Mới cập nhật</option>{Object.entries({collection_price:'Giá thu',rod_count:'Số côn',hammer_count:'Số búa',arrived_on:'Ngày nhập'}).flatMap(([key,label])=>['asc','desc'].map(dir=><option key={key+dir} value={key+':'+dir}>{label} {dir==='asc'?'↑':'↓'}</option>))}</select></label>
      </div>
    </section>
    {(['OWNER','ACCOUNTANT'].includes(role)) && <div className="stock-tools"><LotManager/><ProductEntry saved={product => {setProducts(items => [product, ...items]); setSelected(product)}}/></div>}
    {error && <p className="error-text inventory-error">{error}</p>}
    {loading && products.length===0 ? <div className="product-list" aria-label="Đang tải kho">{[1, 2, 3].map((item) => <div className="product-card skeleton-card" key={item} />)}</div> : products.length > 0 ? <div className="product-list">{products.map((product) => <ProductCard key={product.id} product={product} deviceId={deviceId} onOpen={setSelected} onOpenImage={setImageProduct} />)}</div> : <section className="empty-state inventory-empty"><div className="empty-icon">⌁</div><h2>{query ? 'Không tìm thấy sản phẩm' : 'Kho đang sẵn sàng'}</h2><p>{query ? 'Thử mã, tên hoặc từ khóa khác.' : 'Sản phẩm sẽ xuất hiện tại đây khi được nhập vào kho.'}</p></section>}
    <div ref={sentinel} aria-live="polite">{loading&&products.length>0?'Đang tải thêm…':''}{error&&<button type="button" onClick={()=>setRetry(n=>n+1)}>Thử tải lại</button>}</div>
    <ProductQuickView canSell={canSell} key={selected?.id ?? "none"} product={selected} deviceId={deviceId} userId={userId} userName={userName} role={role} onClose={() => setSelected(null)} onUpdated={(updated) => { setProducts((items) => items.map((item) => item.id === updated.id ? updated : item)); setSelected(updated) }} />
    <ProductImageViewer product={imageProduct} deviceId={deviceId} canEdit={(imageProduct?.editable_fields ?? []).includes('cover_media_id')} onReplace={async (media) => {
      if (!imageProduct) return
      const response = await apiFetch(`/api/products/${imageProduct.id}`, { method: 'PATCH', credentials: 'include', headers: { 'Content-Type': 'application/json', ...(deviceId ? { 'X-Device-Id': deviceId } : {}) }, body: JSON.stringify({ cover_media_id: media.id }) })
      if (!response.ok) throw new Error('Không thể gắn ảnh mới vào sản phẩm.')
      const updated = { ...imageProduct, cover_media_id: media.id }
      setImageProduct(updated)
      setProducts((items) => items.map((item) => item.id === updated.id ? updated : item))
    }} onClose={() => setImageProduct(null)} />
  </>
}
