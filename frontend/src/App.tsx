import { apiFetch } from './http'
import { useCallback, useEffect, useState } from 'react'
import { usePasskeyVerify } from '@laravel/passkeys/react'
import { InventoryScreen } from './components/InventoryScreen'
import { OperationsStatus } from './components/OperationsStatus'
import { CashBook, OrderBoard } from './components/Settlement'
import { FinancePanel } from './components/FinancePanel'
import { NotificationPanel } from './components/NotificationPanel'
import { MemberEnrollment } from './MemberEnrollment'
import { OwnerAccessPanel } from './OwnerAccessPanel'
import { ScreenBoundary } from './components/ScreenBoundary'
import { Icon } from './components/Icon'
import { useIdleSession } from './useIdleSession'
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
  const [enrolling, setEnrolling] = useState(false)
  const [loading, setLoading] = useState(true)
  const [message, setMessage] = useState('')
  const [unreadCount, setUnreadCount] = useState(0)
  const [refreshVersion, setRefreshVersion] = useState(0)
  const [activeTab, setActiveTab] = useState<'inventory' | 'orders' | 'finance' | 'notifications' | 'profile'>(() => {
    const params=new URLSearchParams(location.search)
    if(params.has('order')||params.has('delivery')) return 'orders'
    if(params.has('cash')||params.has('handover')||params.has('owner_handover')) return 'finance'
    if(params.has('device')||params.has('approved_device')) return 'profile'
    return 'inventory'
  })
  useIdleSession(Boolean(session || pendingDevice || authenticatedWithoutDevice))
  const intakeOpen = document.querySelector('meta[name="crm-admission"]')?.getAttribute('content') !== 'closed'
  const focusProductId = Number(new URLSearchParams(window.location.search).get('product')) || null

  const deviceId = window.localStorage.getItem(deviceIdKey)

  const approvedId=session?.device?.id
  useEffect(()=>{
    if(!approvedId || !('serviceWorker' in navigator) || !('Notification' in window) || Notification.permission!=='granted') return
    const controller=new AbortController()
    async function syncExistingSubscription() {
      const registration=await navigator.serviceWorker.getRegistration()
      const sub=await registration?.pushManager?.getSubscription()
      if(sub&&!controller.signal.aborted) await apiFetch('/api/push-subscriptions/status',{
        method:'POST',signal:controller.signal,headers:{'Content-Type':'application/json'},body:JSON.stringify({endpoint:sub.endpoint})
      })
    }
    void syncExistingSubscription().catch(()=>{})
    return ()=>controller.abort()
  },[approvedId])

  const refreshUnreadCount = useCallback(async (): Promise<void> => {
    if (!session) return

    try {
      const response = await apiFetch('/api/notifications', {
        credentials: 'include',
        headers: deviceId ? { 'X-Device-Id': deviceId } : {},
      })
      if (response.ok) {
        const body = await response.json() as { unread_count: number }
        setUnreadCount(body.unread_count)
      }
    } catch {
      // Keep the last known badge while the network is temporarily unavailable.
    }
  }, [deviceId, session])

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
      authenticated: '', unavailable: '', pending: 'Thiết bị đang chờ Người làm thuê duyệt.',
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

  useEffect(() => {
    if (!pendingDevice) return
    const timer = window.setInterval(() => { void refreshSession() }, 5000)
    return () => window.clearInterval(timer)
  }, [pendingDevice, refreshSession])

  useEffect(() => {
    if (!session) return

    const initialRefresh = window.setTimeout(() => { void refreshUnreadCount() }, 0)
    const timer = window.setInterval(() => { void refreshUnreadCount() }, 20000)
    const onFocus = (): void => { void refreshUnreadCount() }
    window.addEventListener('focus', onFocus)
    return () => {
      window.clearInterval(timer)
      window.clearTimeout(initialRefresh)
      window.removeEventListener('focus', onFocus)
    }
  }, [refreshUnreadCount, session])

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
      const details = await response.json().catch(() => ({})) as { message?: string }
      setMessage(details.message ?? 'Không thể gửi yêu cầu thiết bị. Vui lòng đăng nhập lại.')
      return
    }

    const body = await response.json() as { data: Device }
    window.localStorage.setItem(deviceIdKey, String(body.data.id))
    setPendingDevice(body.data)
    setMessage('Đã gửi yêu cầu. Chờ Người làm thuê duyệt máy này.')
  }

  if (loading) return <main className="loading-screen" aria-busy="true"><strong>Tăng tốc</strong><span role="status">Đang kiểm tra đăng nhập…</span></main>

  if (authenticatedWithoutDevice && !pendingDevice && !session) {
    return (
      <main className="auth-screen">
        <h1>Đăng ký trình duyệt này</h1>
        <p>Anh đã đăng nhập. Đăng ký thiết bị để Người làm thuê có thể duyệt quyền vào kho.</p>
        <button className="primary-button" onClick={requestDevice}>Đăng ký iPhone này</button>
        {message && <p className="notice">{message}</p>}
      </main>
    )
  }

  if (!session && !pendingDevice) {
    if (enrolling && intakeOpen) return <main className="auth-screen"><MemberEnrollment /><button className="secondary-button" onClick={() => setEnrolling(false)}>Quay lại</button></main>
    return (
      <main className="auth-screen">
        <h1>Tăng tốc</h1>
        <input className="sr-only" autoComplete="email webauthn" aria-label="Tài khoản passkey" />
        <button className="primary-button" onClick={() => passkey.verify()} disabled={!passkey.isSupported || passkey.isLoading}>
          {passkey.isLoading ? 'Đang xác thực…' : 'Đăng nhập bằng Face ID'}
        </button>
        {intakeOpen && <button className="secondary-button" onClick={() => setEnrolling(true)}>Đăng ký máy</button>}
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
        <h1>Chờ Người làm thuê duyệt máy.</h1>
        <p className="muted">Yêu cầu số {pendingDevice.id} của {pendingDevice.name} đang chờ duyệt. Dữ liệu nghiệp vụ vẫn được khóa cho đến khi duyệt.</p>
        <button className="secondary-button" onClick={refreshSession}>Kiểm tra lại</button>
        {message && <p className="notice">{message}</p>}
      </main>
    )
  }

  if (!session) return <main className="loading-screen">Đang xác thực…</main>

  const can = (permission: string) => !!session.role && session.permissions.includes(permission)
  const manager = can('finance.manage') && ['ACCOUNTANT', 'OWNER'].includes(session.role ?? '')
  const navigation = [
    { id: 'inventory', label: 'Kho', title: 'Kho hàng', icon: 'stock', visible: can('inventory.view') },
    { id: 'orders', label: 'Đơn', title: 'Đơn hàng', icon: 'order', visible: can('delivery.view') },
    { id: 'finance', label: 'Sổ quỹ', title: 'Sổ quỹ', icon: 'wallet', visible: manager },
    { id: 'notifications', label: 'Thông báo', title: 'Thông báo', icon: 'bell', visible: can('notifications.view') },
    { id: 'profile', label: 'Tôi', title: 'Tài khoản', icon: 'profile', visible: true },
  ] as const
  const available = navigation.filter(item => item.visible)
  const current = available.find(item => item.id === activeTab) ?? available[0]
  const tab = current.id
  return (
    <main className="app-shell">
      <header className="topbar">
        <h1>{current.title}</h1>
        <div className="topbar-actions">
          <button type="button" className="icon-button" aria-label="Tải lại nội dung" onClick={() => {setRefreshVersion(n => n + 1); void refreshUnreadCount()}}><Icon name="refresh" /></button>
        </div>
      </header>
      <ScreenBoundary key={tab + refreshVersion}>
      {!session.role ? <p className="notice">Chờ Người làm thuê cấp vai trò.</p> : tab === 'inventory' ? <InventoryScreen canSell={session.permissions.includes('orders.manage')} refreshVersion={refreshVersion} deviceId={deviceId} userId={session.id} userName={session.name} role={session.role} focusProductId={focusProductId} /> : tab === 'orders' ? <OrderBoard key={refreshVersion} manager={manager} role={session.role}/> : tab === 'finance' ? <><CashBook key={refreshVersion} owner={session.role==='OWNER'}/><details><summary>Phiếu theo quy trình cũ</summary><FinancePanel key={refreshVersion} deviceId={deviceId} role={session.role}/></details></> : tab === 'profile' ? <section className="settlement-card"><strong>{session.name}</strong><p>{({OWNER:'Người làm thuê',ACCOUNTANT:'Kế toán',SELLER:'Kinh doanh',DELIVERY:'Vận chuyển'} as Record<string,string>)[session.role]}</p></section> : <NotificationPanel key={refreshVersion} deviceId={deviceId} onUnreadCount={setUnreadCount} />}
      {tab==='profile'&&<button type="button" className="secondary-button profile-signout" onClick={async()=>{
        const response=await apiFetch('/passkeys/logout',{method:'POST'})
        if(response.ok)location.replace('/')
        else setMessage('Chưa đăng xuất được. Vui lòng thử lại.')
      }}><Icon name="logout"/> Đăng xuất</button>}
      {tab==='profile'&&message&&<p role="status">{message}</p>}
      {tab === 'profile' && session.role === 'OWNER' && <><details className="settlement-card"><summary>Vận hành hệ thống</summary><OperationsStatus key={refreshVersion}/></details><OwnerAccessPanel key={refreshVersion} currentUser={session.id} currentDevice={session.device.id} /></>}
      </ScreenBoundary>
      <nav className="bottom-nav" aria-label="Điều hướng chính">
        {available.map(item => <button key={item.id} type="button" className={tab===item.id?'selected':''}
          aria-current={tab===item.id?'page':undefined}
          aria-label={item.id==='notifications'&&unreadCount>0?`Thông báo, ${unreadCount} chưa đọc`:undefined}
          onClick={() => {setActiveTab(item.id);window.scrollTo(0,0)}}>
          {item.icon==='bell' ? <span className="nav-bell"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></svg>{unreadCount>0&&<i className="nav-notification-dot"/>}</span> : <Icon name={item.icon}/>}
          {item.label}
        </button>)}
      </nav>
    </main>
  )
}

export default App
