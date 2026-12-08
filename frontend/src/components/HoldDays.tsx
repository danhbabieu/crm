import { useEffect, useRef, useState } from 'react'

import { SellerPicker, type Seller } from './SellerPicker'

export function RemainingDays({ expiry }: { expiry?: string | null }) {
  const [now, setNow] = useState(Date.now)
  useEffect(() => {
    if (!expiry) return
    const update = () => setNow(Date.now())
    const timer = window.setInterval(update, 30000)
    window.addEventListener('focus', update)
    return () => { window.clearInterval(timer); window.removeEventListener('focus', update) }
  }, [expiry])
  if (!expiry) return null
  const days = Math.ceil((Date.parse(expiry) - now) / 86400000)
  return <small className="remaining-days">{days > 0 ? 'Còn ' + days + ' ngày' : 'Đã hết hạn'}</small>
}

export function HoldDays({busy, select, close, delegate}: {busy:boolean; delegate:boolean; select:(days:number, seller:Seller|null)=>void; close:()=>void}) {
  const [seller,setSeller]=useState<Seller|null>(null)
  const ref = useRef<HTMLDialogElement>(null)
  useEffect(() => {
    const dialog = ref.current
    dialog?.showModal()
    return () => dialog?.close()
  }, [])
  return <dialog ref={ref} className="hold-dialog" aria-labelledby="hold-question" onCancel={e=>{e.preventDefault();if (!busy) close()}}>
    <h3 id="hold-question">Bạn muốn tạm chốt bao nhiêu ngày?</h3>
    {delegate && <SellerPicker value={seller} onChange={setSeller}/>}
    <div>{Array.from({length:7},(_,i)=><button key={i} disabled={busy} onClick={()=>select(i+1,seller)}>{i+1} ngày</button>)}<button disabled={busy} onClick={close}>Hủy</button></div>
    {busy && <p role="status">Đang tạm chốt…</p>}
  </dialog>
}
