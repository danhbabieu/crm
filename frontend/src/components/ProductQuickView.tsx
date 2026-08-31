import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { MediaThumbnail } from './MediaThumbnail'
import type { Product } from '../types'

type ProductQuickViewProps = {
  product: Product | null
  deviceId: string | null
  onClose: () => void
  onUpdated: (product: Product) => void
}

export function ProductQuickView({ product, deviceId, onClose, onUpdated }: ProductQuickViewProps) {
  const [image, setImage] = useState<File | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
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
      const response = await fetch(`/api/products/${currentProduct.id}/maintenance/body`, {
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
      {product.description && <p className="quick-view-description">{product.description}</p>}
      {product.body_status === 'CHUA_SPA' && <form className="maintenance-action" onSubmit={completeSpa}><p className="eyebrow">CÔNG VIỆC</p><strong>Cập nhật spa vỏ</strong><input type="file" accept="image/jpeg,image/png,image/heic,image/heif" capture="environment" onChange={(event) => setImage(event.target.files?.[0] ?? null)} /><button className="primary-button" type="submit" disabled={!image || busy}>{busy ? 'Đang xử lý…' : 'Lưu ảnh sau spa'}</button>{error && <p className="error-text">{error}</p>}</form>}
      <button className="secondary-button" type="button" onClick={onClose}>Đóng</button>
    </section>
  </div>
}
