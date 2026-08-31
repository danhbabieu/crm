import { useEffect } from 'react'
import { MediaThumbnail } from './MediaThumbnail'
import type { Product } from '../types'

type ProductQuickViewProps = {
  product: Product | null
  deviceId: string | null
  onClose: () => void
}

export function ProductQuickView({ product, deviceId, onClose }: ProductQuickViewProps) {
  useEffect(() => {
    if (!product) return
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') onClose()
    }
    window.addEventListener('keydown', onKeyDown)
    return () => window.removeEventListener('keydown', onKeyDown)
  }, [onClose, product])

  if (!product) return null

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
      <button className="secondary-button" type="button" onClick={onClose}>Đóng</button>
    </section>
  </div>
}
