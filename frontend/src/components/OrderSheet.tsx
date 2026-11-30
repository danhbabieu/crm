import { apiFetch } from '../http'
import { useState } from 'react'
import { CustomerPicker, type Customer } from './CustomerPicker'
import type { Product } from '../types'

type OrderSheetProps = {
  product: Product
  deviceId: string | null
  onCreated: () => void
  onClose: () => void
}

export function OrderSheet({ product, deviceId, onCreated, onClose }: OrderSheetProps) {
  const [customer, setCustomer] = useState<Customer | null>(null)
  const [salePrice, setSalePrice] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  async function createOrder(): Promise<void> {
    if (!customer || !salePrice) return
    setBusy(true)
    setError('')
    const response = await apiFetch('/api/orders', {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json', ...(deviceId ? { 'X-Device-Id': deviceId } : {}) },
      body: JSON.stringify({ customer_id: customer.id, items: [{ product_id: product.id, sale_price: Number(salePrice) }] }),
    })
    if (response.ok) onCreated()
    else setError('Không thể tạo đơn. Kiểm tra lại khách và sản phẩm.')
    setBusy(false)
  }

  return <div className="sheet-backdrop" role="presentation" onClick={onClose}><section className="product-sheet order-sheet" role="dialog" aria-modal="true" aria-label="Chốt đơn" onClick={(event) => event.stopPropagation()}><div className="sheet-handle" /><div className="sheet-heading"><div className="product-image-placeholder large" aria-hidden="true">⌁</div><div><p className="eyebrow">CHỐT ĐƠN</p><h2>{product.code}</h2><p className="muted">{product.name}</p></div></div><CustomerPicker deviceId={deviceId} onSelected={setCustomer} /><label className="field-label" htmlFor="sale-price">Giá bán thực tế</label><input id="sale-price" className="sheet-input" value={salePrice} onChange={(event) => setSalePrice(event.target.value)} inputMode="numeric" placeholder="Nhập giá bán" /><button className="primary-button" type="button" disabled={!customer || !salePrice || busy} onClick={createOrder}>{busy ? 'Đang lưu…' : 'Lưu đơn'}</button>{error && <p className="error-text">{error}</p>}<button className="secondary-button" type="button" onClick={onClose}>Đóng</button></section></div>
}
