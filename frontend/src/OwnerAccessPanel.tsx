import { useCallback, useEffect, useState } from 'react'
import { apiFetch } from './http'
import { EnrollmentReview } from './MemberEnrollment'
import { Icon } from './components/Icon'

type Member = { workflow_denied?:string[]|null; id: number; name: string; phone: string | null; is_active: boolean; role_id: number | null }
type Device = { id: number; user_id: number; name: string; platform: string; status: 'PENDING' | 'ACTIVE' | 'REVOKED' }
type Role = { id: number; label: string; key: string }
type Access = { open: boolean; users: Member[]; devices: Device[]; roles: Role[] }
type FieldPermissionMatrix = { fields: { key: string; label: string }[]; roles: (Role & { fields: string[] })[] }
const roleLabel = (role: Role) => role.key === 'SELLER' ? 'Kinh doanh' : role.label

export function OwnerAccessPanel({ currentUser, currentDevice }: { currentUser: number; currentDevice: number }) {
  const [access, setAccess] = useState<Access | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [fieldPermissions, setFieldPermissions] = useState<FieldPermissionMatrix | null>(null)
  const load = useCallback(async (): Promise<Access> => {
    const [admission, devices, members] = await Promise.all(['/api/admission', '/api/devices', '/api/users'].map(url => apiFetch(url, { cache: 'no-store' })))
    if (!admission.ok || !devices.ok || !members.ok) throw new Error('Chưa tải được quyền truy cập.')
    const { data: users, roles } = await members.json()
    return { open: (await admission.json()).open, devices: (await devices.json()).data, users, roles }
  }, [])

  const refresh = () => load().then(setAccess)
  const loadFieldPermissions = useCallback(async (): Promise<FieldPermissionMatrix> => {
    const response = await apiFetch('/api/product-field-permissions', { cache: 'no-store' })
    if (!response.ok) throw new Error('Chưa tải được ma trận quyền sửa trường.')
    return await response.json() as FieldPermissionMatrix
  }, [])

  useEffect(() => {
    let active = true
    void load().then(result => { if (active) setAccess(result) })
      .catch(() => { if (active) setError('Chưa tải được quyền truy cập.') })
    return () => { active = false }
  }, [load])

  useEffect(() => {
    let active = true
    void loadFieldPermissions().then(result => { if (active) setFieldPermissions(result) })
      .catch(() => { if (active) setError('Chưa tải được ma trận quyền sửa trường.') })
    return () => { active = false }
  }, [loadFieldPermissions])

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
    const active = access?.devices.filter(item => item.user_id === device.user_id && item.status === 'ACTIVE') ?? []
    if (active.length > 1) {
      setError('Tài khoản đang có nhiều máy hoạt động. Tải lại danh sách và chỉ giữ máy đang dùng gần nhất trước khi duyệt.')
      return
    }
    const previous = active[0]
    if (previous && !window.confirm('Tiếp tục sẽ thu hồi ' + previous.name + ' (#' + previous.id + ').')) {
      setError('Đã hủy duyệt máy; máy hiện tại vẫn được giữ nguyên.')
      return
    }
    void change('/api/devices/' + device.id + (device.status === 'REVOKED' ? '/restore' : '/approve'), 'POST', {
      expected_device_id: previous?.id ?? null,
    })
  }

  async function saveRoleFields(roleId: number, fields: string[]): Promise<void> {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      const response = await apiFetch(`/api/roles/${roleId}/product-field-permissions`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ fields }),
      })
      if (!response.ok) {
        const details = await response.json().catch(() => ({}))
        throw new Error(details.message ?? 'Không thể lưu ma trận quyền.')
      }
      setFieldPermissions(await response.json() as FieldPermissionMatrix)
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Chưa kết nối được.')
    } finally {
      setBusy(false)
    }
  }

  return <section className="approval-card">
    <h2>Quản trị truy cập</h2>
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
        return <div key={device.id} className="device-row"><div><strong>{member.name} · {member.phone}</strong><span>{device.name} · #{device.id}</span></div><button className="small-button" onClick={() => activate(device)}><Icon name="check" />Duyệt máy</button></div>
      })}
      <details><summary>Thành viên, vai trò và máy đã cấp</summary>
        {access.users.map(member => {
          const role = access.roles.find(role => role.id === member.role_id)
          return <details key={member.id} className="access-member">
          <summary>
            <span className="access-member-summary">
              <strong>{member.name}{member.is_active ? '' : ' · Đã khóa'}</strong>
              <span>{role ? roleLabel(role) : 'Chưa cấp quyền'}</span>
              <span className="access-member-phone">{member.phone || 'Chưa có số điện thoại'}</span>
            </span>
          </summary>
          {access.roles.find(r=>r.id===member.role_id)?.key!=='OWNER' && <fieldset><legend>Quyền trong phạm vi vai trò</legend>{Object.entries({'orders.manage':'Chốt bán','delivery.manage':'Thao tác giao và báo nộp','finance.manage':'Xử lý sổ quỹ'}).filter(([key])=>{
            const role=access.roles.find(r=>r.id===member.role_id)?.key
            return role && (key==='finance.manage'?role==='ACCOUNTANT':key==='orders.manage'?role!=='DELIVERY':true)
          }).map(([key,label])=><label key={key}><input type="checkbox" checked={!member.workflow_denied?.includes(key)} onChange={e=>{
            const denied=(member.workflow_denied??[]).filter(v=>v!==key)
            void change('/api/users/'+member.id+'/workflow-access','PATCH',{denied:e.target.checked?denied:[...denied,key]})
          }}/>{label}</label>)}</fieldset>}
          <form key={member.phone} onSubmit={event => {
            event.preventDefault()
            void change('/api/users/' + member.id + '/phone', 'PATCH', { phone: new FormData(event.currentTarget).get('phone') })
          }}>
            <label>Số điện thoại <input name="phone" type="tel" required defaultValue={member.phone ?? ''} /></label>
            <button className="small-button" aria-label="Lưu số điện thoại" title="Lưu"><Icon name="save" /><span className="sr-only">Lưu</span></button>
          </form>
          {member.id !== currentUser && <>
            <label>Vai trò <select value={member.role_id ?? ''} onChange={event => {
              const role = access.roles.find(r => r.id === Number(event.target.value))
              if (role && window.confirm('Đổi vai trò của ' + member.name + ' thành ' + roleLabel(role) + '?')) void change('/api/users/' + member.id + '/role', 'PATCH', { role_id: role.id })
            }}><option value="" disabled>Chưa cấp quyền</option>{access.roles.map(role => <option key={role.id} value={role.id}>{roleLabel(role)}</option>)}</select></label>
            <button className="small-button" onClick={() => {
              if (!member.is_active || window.confirm('Khóa ' + member.name + ' và thu hồi toàn bộ máy?')) void change('/api/users/' + member.id + '/status', 'PATCH', { is_active: !member.is_active })
            }}><Icon name={member.is_active ? 'lock' : 'unlock'} />{member.is_active ? 'Khóa thành viên' : 'Mở khóa thành viên'}</button>
          </>}
          {access.devices.filter(device => device.user_id === member.id).map(device => <div key={device.id} className="device-row">
            <div><strong>{device.name} · #{device.id}</strong><span>{({ ACTIVE: 'Đã duyệt', PENDING: 'Chờ duyệt', REVOKED: 'Đã thu hồi' })[device.status]}</span></div>
            {member.is_active && (device.status === 'ACTIVE'
              ? device.id !== currentDevice && <button className="small-button" onClick={() => {
                if (window.confirm('Thu hồi máy này?')) void change('/api/devices/' + device.id + '/revoke', 'POST')
              }}><Icon name="cancel" />Thu hồi</button>
              : <button className="small-button" onClick={() => activate(device)}><Icon name="check" />{device.status === 'PENDING' ? 'Duyệt máy' : 'Cấp lại quyền'}</button>)}
          </div>)}
        </details>})}
      </details>
      <details className="product-field-permission-settings"><summary>Quyền sửa thông tin sản phẩm</summary>
        <p className="muted">Chọn trường mỗi vai trò được sửa. Thay đổi có hiệu lực ngay và được ghi lịch sử.</p>
        {fieldPermissions?.roles.map(role => <details key={role.id} className="product-field-role"><summary>{roleLabel(role)}</summary>
          {fieldPermissions.fields.map(field => <label key={field.key} className="product-field-permission-row"><input type="checkbox" checked={role.fields.includes(field.key)} onChange={event => {
            const nextFields = event.target.checked ? [...role.fields, field.key] : role.fields.filter(key => key !== field.key)
            void saveRoleFields(role.id, nextFields)
          }} /> {field.label}</label>)}
        </details>)}
        {!fieldPermissions && <p className="muted">Đang tải quyền sửa trường…</p>}
      </details>
    </fieldset>}
    <button className="icon-button" aria-label="Cập nhật danh sách" title="Cập nhật danh sách" onClick={() => void refresh().catch(() => setError('Chưa kết nối được.'))}><Icon name="refresh" /></button>
  </section>
}
