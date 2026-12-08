import { apiFetch } from '../http'
import { useState } from 'react'
import { SellerPicker } from './SellerPicker'
import { CustomerPicker, type Contact } from './CustomerPicker'
import { Icon } from './Icon'
import type { Product } from '../types'

type OrderSheetProps = {
  canChooseSeller: boolean
  product: Product
  deviceId: string | null
  onCreated: (seller?:{id:number;name:string}) => void
  onClose: () => void
}

export function OrderSheet({ product, deviceId, onCreated, onClose, canChooseSeller }: OrderSheetProps) {
  const [contact, setContact] = useState<Contact>({customer_name:'',customer_phone:'',customer_address:''})
  const heldBy = product.status === 'RESERVED' ? product.reserved_by : null
  const [seller,setSeller]=useState<{id:number;name:string}|null>(heldBy ?? null)
  const [cod, setCod] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  async function createOrder(): Promise<void> {
    if (busy) return
    setBusy(true)
    setError('')
    try {
    const response = await apiFetch('/api/orders', {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json', ...(deviceId ? { 'X-Device-Id': deviceId } : {}) },
      body: JSON.stringify({ ...contact, ...(seller?{seller_id:seller.id}:{}), cod_amount: cod === '' ? null : Number(cod), items: [{ product_id: product.id }] }),
    })
    if (response.ok) onCreated(seller ?? undefined)
    else {
      const result = await response.json()
      setError(Object.values<string[]>(result.errors ?? {}).flat()[0] ?? result.message ?? 'Không thể chốt đơn.')
    }
    } catch {setError('Không nhận được kết quả. Tải lại kho để kiểm tra trạng thái đơn.')} finally {setBusy(false)}
  }

  return <div className="sheet-backdrop" role="presentation" onClick={onClose}><section className="product-sheet order-sheet" role="dialog" aria-modal="true" aria-label="Chốt đơn" onClick={(event) => event.stopPropagation()}><div className="sheet-handle" /><div className="sheet-heading"><div className="product-image-placeholder large" aria-hidden="true">⌁</div><div><p className="eyebrow">CHỐT ĐƠN</p><h2>{product.code}</h2><p className="muted">{product.name}</p></div><button className="icon-button sheet-close" type="button" onClick={onClose} aria-label="Đóng chốt đơn" title="Đóng"><Icon name="close" /></button></div>{canChooseSeller && (heldBy ? <p>Người chốt: {heldBy.name}</p> : <SellerPicker value={seller} onChange={setSeller}/>)}<CustomerPicker value={contact} onChange={setContact} /><label className="field-label" htmlFor="cod-amount">Số tiền thu hộ (đ)</label><input id="cod-amount" className="sheet-input" value={cod} onChange={(event) => setCod(event.target.value)} inputMode="numeric" placeholder="Có thể bỏ trống" /><button className="primary-button" type="button" disabled={busy || (cod !== '' && !/^\d{1,13}$/.test(cod))} onClick={createOrder}><Icon name="save" />{busy ? 'Đang lưu…' : 'Chốt đơn'}</button>{error && <p className="error-text">{error}</p>}</section></div>
}
