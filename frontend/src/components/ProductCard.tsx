import { MediaThumbnail } from './MediaThumbnail'
import type { Product } from '../types'

type ProductCardProps = {
  product: Product
  deviceId: string | null
  onOpen: (product: Product) => void
}

const statusLabels: Record<Product['status'], string> = {
  AVAILABLE: 'Đang bán',
  RESERVED: 'Tạm chốt',
  CONFIRMED: 'Đã chốt',
  SOLD: 'Đã bán',
  STOPPED: 'Dừng bán',
  RETURNED: 'Hàng hoàn',
}

export function ProductCard({ product, deviceId, onOpen }: ProductCardProps) {
  return <button className="product-card" type="button" onClick={() => onOpen(product)}>
    {product.cover_media_id ? <MediaThumbnail mediaId={product.cover_media_id} deviceId={deviceId} alt={product.name} /> : <div className="product-image-placeholder" aria-hidden="true">⌁</div>}
    <span className="product-card-copy">
      <strong>{product.code}</strong>
      <span className="product-name">{product.name}</span>
      {product.hammer_count !== null && <span className="product-meta">{product.hammer_count} búa</span>}
    </span>
    <span className={`status-pill status-${product.status.toLowerCase()}`}>{statusLabels[product.status]}</span>
  </button>
}
