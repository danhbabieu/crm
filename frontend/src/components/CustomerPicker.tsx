import { useEffect, useRef, useState } from 'react'
import { apiFetch } from '../http'

export type Contact = { customer_id?: number; customer_name: string; customer_phone: string; customer_address: string }
type Customer = { id: number; name: string; phone: string; addresses?: {address_line: string}[] }

export function CustomerPicker({ value, onChange }: { value: Contact; onChange: (contact: Contact) => void }) {
  const pending = useRef<AbortController|null>(null)
  useEffect(()=>()=>pending.current?.abort(),[])
  const [open, setOpen] = useState(false)
  const [results, setResults] = useState<Customer[]>([])
  const [error, setError] = useState(false)
  useEffect(() => {
    if (!open || value.customer_phone.replace(/\D/g,"").length < 4) return
    const controller = new AbortController()
    const timer = setTimeout(async () => {
      try {
        const response = await apiFetch('/api/customers?prefix=' + encodeURIComponent(value.customer_phone), {signal: controller.signal})
        if (!response.ok) throw new Error()
        const {data} = await response.json()
        if (!controller.signal.aborted) setResults(data)
      } catch { if (!controller.signal.aborted) setError(true) }
    }, 150)
    return () => { clearTimeout(timer); controller.abort() }
  }, [open, value.customer_phone])

  return <div className="customer-picker">
    <label>Tên khách hàng<input className="sheet-input" maxLength={160} value={value.customer_name} onChange={e => {pending.current?.abort();onChange({...value, customer_name:e.target.value})}}/></label>
    <label>Số điện thoại<input className="sheet-input" type="tel" maxLength={40} value={value.customer_phone} onFocus={() => {setOpen(true);setError(false)}} onChange={e => {
      pending.current?.abort(); setOpen(true); setResults([]); setError(false)
      onChange({...value, customer_id:undefined, customer_phone:e.target.value})
    }}/></label>
    {open && results.map(customer => <button key={customer.id} type="button" className="customer-result" onClick={async () => {
      pending.current?.abort()
      const controller=new AbortController()
      pending.current=controller
      setOpen(false)
      const contact={customer_id:customer.id, customer_name:customer.name, customer_phone:customer.phone, customer_address:''}
      onChange(contact)
      try {
        const r=await apiFetch('/api/customers?phone='+encodeURIComponent(customer.phone),{signal:controller.signal})
        if(!r.ok)throw new Error()
        const rows=(await r.json()).data as Customer[]
        if(!controller.signal.aborted)onChange({...contact,customer_address:rows.find(x=>x.id===customer.id)?.addresses?.at(-1)?.address_line??''})
      } catch {if(!controller.signal.aborted)setError(true)}
    }}>{customer.name} · {customer.phone}</button>)}
    {open && error && <small>Chưa tải được danh sách khách. Anh vẫn có thể nhập trực tiếp.</small>}
    <label>Địa chỉ<input className="sheet-input" maxLength={240} value={value.customer_address} onFocus={() => setOpen(false)} onChange={e => {pending.current?.abort();onChange({...value, customer_address:e.target.value})}}/></label>
  </div>
}
