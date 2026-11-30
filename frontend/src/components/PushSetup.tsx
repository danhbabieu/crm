import { apiFetch } from '../http'
import { useState } from 'react'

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

  async function enablePush(): Promise<void> {
    setLoading(true)
    setMessage('')

    try {
      if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        throw new Error('Thiết bị này chưa hỗ trợ thông báo đẩy.')
      }

      const permission = await window.Notification.requestPermission()
      if (permission !== 'granted') throw new Error('Bạn chưa cho phép thông báo.')

      const configResponse = await apiFetch('/api/push/public-key', { credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
      if (!configResponse.ok) throw new Error('Không thể tải cấu hình thông báo.')
      const config = (await configResponse.json() as { data: PushConfig }).data
      if (!config.enabled || !config.public_key) throw new Error('Thông báo đẩy chưa được cấu hình.')

      const registration = await navigator.serviceWorker.ready
      const subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: decodeBase64Url(config.public_key) })
      const body = subscription.toJSON()
      const response = await apiFetch('/api/push-subscriptions', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json', ...(deviceId ? { 'X-Device-Id': deviceId } : {}) },
        body: JSON.stringify({ endpoint: body.endpoint, public_key: body.keys?.p256dh, auth_token: body.keys?.auth, content_encoding: 'aes128gcm' }),
      })
      if (!response.ok) throw new Error('Không thể lưu thiết bị nhận thông báo.')
      setMessage('Đã bật thông báo trên thiết bị này.')
    } catch (error) {
      setMessage(error instanceof Error ? error.message : 'Không thể bật thông báo.')
    } finally {
      setLoading(false)
    }
  }

  return <div className="push-setup"><button className="secondary-button" type="button" onClick={enablePush} disabled={loading}>{loading ? 'Đang bật…' : 'Bật thông báo trên máy này'}</button>{message && <p className="notice">{message}</p>}</div>
}
