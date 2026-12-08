import {LocationLabel} from './StockLocation'
import { maintenanceLabel, caseLabel } from '../productMaintenance'
import { RemainingDays } from './HoldDays'
import { MediaThumbnail } from './MediaThumbnail'
import { Icon } from './Icon'
import type { Product } from '../types'

type ProductCardProps = {
  product: Product
  deviceId: string | null
  onOpen: (product: Product) => void
  onOpenImage: (product: Product) => void
}

const statusLabels: Record<Product['status'], string> = {
  AVAILABLE: 'Đang bán',
  RESERVED: 'Tạm chốt',
  CONFIRMED: 'Đã chốt',
  SOLD: 'Đã bán',
  STOPPED: 'Dừng bán',
  RETURNED: 'Hàng hoàn',
}

export function ProductCard({ product, deviceId, onOpen, onOpenImage }: ProductCardProps) {
  const actor = product.status_by?.name ? `${product.status_by.name} ${product.status === 'RESERVED' ? 'tạm chốt' : product.status === 'CONFIRMED' ? 'đã chốt' : ''}`.trim() : statusLabels[product.status]
  return <article className="product-card">
    <button className="product-card-image" type="button" onClick={() => product.cover_media_id && onOpenImage(product)} disabled={!product.cover_media_id} aria-label={product.cover_media_id ? `Phóng to ảnh ${product.code}` : `Sản phẩm ${product.code} chưa có ảnh`}>
      {product.cover_media_id ? <MediaThumbnail mediaId={product.cover_media_id} deviceId={deviceId} alt={product.name} /> : <div className="product-image-placeholder" aria-hidden="true"><Icon name="clock"/></div>}
    </button>
    <button className="product-card-copy" type="button" onClick={() => onOpen(product)}>
      <strong className="stock-code">#{product.code}</strong>
      <span className="product-name">{product.name}</span>
      {product.collection_price != null && <span className="product-price">Giá thu {new Intl.NumberFormat('vi-VN').format(product.collection_price)} ₫</span>}
      <span className="product-meta product-location">Vị trí: <LocationLabel product={product}/></span>
      <span className="product-meta">Bảo dưỡng: {maintenanceLabel(product)}</span>
      <span className="product-meta">{caseLabel(product)}{product.hammer_count!=null && ' · '+product.hammer_count+' búa'}</span>
    </button>
    <span className={`status-pill status-${product.status.toLowerCase()}`}><Icon name={product.status === 'RESERVED' || product.status === 'CONFIRMED' ? 'check' : 'arrow'} /><span>{actor}{product.status === 'RESERVED' && <RemainingDays expiry={product.reservation_expires_at}/>}</span></span>
  </article>
}
