import { useEffect, useState } from 'react'
import { apiFetch } from '../http'

export type Seller = {id:number; name:string}

export function SellerPicker({value,onChange}:{value:Seller|null;onChange:(seller:Seller|null)=>void}) {
  const [options,setOptions] = useState<Seller[]>([])
  const [failed,setFailed] = useState(false)
  const [attempt,setAttempt] = useState(0)
  useEffect(() => {
    const c = new AbortController()
    async function load() {
      const response = await apiFetch('/api/orders?seller_options=1',{signal:c.signal})
      if (!response.ok) throw new Error()
      const {data} = await response.json()
      if (!c.signal.aborted) setOptions(data)
    }
    void load().catch(()=>{if (!c.signal.aborted) setFailed(true)})
    return ()=>c.abort()
  },[attempt])
  return <label>Người kinh doanh<select value={value?.id ?? ''} onChange={e=>onChange(options.find(s=>s.id===Number(e.target.value)) ?? null)}>
    <option value="">Tôi trực tiếp thực hiện</option>
    {options.map(s=><option key={s.id} value={s.id}>{s.name}</option>)}
  </select>{failed && <button type="button" onClick={()=>{setFailed(false);setAttempt(n=>n+1)}}>Tải lại danh sách nhân viên</button>}</label>
}
