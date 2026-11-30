import { useCallback, useEffect, useState } from 'react'
import { apiFetch } from './http'
import { EnrollmentReview } from './MemberEnrollment'

type Member = { id: number; name: string; phone: string | null; is_active: boolean; role_id: number | null }
type Device = { id: number; user_id: number; name: string; platform: string; status: 'PENDING' | 'ACTIVE' | 'REVOKED' }
type Role = { id: number; label: string; key: string }
type Access = { open: boolean; users: Member[]; devices: Device[]; roles: Role[] }

export function OwnerAccessPanel({ currentUser, currentDevice }: { currentUser: number; currentDevice: number }) {
  const [access, setAccess] = useState<Access | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const load = useCallback(async (): Promise<Access> => {
    const [admission, devices, members] = await Promise.all(['/api/admission', '/api/devices', '/api/users'].map(url => apiFetch(url, { cache: 'no-store' })))
    if (!admission.ok || !devices.ok || !members.ok) throw new Error('Chưa tải được quyền truy cập.')
    const { data: users, roles } = await members.json()
    return { open: (await admission.json()).open, devices: (await devices.json()).data, users, roles }
  }, [])

  const refresh = () => load().then(setAccess)
  useEffect(() => {
    let active = true
    void load().then(result => { if (active) setAccess(result) })
      .catch(() => { if (active) setError('Chưa tải được quyền truy cập.') })
    return () => { active = false }
  }, [load])

  async function change(url: string, method: 'POST' | 'PATCH', body?: object) {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      const response = await apiFetch(url, {
        method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined,
      })
      if (!response.ok) {
        const details = await response.json().catch(() => ({}))
        throw new Error(details.errors?.phone?.[0] ?? details.message ?? 'Thao tác chưa thành công.')
      }
      await refresh()
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Chưa kết nối được.')
    } finally { setBusy(false) }
  }

  function activate(device: Device) {
    const previous = access?.devices.find(item => item.user_id === device.user_id && item.status === 'ACTIVE')
    if (previous && !window.confirm('Tiếp tục sẽ thu hồi ' + previous.name + ' (#' + previous.id + ').')) return
    void change('/api/devices/' + device.id + (device.status === 'REVOKED' ? '/restore' : '/approve'), 'POST')
  }

  return <section className="approval-card">
    <h2>Quyền truy cập</h2>
    {error && <p role="alert">{error}</p>}
    {access && <fieldset disabled={busy} className="access-controls">
      <label><input type="checkbox" checked={access.open} onChange={event => {
        const open = event.target.checked
        if (open || window.confirm('Đóng tiếp nhận? Chỉ máy đã được nhận diện mới mở được đường dẫn.')) void change('/api/admission', 'PATCH', { open })
      }} /> Cho phép tiếp nhận máy mới</label>
      <EnrollmentReview devices={access.devices} />
      {access.devices.filter(device => device.status === 'PENDING').map(device => {
        const member = access.users.find(user => user.id === device.user_id)
        if (!member?.is_active) return null
        return <div key={device.id} className="device-row"><div><strong>{member.name} · {member.phone}</strong><span>{device.name} · #{device.id}</span></div><button className="small-button" onClick={() => activate(device)}>Duyệt máy</button></div>
      })}
      <details><summary>Thành viên và thiết bị</summary>
        {access.users.map(member => <details key={member.id} className="access-member">
          <summary>{member.name} · {member.phone || 'Chưa có số điện thoại'}{member.is_active ? '' : ' · Đã khóa'}</summary>
          <form key={member.phone} onSubmit={event => {
            event.preventDefault()
            void change('/api/users/' + member.id + '/phone', 'PATCH', { phone: new FormData(event.currentTarget).get('phone') })
          }}>
            <label>Số điện thoại <input name="phone" type="tel" required defaultValue={member.phone ?? ''} /></label>
            <button className="small-button">Lưu</button>
          </form>
          {member.id !== currentUser && <>
            <label>Vai trò <select value={member.role_id ?? ''} onChange={event => {
              const role = access.roles.find(r => r.id === Number(event.target.value))
              if (role && window.confirm('Đổi vai trò của ' + member.name + ' thành ' + role.label + '?')) void change('/api/users/' + member.id + '/role', 'PATCH', { role_id: role.id })
            }}><option value="" disabled>Chưa cấp quyền</option>{access.roles.map(role => <option key={role.id} value={role.id}>{role.label}</option>)}</select></label>
            <button className="small-button" onClick={() => {
              if (!member.is_active || window.confirm('Khóa ' + member.name + ' và thu hồi toàn bộ máy?')) void change('/api/users/' + member.id + '/status', 'PATCH', { is_active: !member.is_active })
            }}>{member.is_active ? 'Khóa thành viên' : 'Mở khóa thành viên'}</button>
          </>}
          {access.devices.filter(device => device.user_id === member.id).map(device => <div key={device.id} className="device-row">
            <div><strong>{device.name} · #{device.id}</strong><span>{({ ACTIVE: 'Đã duyệt', PENDING: 'Chờ duyệt', REVOKED: 'Đã thu hồi' })[device.status]}</span></div>
            {member.is_active && (device.status === 'ACTIVE'
              ? device.id !== currentDevice && <button className="small-button" onClick={() => {
                if (window.confirm('Thu hồi máy này?')) void change('/api/devices/' + device.id + '/revoke', 'POST')
              }}>Thu hồi</button>
              : <button className="small-button" onClick={() => activate(device)}>{device.status === 'PENDING' ? 'Duyệt máy' : 'Cấp lại quyền'}</button>)}
          </div>)}
        </details>)}
      </details>
    </fieldset>}
    <button className="small-button" onClick={() => void refresh().catch(() => setError('Chưa kết nối được.'))}>Cập nhật danh sách</button>
  </section>
}
