import { apiFetch } from '../http'
import { useEffect, useState } from 'react'

type PushSetupProps = { deviceId: string | null }

type PushConfig = { enabled: boolean; public_key: string | null }

function decodeBase64Url(value: string): ArrayBuffer {
  const normalized = value.replace(/-/g, '+').replace(/_/g, '/')
  const padded = normalized + '='.repeat((4 - (normalized.length % 4)) % 4)
  const binary = window.atob(padded)

  return Uint8Array.from(binary, (character) => character.charCodeAt(0)).buffer
}

export function PushSetup({ deviceId }: PushSetupProps) {
  const [loading, setLoading] = useState(false)
  const [message, setMessage] = useState('')

  const [enabled, setEnabled] = useState<boolean | null>(null)
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    let active = true
    async function check() {
      if (!('serviceWorker' in navigator) || !('Notification' in window) || Notification.permission !== 'granted') return false
      const registration = await navigator.serviceWorker.getRegistration()
      const subscription = await registration?.pushManager?.getSubscription()
      if (!subscription) return false
      const response = await apiFetch('/api/push-subscriptions/status', {
        method: 'POST', headers: {'Content-Type':'application/json'},
        body: JSON.stringify({endpoint: subscription.endpoint}),
      })
      if (!response.ok) throw new Error()
      return (await response.json()).enabled === true
    }
    void check().then(value => { if (active) setEnabled(value) }).catch(() => {
      if (active) setMessage('Không kiểm tra được trạng thái thông báo.')
    })
    return () => { active = false }
  }, [deviceId, retry])

  async function enablePush(): Promise<void> {
    setLoading(true)
    setMessage('')

    try {
      if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        throw new Error('Thiết bị này chưa hỗ trợ thông báo đẩy.')
      }

      if (enabled) {
        const registration = await navigator.serviceWorker.ready
        const subscription = await registration.pushManager.getSubscription()
        if (subscription) {
          const response = await apiFetch('/api/push-subscriptions', {
            method:'DELETE', headers:{'Content-Type':'application/json'},
            body: JSON.stringify({endpoint:subscription.endpoint}),
          })
          if (!response.ok) throw new Error('Không thể tắt thông báo. Hãy thử lại.')
          setEnabled(false)
          await subscription.unsubscribe()
        }
        setEnabled(false)
        setMessage('Đã tắt thông báo trên máy này.')
        return
      }
      const permission = await window.Notification.requestPermission()
      if (permission !== 'granted') throw new Error('Bạn chưa cho phép thông báo.')

      const configResponse = await apiFetch('/api/push/public-key', { credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
      if (!configResponse.ok) throw new Error('Không thể tải cấu hình thông báo.')
      const config = (await configResponse.json() as { data: PushConfig }).data
      if (!config.enabled || !config.public_key) throw new Error('Thông báo đẩy chưa được cấu hình.')

      const registration = await navigator.serviceWorker.ready
      const subscription = await registration.pushManager.getSubscription() ?? await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: decodeBase64Url(config.public_key) })
      const body = subscription.toJSON()
      const response = await apiFetch('/api/push-subscriptions', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json', ...(deviceId ? { 'X-Device-Id': deviceId } : {}) },
        body: JSON.stringify({ endpoint: body.endpoint, public_key: body.keys?.p256dh, auth_token: body.keys?.auth, content_encoding: 'aes128gcm' }),
      })
      if (!response.ok) throw new Error('Không thể lưu thiết bị nhận thông báo.')
      setEnabled(true)
      setMessage('Đã bật thông báo trên thiết bị này.')
    } catch (error) {
      setMessage(error instanceof Error ? error.message : 'Không thể bật thông báo.')
    } finally {
      setLoading(false)
    }
  }

  return <div className="push-setup"><button className="secondary-button" type="button" onClick={enabled === null ? () => { setMessage(''); setRetry(n => n + 1) } : enablePush} disabled={loading || (enabled === null && !message)}>{loading ? 'Đang cập nhật…' : enabled === null ? (message ? 'Kiểm tra lại' : 'Đang kiểm tra…') : enabled ? 'Tắt thông báo trên máy này' : 'Bật thông báo trên máy này'}</button>{message && <p className="notice">{message}</p>}</div>
}
