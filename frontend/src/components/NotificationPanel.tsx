import { apiFetch } from '../http'
import { useCallback, useEffect, useState } from 'react'
import { PushSetup } from './PushSetup'
import { Icon } from './Icon'

type NotificationPanelProps = { deviceId: string | null; onUnreadCount: (count: number) => void }

type AppNotification = {
  id: string
  title: string
  body: string
  type: string
  target_type: string
  target_id: string
  read_at: string | null
  created_at: string
}

function targetPath(notification: AppNotification): string {
  const paths: Record<string, string> = { cash: '/?cash=', product: '/?product=', order: '/?order=', delivery: '/?delivery=', owner_handover: '/?handover=', approved_device: '/?device=' }
  return `${paths[notification.target_type] ?? '/'}${paths[notification.target_type] ? notification.target_id : ''}`
}

export function NotificationPanel({ deviceId, onUnreadCount }: NotificationPanelProps) {
  const [notifications, setNotifications] = useState<AppNotification[]>([])
  const [unreadOnly,setUnreadOnly]=useState(false)
  const [loading,setLoading]=useState(true)
  const [message, setMessage] = useState('')

  const loadNotifications = useCallback(async (): Promise<AppNotification[]> => {
    const response = await apiFetch('/api/notifications', { credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    if (!response.ok) throw new Error('Không thể tải thông báo.')
    const body = await response.json() as { data: AppNotification[]; unread_count: number }
    onUnreadCount(body.unread_count)
    return body.data
  }, [deviceId, onUnreadCount])

  useEffect(() => {
    let active = true
    void loadNotifications().then((data) => {
      if (active) setNotifications(data)
    }).catch(() => {
      if (active) setMessage('Không thể tải thông báo.')
    }).finally(()=>{if(active)setLoading(false)})

    return () => { active = false }
  }, [loadNotifications])

  async function markRead(notification: AppNotification): Promise<void> {
    if (notification.read_at) return
    const response = await apiFetch(`/api/notifications/${notification.id}/read`, { method: 'POST', credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    if (response.ok) {
      setNotifications((current) => current.map((item) => item.id === notification.id ? { ...item, read_at: new Date().toISOString() } : item))
      onUnreadCount(notifications.filter((item) => item.id !== notification.id && !item.read_at).length)
    }
  }

  async function openNotification(event: React.MouseEvent<HTMLAnchorElement>, notification: AppNotification): Promise<void> {
    event.preventDefault()
    await markRead(notification)
    window.location.assign(targetPath(notification))
  }

  const visible=unreadOnly?notifications.filter(item=>!item.read_at):notifications
  return <section className="notification-panel"><div className="view-switch" role="group" aria-label="Lọc thông báo">
    <button type="button" aria-pressed={!unreadOnly} onClick={()=>setUnreadOnly(false)}>Tất cả</button>
    <button type="button" aria-pressed={unreadOnly} onClick={()=>setUnreadOnly(true)}>Chưa đọc</button>
  </div><details className="settlement-card"><summary>Cài đặt thông báo</summary><PushSetup deviceId={deviceId}/></details>{message && <p className="error-text">{message}</p>}{loading?<p role="status">Đang tải thông báo…</p>:message?null:visible.length === 0 ? <div className="empty-state"><div className="empty-icon">◌</div><h2>{unreadOnly?'Đã đọc hết':'Chưa có thông báo'}</h2><p>Các cập nhật về đơn hàng, giao hàng và công việc sẽ xuất hiện ở đây.</p></div> : <div className="notification-list">{visible.map((notification) => <a className={`notification-card${notification.read_at ? '' : ' unread'}`} href={targetPath(notification)} key={notification.id} onClick={(event) => openNotification(event, notification)}><i className="event-icon"><Icon name={notification.target_type==='cash'?'wallet':notification.target_type==='product'?'stock':notification.target_type==='order'?'order':'bell'}/></i><div><strong>{notification.title}</strong><p>{notification.body}</p><small>{new Date(notification.created_at).toLocaleString('vi-VN')}</small></div><span aria-hidden="true">›</span></a>)}</div>}</section>
}
