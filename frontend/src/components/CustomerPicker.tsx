import { apiFetch } from '../http'
import { useState } from 'react'

export type Customer = {
  id: number
  name: string
  phone: string
  normalized_phone: string
  addresses?: Array<{ id: number; label: string | null; address_line: string; province: string | null }>
}

type CustomerPickerProps = {
  deviceId: string | null
  onSelected: (customer: Customer) => void
}

export function CustomerPicker({ deviceId, onSelected }: CustomerPickerProps) {
  const [phone, setPhone] = useState('')
  const [name, setName] = useState('')
  const [customers, setCustomers] = useState<Customer[]>([])
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)

  async function search(): Promise<void> {
    setBusy(true)
    setMessage('')
    const response = await apiFetch(`/api/customers?phone=${encodeURIComponent(phone)}`, { credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    if (response.ok) setCustomers((await response.json() as { data: Customer[] }).data)
    else setMessage('Không tìm thấy khách hoặc số điện thoại chưa hợp lệ.')
    setBusy(false)
  }

  async function create(): Promise<void> {
    setBusy(true)
    setMessage('')
    const response = await apiFetch('/api/customers', { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json', ...(deviceId ? { 'X-Device-Id': deviceId } : {}) }, body: JSON.stringify({ name, phone }) })
    if (response.ok) onSelected((await response.json() as { data: Customer }).data)
    else setMessage('Không thể tạo khách hàng.')
    setBusy(false)
  }

  return <section className="customer-picker"><p className="eyebrow">KHÁCH HÀNG</p><div className="customer-search-row"><input value={phone} onChange={(event) => setPhone(event.target.value)} placeholder="Số điện thoại" inputMode="tel" /><button className="small-button" type="button" onClick={search} disabled={!phone || busy}>Tìm</button></div>{customers.map((customer) => <button className="customer-result" type="button" key={customer.id} onClick={() => onSelected(customer)}><strong>{customer.name}</strong><span>{customer.phone}</span></button>)}{customers.length === 0 && phone && <div className="customer-create"><input value={name} onChange={(event) => setName(event.target.value)} placeholder="Tên khách mới" /><button className="secondary-button" type="button" onClick={create} disabled={!name || busy}>Tạo khách</button></div>}{message && <p className="error-text">{message}</p>}</section>
}
