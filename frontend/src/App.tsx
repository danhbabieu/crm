import { apiFetch } from './http'
import { useCallback, useEffect, useState } from 'react'
import { usePasskeyVerify } from '@laravel/passkeys/react'
import { InventoryScreen } from './components/InventoryScreen'
import { FinancePanel } from './components/FinancePanel'
import { NotificationPanel } from './components/NotificationPanel'
import './App.css'

type Device = {
  id: number
  name: string
  platform: string
  status: 'PENDING' | 'ACTIVE' | 'REVOKED'
  user?: { name: string; email: string }
}

type Session = {
  id: number
  name: string
  email: string
  role: string | null
  permissions: string[]
  device: Device
}

type SessionLoadResult =
  | { status: 'authenticated'; session: Session }
  | { status: 'pending'; device: Device }
  | { status: 'needs-device' }
  | { status: 'revoked' }
  | { status: 'unavailable' }

const deviceIdKey = 'crm.approved-device-id'
const fingerprintKey = 'crm.device-fingerprint'

function getDeviceFingerprint(): string {
  const saved = window.localStorage.getItem(fingerprintKey)
  if (saved) return saved

  const fingerprint = crypto.randomUUID()
  window.localStorage.setItem(fingerprintKey, fingerprint)
  return fingerprint
}

