import { apiFetch } from '../http'
import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { MediaThumbnail } from './MediaThumbnail'
import { OrderSheet } from './OrderSheet'
import type { Product } from '../types'

type ProductQuickViewProps = {
  product: Product | null
  deviceId: string | null
  onClose: () => void
  onUpdated: (product: Product) => void
  userId: number
}

export function ProductQuickView({ product, deviceId, onClose, onUpdated, userId }: ProductQuickViewProps) {
  const [image, setImage] = useState<File | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [reserveBusy, setReserveBusy] = useState(false)
  const [orderOpen, setOrderOpen] = useState(false)
  useEffect(() => {
    if (!product) return
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') onClose()
    }
    window.addEventListener('keydown', onKeyDown)
    return () => window.removeEventListener('keydown', onKeyDown)
  }, [onClose, product])

  if (!product) return null
  const currentProduct = product

  async function completeSpa(event: FormEvent<HTMLFormElement>): Promise<void> {
    event.preventDefault()
    if (!image) return
    setBusy(true)
    setError('')
    const formData = new FormData()
    formData.append('image', image)
    try {
      const response = await apiFetch(`/api/products/${currentProduct.id}/maintenance/body`, {
        method: 'POST',
        credentials: 'include',
        headers: deviceId ? { 'X-Device-Id': deviceId } : {},
        body: formData,
      })
      if (!response.ok) throw new Error('Không thể cập nhật spa vỏ.')
      const body = await response.json() as { data: { product: Partial<Product> } }
      onUpdated({ ...currentProduct, ...body.data.product, body_status: 'DA_SPA' })
      setImage(null)
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : 'Không thể cập nhật spa vỏ.')
    } finally {
      setBusy(false)
    }
  }

  async function reserve(): Promise<void> {
    setReserveBusy(true)
    setError('')
    const response = await apiFetch(`/api/products/${currentProduct.id}/reserve`, { method: 'POST', credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    if (response.ok) onUpdated({ ...currentProduct, status: 'RESERVED', seller_id: userId })
    else setError('Sản phẩm vừa được người khác tạm chốt.')
    setReserveBusy(false)
  }

  return <div className="sheet-backdrop" role="presentation" onClick={onClose}>
    <section className="product-sheet" role="dialog" aria-modal="true" aria-label={`Thông tin ${product.code}`} onClick={(event) => event.stopPropagation()}>
      <div className="sheet-handle" />
      <div className="sheet-heading">
        {product.cover_media_id ? <MediaThumbnail mediaId={product.cover_media_id} deviceId={deviceId} alt={product.name} /> : <div className="product-image-placeholder large" aria-hidden="true">⌁</div>}
        <div><p className="eyebrow">MÃ SẢN PHẨM</p><h2>{product.code}</h2><p className="muted">{product.name}</p></div>
      </div>
      <div className="quick-view-grid">
        <span>Trạng thái<strong>{product.status}</strong></span>
        <span>Số búa<strong>{product.hammer_count ?? '—'}</strong></span>
        <span>Vỏ<strong>{product.body_status}</strong></span>
        <span>Máy<strong>{product.movement_status}</strong></span>
      </div>
      {product.status === 'RESERVED' && product.seller_id !== userId && <p className="notice">Đang được {product.reserved_by?.name ?? 'nhân viên khác'} giữ.</p>}
      {product.description && <p className="quick-view-description">{product.description}</p>}
      <div className="quick-actions">{product.status === 'AVAILABLE' && <button className="primary-button" type="button" disabled={reserveBusy} onClick={reserve}>{reserveBusy ? 'Đang giữ…' : 'Tạm chốt'}</button>}{product.status === 'RESERVED' && product.seller_id === userId && <button className="primary-button" type="button" onClick={() => setOrderOpen(true)}>Chốt đơn</button>}</div>
      {product.body_status === 'CHUA_SPA' && <form className="maintenance-action" onSubmit={completeSpa}><p className="eyebrow">CÔNG VIỆC</p><strong>Cập nhật spa vỏ</strong><input type="file" accept="image/jpeg,image/png,image/heic,image/heif" capture="environment" onChange={(event) => setImage(event.target.files?.[0] ?? null)} /><button className="primary-button" type="submit" disabled={!image || busy}>{busy ? 'Đang xử lý…' : 'Lưu ảnh sau spa'}</button>{error && <p className="error-text">{error}</p>}</form>}
      <button className="secondary-button" type="button" onClick={onClose}>Đóng</button>
      {orderOpen && <OrderSheet product={product} deviceId={deviceId} onCreated={() => { onUpdated({ ...currentProduct, status: 'CONFIRMED' }); setOrderOpen(false) }} onClose={() => setOrderOpen(false)} />}
    </section>
  </div>
}
