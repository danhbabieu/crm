import {useEffect,useState} from 'react'
import {apiFetch} from '../http'

export function OperationsStatus() {
  const [data,setData]=useState<{last_run:string|null;overdue:number;version:string|null}|null>(null)
  const [error,setError]=useState(false)
  useEffect(()=>{
    const c=new AbortController()
    void apiFetch('/api/operations/status',{signal:c.signal,cache:'no-store'}).then(async r=>{
      if(!r.ok)throw new Error()
      const value=await r.json()
      if(!c.signal.aborted)setData(value)
    }).catch(()=>{if(!c.signal.aborted)setError(true)})
    return ()=>c.abort()
  },[])
  return <details className="settlement-card"><summary>Vận hành hệ thống</summary>
    {error?'Chưa đọc được trạng thái.':!data?'Đang tải…':<>
      <p>Lần kiểm tra nhả giữ gần nhất · {data.last_run?new Date(data.last_run).toLocaleString('vi-VN',{timeZone:'Asia/Ho_Chi_Minh'}):'Chưa ghi nhận'}</p>
      <p>Lượt giữ quá hạn đang chờ xử lý · {data.overdue}</p>
      {data.version&&<small>Phiên bản {data.version}</small>}
    </>}
  </details>
}
