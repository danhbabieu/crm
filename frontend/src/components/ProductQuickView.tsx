import {LotSelect} from './LotManager'
import {StockLocation} from './StockLocation'
import { maintenanceLabel, caseLabel } from '../productMaintenance'
import { HoldDays, RemainingDays } from './HoldDays'
import { ProductComments } from './ProductComments'
import { CountSelect } from './ProductEntry'
import { apiFetch } from '../http'
import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { MediaThumbnail } from './MediaThumbnail'
import { OrderSheet } from './OrderSheet'
import { MediaUpload } from './MediaUpload'
import { ProductImageViewer } from './ProductImageViewer'
import { Icon } from './Icon'
import type { Product } from '../types'

type ProductQuickViewProps = {
  canSell:boolean
  product: Product | null
  deviceId: string | null
  onClose: () => void
  onUpdated: (product: Product) => void
  userId: number
  role: string
  userName: string
}

const productGroups = [
  ['WALL_CLOCK', 'Đồng hồ treo tường'],
  ['BULLHORN_CLOCK', 'Đồng hồ vai bò'],
  ['OTHER', 'Khác'],
] as const

const statusLabels: Record<Product['status'], string> = {
  AVAILABLE: 'Đang bán',
  RESERVED: 'Tạm chốt',
  CONFIRMED: 'Đã chốt',
  SOLD: 'Đã bán',
  STOPPED: 'Dừng bán',
  RETURNED: 'Hàng hoàn',
}
const currency = new Intl.NumberFormat('vi-VN')
const priceFields = [
  ['listing_price', 'Giá đăng'],
  ['collection_price', 'Giá thu'],
  ['purchase_price', 'Giá nhập'],
] as const

function dimensionInputValue(dimensions: Product['dimensions']): string {
  if (!dimensions) return ''
  if (typeof dimensions.raw === 'string') return dimensions.raw
  return JSON.stringify(dimensions)
}