function App() {
  const [session, setSession] = useState<Session | null>(null)
  const [pendingDevice, setPendingDevice] = useState<Device | null>(null)
  const [authenticatedWithoutDevice, setAuthenticatedWithoutDevice] = useState(false)
  const [devices, setDevices] = useState<Device[]>([])
  const [loading, setLoading] = useState(true)
  const [message, setMessage] = useState('')
  const [activeTab, setActiveTab] = useState<'inventory' | 'finance' | 'notifications'>('inventory')
  const focusProductId = Number(new URLSearchParams(window.location.search).get('product')) || null

  const deviceId = window.localStorage.getItem(deviceIdKey)

  const loadSession = useCallback(async (): Promise<SessionLoadResult> => {
    const response = await apiFetch('/api/me', {
      credentials: 'include', cache: 'no-store',
      headers: deviceId ? { 'X-Device-Id': deviceId } : {},
    })

    if (response.ok) {
      return { status: 'authenticated', session: await response.json() as Session }
    }

    if (response.status === 403) {
      const fingerprint = window.localStorage.getItem(fingerprintKey)
      if (!fingerprint) return { status: 'needs-device' }
      const current = await apiFetch('/api/devices/current', {
        headers: { 'X-Device-Fingerprint': fingerprint }, cache: 'no-store',
      })
      if (current.status === 404) return { status: 'needs-device' }
      if (!current.ok) return { status: 'unavailable' }
      const { data: device } = await current.json() as { data: Device }
      if (device.status === 'PENDING') return { status: 'pending', device }
      if (device.status === 'REVOKED') return { status: 'revoked' }
      const verified = await apiFetch('/api/me', { headers: { 'X-Device-Id': String(device.id) }, cache: 'no-store' })
      if (!verified.ok) return { status: 'unavailable' }
      window.localStorage.setItem(deviceIdKey, String(device.id))
      return { status: 'authenticated', session: await verified.json() as Session }
    }

    return { status: 'unavailable' }
  }, [deviceId])

  const showSession = useCallback((result: SessionLoadResult) => {
    setSession(result.status === 'authenticated' ? result.session : null)
    setPendingDevice(result.status === 'pending' ? result.device : null)
    setAuthenticatedWithoutDevice(result.status === 'needs-device')
    const notices = {
      authenticated: '', unavailable: '', pending: 'Thiết bị đang chờ Chủ duyệt.',
      'needs-device': 'Trình duyệt này chưa có đăng ký thiết bị.',
      revoked: 'Đăng ký của trình duyệt này đã bị thu hồi.',
    }
    setMessage(notices[result.status])
    setLoading(false)
  }, [])

  const refreshSession = useCallback(async () => {
    try { showSession(await loadSession()) }
    catch { setMessage('Không kết nối được. Vui lòng thử lại.') }
  }, [loadSession, showSession])

  useEffect(() => {
    let active = true
    void loadSession().then(result => { if (active) showSession(result) })
      .catch(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [loadSession, showSession])

  const passkey = usePasskeyVerify({
    onSuccess: () => {
      refreshSession()
    },
  })

  async function requestDevice(): Promise<void> {
    setMessage('')
    const response = await apiFetch('/api/devices', {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name: 'iPhone', platform: 'ios', fingerprint: getDeviceFingerprint() }),
    })

    if (!response.ok) {
      setMessage('Không thể gửi yêu cầu thiết bị. Vui lòng đăng nhập lại.')
      return
    }

    const body = await response.json() as { data: Device }
    window.localStorage.setItem(deviceIdKey, String(body.data.id))
    setPendingDevice(body.data)
    setMessage('Đã gửi yêu cầu. Chờ Chủ duyệt máy này.')
  }

  const loadDevices = useCallback(async (): Promise<Device[] | null> => {
    const response = await apiFetch('/api/devices', { credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    if (!response.ok) return null
    return (await response.json() as { data: Device[] }).data
  }, [deviceId])

  async function approveDevice(id: number): Promise<void> {
    await apiFetch(`/api/devices/${id}/approve`, { method: 'POST', credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    const nextDevices = await loadDevices()
    if (nextDevices) setDevices(nextDevices)
  }

  async function revokeDevice(id: number): Promise<void> {
    await apiFetch(`/api/devices/${id}/revoke`, { method: 'POST', credentials: 'include', headers: deviceId ? { 'X-Device-Id': deviceId } : {} })
    const nextDevices = await loadDevices()
    if (nextDevices) setDevices(nextDevices)
  }

  useEffect(() => {
    if (session?.role !== 'OWNER') return
    let active = true
    void loadDevices().then((nextDevices) => {
      if (active && nextDevices) setDevices(nextDevices)
    })

    return () => { active = false }
  }, [loadDevices, session?.role])

  if (loading) return <main className="loading-screen">Đang mở Kho…</main>

  if (authenticatedWithoutDevice && !pendingDevice && !session) {
    return (
      <main className="auth-screen">
        <h1>Đăng ký trình duyệt này</h1>
        <p>Anh đã đăng nhập. Đăng ký thiết bị để Chủ có thể duyệt quyền vào kho.</p>
        <button className="primary-button" onClick={requestDevice}>Đăng ký iPhone này</button>
        {message && <p className="notice">{message}</p>}
      </main>
    )
  }

  if (!session && !pendingDevice) {
    return (
      <main className="auth-screen">
        <div className="brand-mark">C</div>
        <p className="eyebrow">CRM NỘI BỘ</p>
        <h1>Kho trong tầm tay.</h1>
        <p className="muted">Đăng nhập nhanh bằng passkey và Face ID trên iPhone đã được duyệt.</p>
        <input className="sr-only" autoComplete="email webauthn" aria-label="Tài khoản passkey" />
        <button className="primary-button" onClick={() => passkey.verify()} disabled={!passkey.isSupported || passkey.isLoading}>
          {passkey.isLoading ? 'Đang xác thực…' : 'Đăng nhập bằng Face ID'}
        </button>
        {!passkey.isSupported && <p className="error-text">Trình duyệt này chưa hỗ trợ passkey.</p>}
        {passkey.error && <p className="error-text">{passkey.error}</p>}
        {message && <p className="notice">{message}</p>}
      </main>
    )
  }

  if (pendingDevice) {
    return (
      <main className="auth-screen">
        <div className="status-icon">⏳</div>
        <p className="eyebrow">THIẾT BỊ MỚI</p>
        <h1>Chờ Chủ duyệt máy.</h1>
        <p className="muted">Yêu cầu số {pendingDevice.id} của {pendingDevice.name} đang chờ duyệt. Dữ liệu nghiệp vụ vẫn được khóa cho đến khi duyệt.</p>
        <button className="secondary-button" onClick={refreshSession}>Kiểm tra lại</button>
        {message && <p className="notice">{message}</p>}
      </main>
    )
  }

  if (!session) return <main className="loading-screen">Đang xác thực…</main>

  return (
    <main className="app-shell">
      <header className="topbar">
        <div><p className="eyebrow">XIN CHÀO, {session.name.split(' ').at(-1)?.toUpperCase()}</p><h1>{activeTab === 'inventory' ? 'Kho hàng' : activeTab === 'finance' ? 'Công việc' : 'Thông báo'}</h1></div>
        <button className="secondary-button" aria-label="Đăng xuất" title="Đăng xuất" onClick={async () => {
          const response = await apiFetch('/passkeys/logout', { method: 'POST' })
          if (response.ok) location.replace('/')
        }}>Đăng xuất</button>
      </header>
      {activeTab === 'inventory' ? <InventoryScreen deviceId={deviceId} userId={session.id} focusProductId={focusProductId} /> : activeTab === 'finance' ? <FinancePanel deviceId={deviceId} role={session.role} /> : <NotificationPanel deviceId={deviceId} />}
      {session.role === 'OWNER' && <section className="approval-card"><div className="section-heading"><div><p className="eyebrow">QUẢN TRỊ</p><h2>Phê duyệt thiết bị</h2></div><span className="count-badge">{devices.filter((device) => device.status === 'PENDING').length}</span></div>{devices.filter((device) => device.status === 'PENDING').map((device) => <div className="device-row" key={device.id}><div><strong>{device.name}</strong><span>{device.user?.name ?? 'Nhân viên'} · {device.platform}</span></div><button className="small-button" onClick={() => approveDevice(device.id)}>Duyệt</button></div>)}{devices.filter((device) => device.status === 'PENDING').length === 0 && <p className="muted">Không có máy đang chờ.</p>}<details className="device-history"><summary>Thiết bị đã duyệt / thu hồi</summary>{devices.filter((device) => device.status !== 'PENDING').map((device) => <div className="device-row" key={device.id}><div><strong>{device.name}</strong><span>{device.user?.name ?? 'Nhân viên'} · {device.status}</span></div>{device.status === 'ACTIVE' && <button className="small-button danger-button" onClick={() => revokeDevice(device.id)}>Thu hồi</button>}</div>)}</details></section>}
      <button className="secondary-button" onClick={requestDevice}>Đăng ký máy mới</button>
      <nav className="bottom-nav" aria-label="Điều hướng chính"><button className={activeTab === 'inventory' ? 'selected' : ''} type="button" onClick={() => setActiveTab('inventory')}><span>⌂</span>Kho</button><button type="button"><span>▱</span>Đơn</button><button className={activeTab === 'finance' ? 'selected' : ''} type="button" onClick={() => setActiveTab('finance')}><span>✓</span>Việc</button><button className={activeTab === 'notifications' ? 'selected' : ''} type="button" onClick={() => setActiveTab('notifications')}><span>◌</span>Thông báo</button><button type="button"><span>◉</span>Tôi</button></nav>
    </main>
  )
}

export default App
