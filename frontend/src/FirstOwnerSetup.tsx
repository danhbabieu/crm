import { useState } from 'react'
import { Passkeys } from '@laravel/passkeys'

export function FirstOwnerSetup({ invite }: { invite: string }) {
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  async function register() {
    setBusy(true)
    try {
      Passkeys.configure({ fetch: { headers: { 'X-Enrollment': invite } } })
      const result = await Passkeys.register({
        name: 'iPhone của Chủ',
        routes: { options: '/passkeys/first-owner/options', submit: '/passkeys/first-owner' },
      })
      if (!('device_id' in result) || typeof result.device_id !== 'number') throw new Error('Thiếu mã thiết bị.')
      localStorage.setItem('crm.approved-device-id', String(result.device_id))
      location.replace('/')
    } catch {
      setMessage('Chưa đăng ký được. Hãy thử lại trên Safari hoặc yêu cầu mã mới nếu mã đã hết hạn.')
    } finally {
      setBusy(false)
    }
  }
  return <main className="auth-screen"><h1>Kích hoạt tài khoản Chủ</h1>
    <p>Tạo passkey trên iPhone này, sau đó đăng nhập vào Kho bằng Face ID.</p>
    <button className="primary-button" disabled={busy} onClick={register}>{busy ? 'Đang đăng ký…' : 'Tạo passkey'}</button>
    <p role="status">{message}</p></main>
}