export function ProductQuickView({ canSell, product, deviceId, onClose, onUpdated, userId, role, userName }: ProductQuickViewProps) {
  const [technician, setTechnician] = useState('')
  const [people,setPeople] = useState<{id:number;name:string}[]>([])
  const [error, setError] = useState('')
  const [choosingDays,setChoosingDays] = useState(false)
  const [reserveBusy, setReserveBusy] = useState(false)
  const [orderOpen, setOrderOpen] = useState(false)
  const [editingDetails, setEditingDetails] = useState(false)
  const [savingDetails, setSavingDetails] = useState(false)
  const [imageViewerOpen, setImageViewerOpen] = useState(false)
  const [loadedPriceHistory, setLoadedPriceHistory] = useState<Product['price_history']>()
  const canEditPrices = product?.can_edit_prices === true
  const productId = product?.id

  useEffect(() => {
    if (!productId) return
    const controller = new AbortController()
    apiFetch(`/api/products/${productId}`, { signal: controller.signal, cache: 'no-store' })
      .then(async response => {
        if (!response.ok) throw new Error()
        const { data } = await response.json() as { data: Product }
        if (!controller.signal.aborted) setLoadedPriceHistory(data.price_history ?? [])
      })
      .catch(() => {
        if (!controller.signal.aborted) setError('Không tải được lịch sử giá.')
      })
    return () => controller.abort()
  }, [productId, product?.price_history])
  useEffect(() => {
    if (!product) return
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape' && !choosingDays) onClose()
    }
    window.addEventListener('keydown', onKeyDown)
    return () => window.removeEventListener('keydown', onKeyDown)
  }, [onClose, product, choosingDays])

  useEffect(() => {
    if (!editingDetails || !product?.can_update_spa) return
    const controller = new AbortController()
    apiFetch('/api/inventory/technicians',{signal:controller.signal}).then(async r=>{
      if (!r.ok) throw new Error()
      setPeople((await r.json()).data)
    }).catch(()=>{if (!controller.signal.aborted) setError('Không tải được danh sách người bảo dưỡng.')})
    return ()=>controller.abort()
  },[editingDetails,product?.can_update_spa])

  if (!product) return null
  const currentProduct = product
  const editableFields = new Set(product.editable_fields ?? [])
  const basicFields = ['accessories','lot_id','name', 'dimensions', 'rod_count', 'hammer_count', 'group', 'type', 'description']
  const canEditBasicFields = basicFields.some((field) => editableFields.has(field))
  const visiblePrices = [
    ...(product.listing_price != null ? [{ label: 'Giá đăng', value: product.listing_price }] : []),
    ...(product.collection_price != null ? [{ label: 'Giá thu', value: product.collection_price }] : []),
  ]
  const canReleaseReservation = product.status === 'RESERVED' && (product.seller_id === userId || role === 'OWNER' || role === 'ACCOUNTANT')
  const hasQuickActions = product.status === 'AVAILABLE' || canReleaseReservation

  async function reserve(days: number, seller: {id:number;name:string}|null): Promise<void> {
    setReserveBusy(true)
    setError('')
    try {
    const response = await apiFetch(`/api/products/${currentProduct.id}/reserve`, { method: 'POST', credentials: 'include', headers: { 'Content-Type':'application/json', ...(deviceId ? { 'X-Device-Id': deviceId } : {}) }, body: JSON.stringify({days,...(seller ? {seller_id:seller.id} : {})}) })
    if (response.ok) {
      const {data} = await response.json()
      onUpdated({...currentProduct,reservation_expires_at:data.expires_at,status:'RESERVED',seller_id:data.user_id,status_by:data.holder,reserved_by:data.holder})
    } else setError((await response.json()).message || 'Không thể tạm chốt.')

    } catch {setError('Không gửi được yêu cầu tạm chốt.')} finally {setReserveBusy(false);setChoosingDays(false)}
  }

  async function release(): Promise<void> {
    setReserveBusy(true)
    setError('')
    const response = await apiFetch(`/api/products/${currentProduct.id}/reserve`, { method: 'DELETE', credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    if (response.ok) onUpdated({ ...currentProduct, status: 'AVAILABLE', seller_id: null, reserved_by: null, status_by: null })
    else setError('Không thể bỏ tạm chốt. Vui lòng tải lại sản phẩm.')
    setReserveBusy(false)
  }

  async function setCoverMedia(media: { id: string }): Promise<void> {
    const response = await apiFetch(`/api/products/${currentProduct.id}`, {
      method: 'PATCH',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json', ...(deviceId ? { 'X-Device-Id': deviceId } : {}) },
      body: JSON.stringify({ cover_media_id: media.id }),
    })
    if (!response.ok) {
      setError('Ảnh đã tải lên nhưng chưa gắn được vào sản phẩm. Vui lòng thử lại.')
      return
    }
    onUpdated({ ...currentProduct, cover_media_id: media.id })
    setError('')
  }

  async function saveBasicDetails(event: FormEvent<HTMLFormElement>): Promise<void> {
    event.preventDefault()
    setSavingDetails(true)
    setError('')
    const formData = new FormData(event.currentTarget)
    const dimensionText = String(formData.get('dimensions') ?? '').trim()
    let dimensions: Record<string, unknown> | null = null
    if (dimensionText) {
      try {
        const parsed: unknown = JSON.parse(dimensionText)
        dimensions = typeof parsed === 'object' && parsed !== null && !Array.isArray(parsed) ? parsed as Record<string, unknown> : { raw: dimensionText }
      } catch {
        dimensions = { raw: dimensionText }
      }
    }
    const numberOrNull = (name: string): number | null => {
      const value = String(formData.get(name) ?? '').trim()
      return value === '' ? null : Number(value)
    }
    const body: Record<string, unknown> = {}
    if (currentProduct.can_update_spa) {
      const done = formData.has('case_done')
      if (done !== (currentProduct.body_status === 'DA_SPA')) body.case_done = done
      const technician = formData.get('technician_id')
      if (technician !== null && technician !== 'unknown' && (Number(technician) || null) !== (currentProduct.maintenance_person?.id ?? null)) body.technician_id = Number(technician) || null
      const payment = formData.get('maintenance_paid')
      if (technician && payment !== null && (payment === 'yes') !== (Number(technician) === currentProduct.maintenance_person?.id && !!currentProduct.maintenance_paid)) {
        body.maintenance_paid = payment === 'yes'
        body.expected_movement_id = currentProduct.movement_event_id ?? null
      }
      if (formData.get('notify_id')) body.notify_id = Number(formData.get('notify_id'))
      if (technician === '' && currentProduct.movement_status === 'DA_BAO_DUONG') body.technician_id = null
    }
    if (formData.has('parts')) body.accessories=String(formData.get('parts')).split(',').map(v=>v.trim()).filter(Boolean)
    if (formData.get('lot_id') && Number(formData.get('lot_id'))!==currentProduct.lot_id) body.lot_id=Number(formData.get('lot_id'))
    if (editableFields.has('name')) body.name = String(formData.get('name') ?? '').trim()
    if (editableFields.has('dimensions')) body.dimensions = dimensions
    if (editableFields.has('rod_count') && formData.has('rod_count') && numberOrNull('rod_count') !== currentProduct.rod_count) body.rod_count = numberOrNull('rod_count')
    if (editableFields.has('hammer_count') && formData.has('hammer_count') && numberOrNull('hammer_count') !== currentProduct.hammer_count) body.hammer_count = numberOrNull('hammer_count')
    if (editableFields.has('group')) body.group = String(formData.get('group') ?? '')
    if (editableFields.has('type')) body.type = String(formData.get('type') ?? '').trim() || null
    if (editableFields.has('description')) body.description = String(formData.get('description') ?? '').trim() || null

    if (canEditPrices) {
      for (const [field] of priceFields) {
        const value = numberOrNull(field)
        if (value !== (currentProduct[field] ?? null)) body[field] = value
      }
      const note = String(formData.get('price_note') ?? '').trim()
      if (note && !priceFields.some(([field]) => field in body)) {
        setError('Hãy đổi giá trước khi lưu ghi chú giá.')
        setSavingDetails(false)
        return
      }
      if (note) body.price_note = note
    }

    if (!Object.keys(body).length) {setSavingDetails(false);setEditingDetails(false);return}
    try {
      const response = await apiFetch(`/api/products/${currentProduct.id}`, {
        method: 'PATCH',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json', ...(deviceId ? { 'X-Device-Id': deviceId } : {}) },
        body: JSON.stringify(body),
      })
      if (!response.ok) throw new Error('Không thể lưu thông tin sản phẩm.')
      const result = await response.json() as { data: Product }
      onUpdated(result.data)
      setEditingDetails(false)
    } catch (saveError) {
      setError(saveError instanceof Error ? saveError.message : 'Không thể lưu thông tin sản phẩm.')
    } finally {
      setSavingDetails(false)
    }
  }

  return <div className="sheet-backdrop" role="presentation" onClick={onClose}>
    <section className="product-sheet" role="dialog" aria-modal="true" aria-label={`Thông tin ${product.code}`} onClick={(event) => event.stopPropagation()}>
      <div className="sheet-handle" />
      <div className="sheet-heading"><div className="sheet-heading-copy"><p className="eyebrow">{product.status_by?.name ? product.status_by.name+' '+statusLabels[product.status].toLocaleLowerCase('vi') : statusLabels[product.status]}{product.status === 'RESERVED' && <RemainingDays expiry={product.reservation_expires_at}/>}</p><h2>{product.code}</h2><p className="muted">{product.name}</p></div>
        <button className="icon-button sheet-close" type="button" onClick={onClose} aria-label="Đóng chi tiết sản phẩm" title="Đóng"><Icon name="close" /></button>
      </div>
      {error && <p className="error-text">{error}</p>}
      {!editingDetails && <div className="product-overview">
        <div className="product-overview-image">
          {product.cover_media_id ? <button className="product-image-open" type="button" onClick={() => setImageViewerOpen(true)} aria-label="Mở ảnh sản phẩm"><MediaThumbnail mediaId={product.cover_media_id} deviceId={deviceId} alt={product.name} /></button> : <div className="missing-product-image"><Icon name="camera" /><span>Chưa có ảnh</span></div>}
          {visiblePrices.map(({ label, value }) => <div className="product-price-under-image" key={label}>{<span>{label}:</span>}<strong>{currency.format(value)} ₫</strong></div>)}
          {editableFields.has('cover_media_id') && <MediaUpload entityType="product" entityId={String(product.id)} deviceId={deviceId} onUploaded={setCoverMedia} />}
        </div>
        <div className="product-spec-list">
          <p className="product-spec-row"><strong>Nhóm · Thể loại:</strong><span>{[productGroups.find(([value]) => value === product.group)?.[1] ?? 'Khác', product.type].filter(Boolean).join(' · ')}</span></p>
          {role!=='SELLER'&&<p className="product-spec-row"><strong>Lô hàng:</strong> {product.lot_label||'Chưa rõ lô'}</p>}
          {product.attributes?.warehouse && <p className="product-spec-row"><strong>Kho:</strong> {product.attributes.warehouse}</p>}
          <p className="product-spec-row"><strong>Kích thước:</strong><span>{dimensionInputValue(product.dimensions) || '—'}</span></p>
          {(product.group!=='OTHER'||product.rod_count!=null||product.hammer_count!=null)&&<p className="product-spec-row"><strong>Số côn:</strong><span>{product.rod_count ?? '—'} · <strong>Số búa:</strong> {product.hammer_count ?? '—'}</span></p>}
          {!!product.accessories?.length&&<p>Phụ kiện: {product.accessories.join(', ')}</p>}
          <p className="product-spec-row"><strong>Bảo dưỡng:</strong> {maintenanceLabel(product)}</p>
          <p className="product-spec-row">{caseLabel(product)}</p>
        </div>
      </div>}
      {canSell && hasQuickActions && !editingDetails && <div className="quick-actions product-sale-actions">{product.status === 'AVAILABLE' && <><button className="primary-button" type="button" onClick={()=>setChoosingDays(true)}><Icon name="plus" />Tạm chốt</button><button className="secondary-button" type="button" onClick={() => setOrderOpen(true)}><Icon name="check" />Chốt luôn</button></>}{canReleaseReservation && <button className="primary-button" type="button" onClick={() => setOrderOpen(true)}><Icon name="check" />Chốt đơn</button>}{canReleaseReservation && <button className="secondary-button" type="button" disabled={reserveBusy} onClick={release}><Icon name="cancel" />{reserveBusy ? 'Đang nhả…' : 'Bỏ tạm chốt'}</button>}</div>}
      {!editingDetails&&<StockLocation product={product} updated={onUpdated}/>}

      {(canEditBasicFields || product.can_update_spa || canEditPrices) && !editingDetails && <button className="icon-button product-edit-trigger" type="button" onClick={() => {
        setTechnician(String(product.maintenance_person?.id ?? (product.movement_status === 'DA_BAO_DUONG' ? 'unknown' : '')))
        setEditingDetails(true)
      }} aria-label="Sửa thông tin sản phẩm" title="Sửa thông tin"><Icon name="edit" /></button>}
      {editingDetails ? <form className="product-edit-form" onSubmit={saveBasicDetails}>
        {canEditPrices && <fieldset className="product-edit-form">
          <legend>Giá sản phẩm</legend>
          {priceFields.map(([field, label]) => <label key={field}>{label} (₫)
            <input name={field} type="number" min="0" step="1" inputMode="numeric" defaultValue={product[field] ?? ''} />
          </label>)}
          <label>Ghi chú giá · Chỉ Người làm thuê và Kế toán
            <textarea name="price_note" rows={2} maxLength={500} />
          </label>

        </fieldset>}
        {editableFields.has('name') && <label>Tên sản phẩm<input name="name" defaultValue={product.name} required maxLength={200} /></label>}
        {editableFields.has('accessories')&&<label>Phụ kiện, cách nhau bằng dấu phẩy<input name="parts" defaultValue={product.accessories?.join(', ')}/></label>}{editableFields.has('lot_id')&&<LotSelect current={product.lot_id}/>}
        {editableFields.has('dimensions') && <label>Kích thước<input name="dimensions" defaultValue={dimensionInputValue(product.dimensions)} placeholder="Ví dụ: 71x25" /></label>}
        {(editableFields.has('rod_count') || editableFields.has('hammer_count')) && <div className="product-edit-row">
          {editableFields.has('rod_count') && <label>Số côn<CountSelect name="rod_count" value={product.rod_count} /></label>}
          {editableFields.has('hammer_count') && <label>Số búa<CountSelect name="hammer_count" value={product.hammer_count} /></label>}
        </div>}
        {editableFields.has('group') && <label>Nhóm hàng<select name="group" defaultValue={product.group}>{productGroups.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>}
        {editableFields.has('type') && <label>Thể loại<input name="type" defaultValue={product.type ?? ''} maxLength={120} /></label>}
        {editableFields.has('description') && <label>Mô tả<textarea name="description" defaultValue={product.description ?? ''} rows={3} /></label>}
        {product.can_update_spa && <>
          <label style={{display:'flex',alignItems:'center',gap:8}}><input style={{width:'auto'}} type="checkbox" name="case_done" defaultChecked={product.body_status === 'DA_SPA'}/>Đã Spa</label>
          <label>Bảo dưỡng:<select value={technician} onChange={event => setTechnician(event.target.value)} disabled={!people.length} name="technician_id">
            <option value="">Chưa bảo dưỡng</option>
            {product.movement_status === 'DA_BAO_DUONG' && !product.maintenance_person && <option value="unknown">Đã bảo dưỡng · chưa ghi người</option>}
            {people.map(person=><option key={person.id} value={person.id}>{person.name}</option>)}
          </select></label>
          <label>Báo thêm cho<select name="notify_id" defaultValue=""><option value="">Chọn nếu cần</option>{people.map(p=><option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
          {product.can_update_maintenance_payment&&Number(technician)>0&&<p>{product.maintenance_paid?'Đã thanh toán':'Chưa thanh toán · ghi phiếu tại Sổ quỹ → Công thợ'}</p>}
        </>}
        <div className="product-edit-actions"><button className="primary-button" type="submit" disabled={savingDetails}><Icon name="save" />{savingDetails ? 'Đang lưu…' : 'Lưu thông tin'}</button><button className="secondary-button" type="button" disabled={savingDetails} onClick={() => setEditingDetails(false)}><Icon name="cancel" />Hủy</button></div>
      </form> : <>
        {product.status === 'RESERVED' && product.seller_id !== userId && <p className="notice">Đang được {product.reserved_by?.name ?? 'nhân viên khác'} giữ.</p>}
        {product.description && <p className="quick-view-description">{product.description}</p>}
      </>}

      {choosingDays && <HoldDays delegate={role==='OWNER'||role==='ACCOUNTANT'} busy={reserveBusy} select={reserve} close={()=>setChoosingDays(false)}/>}
      {!editingDetails && <ProductComments product={product} priceHistory={loadedPriceHistory} onChange={onUpdated} detail/>}
      {orderOpen && <OrderSheet canChooseSeller={role==='OWNER'||role==='ACCOUNTANT'} product={product} deviceId={deviceId} onCreated={seller => { onUpdated({ ...currentProduct, status: 'CONFIRMED', status_by: seller??{ id: userId, name: userName } }); setOrderOpen(false) }} onClose={() => setOrderOpen(false)} />}
      {imageViewerOpen && <ProductImageViewer product={product} deviceId={deviceId} canEdit={editableFields.has('cover_media_id')} onReplace={setCoverMedia} onClose={() => setImageViewerOpen(false)} />}
    </section>
  </div>
}
