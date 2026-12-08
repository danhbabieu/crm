import { useState } from 'react'
import { Passkeys } from '@laravel/passkeys'

export function FirstOwnerSetup({ invite, recovery }: { invite: string; recovery: boolean }) {
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const existing = recovery && localStorage.getItem('crm.approved-device-id')
  async function register(keepExisting = false) {
    setBusy(true)
    try {
      Passkeys.configure({ fetch: { headers: { 'X-Enrollment': invite, 'X-Device-Id': existing || '' } } })
      const path = recovery ? location.pathname.replace(/\/$/, '') : '/passkeys/first-owner'
      if (keepExisting) {
        await Passkeys.verify({ routes: { options: path + '/existing/options', submit: path + '/existing' } })
        location.replace('/')
        return
      }
      const result = await Passkeys.register({
        name: 'iPhone của Người làm thuê',
        routes: { options: path + '/options', submit: path },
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
  return <main className="auth-screen"><h1>{recovery ? 'Khôi phục tài khoản Người làm thuê' : 'Kích hoạt tài khoản Người làm thuê'}</h1>
    {existing && <button className="secondary-button" disabled={busy} onClick={() => void register(true)}>Xác nhận máy cũ bằng Face ID</button>}
    <p>{recovery ? 'Nếu tạo passkey mới, máy và passkey cũ của Người làm thuê sẽ bị thu hồi sau khi tạo thành công.' : 'Tạo passkey trên iPhone này, sau đó đăng nhập bằng Face ID.'}</p>
    <button className="primary-button" disabled={busy} onClick={() => void register()}>{busy ? 'Đang đăng ký…' : 'Tạo passkey'}</button>
    <p role="status">{message}</p></main>
}
