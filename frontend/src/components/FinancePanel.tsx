import { apiFetch } from '../http'
import { useCallback, useEffect, useState } from 'react'

type FinancePanelProps = {
  deviceId: string | null
  role: string | null
}

type PendingFinance = {
  orders: Array<{ id: number; seller_id: number; total: number; item_count: number }>
  total: number
  by_seller: Array<{ seller_id: number; seller_name: string; total: number; order_count: number }>
}

const money = new Intl.NumberFormat('vi-VN')

export function FinancePanel({ deviceId, role }: FinancePanelProps) {
  const [pending, setPending] = useState<PendingFinance | null>(null)
  const [message, setMessage] = useState('')

  const loadPending = useCallback(async (): Promise<PendingFinance> => {
    const response = await apiFetch('/api/finance/pending', { credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    if (!response.ok) throw new Error('Không thể tải tiền chờ nhập quỹ.')
    return (await response.json() as { data: PendingFinance }).data
  }, [deviceId])

  const refresh = useCallback(async (): Promise<void> => {
    try {
      setPending(await loadPending())
    } catch {
      setMessage('Không thể tải tiền chờ nhập quỹ.')
    }
  }, [loadPending])

  useEffect(() => {
    let active = true
    void loadPending().then((data) => {
      if (active) setPending(data)
    }).catch(() => {
      if (active) setMessage('Không thể tải tiền chờ nhập quỹ.')
    })

    return () => { active = false }
  }, [loadPending])

  async function fund(orderId: number): Promise<void> {
    const response = await apiFetch(`/api/orders/${orderId}/fund`, { method: 'POST', credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    if (response.ok) await refresh()
    else setMessage('Không thể nhập quỹ đơn này.')
  }

  return <section className="finance-panel"><div className="finance-total"><p className="eyebrow">ĐÃ GIAO · CHƯA NHẬP QUỸ</p><strong>{pending ? `${money.format(pending.total)} ₫` : '—'}</strong></div>{message && <p className="error-text">{message}</p>}{role === 'ACCOUNTANT' && pending?.by_seller.map((seller) => <div className="finance-group" key={seller.seller_id}><span>{seller.seller_name}<small>{seller.order_count} đơn</small></span><strong>{money.format(seller.total)} ₫</strong></div>)}<div className="finance-orders">{pending?.orders.map((order) => <div className="finance-order" key={order.id}><span>Đơn #{order.id}<small>{order.item_count} sản phẩm</small></span>{role === 'ACCOUNTANT' || role === 'OWNER' ? <button className="small-button" type="button" onClick={() => fund(order.id)}>Nhập quỹ</button> : <strong>{money.format(order.total)} ₫</strong>}</div>)}</div></section>
}
