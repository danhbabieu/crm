import { apiFetch } from '../http'
import { useCallback, useEffect, useState } from 'react'
import { PushSetup } from './PushSetup'

type NotificationPanelProps = { deviceId: string | null }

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
  const paths: Record<string, string> = { product: '/?product=', order: '/?order=', delivery: '/?delivery=', owner_handover: '/?handover=', approved_device: '/?device=' }
  return `${paths[notification.target_type] ?? '/'}${paths[notification.target_type] ? notification.target_id : ''}`
}

export function NotificationPanel({ deviceId }: NotificationPanelProps) {
  const [notifications, setNotifications] = useState<AppNotification[]>([])
  const [message, setMessage] = useState('')

  const loadNotifications = useCallback(async (): Promise<AppNotification[]> => {
    const response = await apiFetch('/api/notifications', { credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    if (!response.ok) throw new Error('Không thể tải thông báo.')
    return (await response.json() as { data: AppNotification[] }).data
  }, [deviceId])

  const refresh = useCallback(async (): Promise<void> => {
    try {
      setNotifications(await loadNotifications())
    } catch {
      setMessage('Không thể tải thông báo.')
    }
  }, [loadNotifications])

  useEffect(() => {
    let active = true
    void loadNotifications().then((data) => {
      if (active) setNotifications(data)
    }).catch(() => {
      if (active) setMessage('Không thể tải thông báo.')
    })

    return () => { active = false }
  }, [loadNotifications])

  async function markRead(notification: AppNotification): Promise<void> {
    if (notification.read_at) return
    const response = await apiFetch(`/api/notifications/${notification.id}/read`, { method: 'POST', credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    if (response.ok) setNotifications((current) => current.map((item) => item.id === notification.id ? { ...item, read_at: new Date().toISOString() } : item))
  }

  async function openNotification(event: React.MouseEvent<HTMLAnchorElement>, notification: AppNotification): Promise<void> {
    event.preventDefault()
    await markRead(notification)
    window.location.assign(targetPath(notification))
  }

  return <section className="notification-panel"><div className="notification-header"><div><p className="eyebrow">CẬP NHẬT TỪ CRM</p><h2>Thông báo</h2></div><button className="small-button" type="button" onClick={refresh}>Làm mới</button></div><PushSetup deviceId={deviceId} />{message && <p className="error-text">{message}</p>}{notifications.length === 0 ? <div className="empty-state"><div className="empty-icon">◌</div><h2>Chưa có thông báo</h2><p>Các cập nhật về đơn hàng, giao hàng và công việc sẽ xuất hiện ở đây.</p></div> : <div className="notification-list">{notifications.map((notification) => <a className={`notification-card${notification.read_at ? '' : ' unread'}`} href={targetPath(notification)} key={notification.id} onClick={(event) => openNotification(event, notification)}><div><strong>{notification.title}</strong><p>{notification.body}</p><small>{new Date(notification.created_at).toLocaleString('vi-VN')}</small></div><span aria-hidden="true">›</span></a>)}</div>}</section>
}
