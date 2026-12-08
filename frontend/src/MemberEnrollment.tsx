import { useEffect, useState } from 'react'
import { Passkeys } from '@laravel/passkeys'
import { apiFetch } from './http'
import { Icon } from './components/Icon'

type Status = { status: 'none' | 'pending' | 'approved' | 'rejected' | 'expired' | 'completed'; code?: string }
type Entry = { device_name: string; id: number; name: string; phone: string; confirmation_code: string; user_id: number | null; status: 'pending' | 'approved' }
type Review = { data: Entry[]; unlinked: { id: number; name: string; email: string }[] }

async function read<T>(url: string, body?: object): Promise<T> {
  const response = await apiFetch(url, {
    cache: 'no-store', method: body ? 'POST' : 'GET',
    headers: body ? { 'Content-Type': 'application/json' } : {},
    body: body ? JSON.stringify(body) : undefined,
  })
  if (response.status === 404 && url.startsWith('/enrollment')) {
    location.replace('/')
    throw new Error('Cổng tiếp nhận đã đóng.')
  }
  if (!response.ok) {
    const details = await response.json().catch(() => ({})) as { message?: string; errors?: Record<string, string[]> }
    const validationMessage = Object.values(details.errors ?? {}).flat()[0]
    const message = response.status === 429 ? 'Bạn đã thử nhiều lần. Hãy đợi một phút rồi thử lại.'
      : response.status === 419 ? 'Phiên đã hết hạn. Hãy tải lại trang.'
      : response.status === 422 ? validationMessage ?? details.message ?? 'Hãy kiểm tra số điện thoại và thông tin vừa nhập.'
      : response.status === 409 ? details.message ?? 'Thông tin đã thay đổi. Hãy tải lại để kiểm tra.'
      : details.message ?? 'Chưa thực hiện được. Vui lòng thử lại.'
    throw new Error(message)
  }
  return response.json() as Promise<T>
}

export function MemberEnrollment() {
  const [state, setState] = useState<Status | null>(null)
  const [phone, setPhone] = useState('')
  const [deviceName, setDeviceName] = useState(() => /iPhone/.test(navigator.userAgent) ? 'iPhone' : /Android/.test(navigator.userAgent) ? 'Android' : 'Trình duyệt mới')
  const [name, setName] = useState('')
  const [match, setMatch] = useState<string | null | undefined>(undefined)
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  async function refresh() { setState(await read<Status>('/enrollment/status')) }
  useEffect(() => {
    void read<Status>('/enrollment/status').then(setState).catch(() => setMessage('Không tải được trạng thái yêu cầu.'))
  }, [])
  useEffect(() => {
    if (state?.status !== 'pending') return
    const timer = window.setInterval(() => {
      void read<Status>('/enrollment/status').then(next => {
        setState(next)
        setMessage('')
      }).catch(() => undefined)
    }, 5000)
    return () => window.clearInterval(timer)
  }, [state?.status])
  async function run(action: () => Promise<void>) {
    setBusy(true)
    setMessage('')
    try { await action() } catch (e) { setMessage(e instanceof Error ? e.message : 'Vui lòng thử lại.') }
    finally { setBusy(false) }
  }
  async function submit() {
    if (match === undefined) {
      setMatch((await read<{ match: string | null }>('/enrollment/lookup', { phone })).match)
    } else {
      setState(await read<Status>('/enrollment', { phone, device_name: deviceName, ...(match === null ? { name } : { confirmed: true }) }))
    }
  }
  async function register() {
    try {
      await Passkeys.register({ name: 'Passkey thành viên', routes: { options: '/enrollment/options', submit: '/enrollment/passkey' } })
    } catch {
      throw new Error('Chưa tạo được passkey. Hãy thử lại trên thiết bị này.')
    }
    location.replace('/')
  }

  const form = state && ['none', 'rejected', 'expired'].includes(state.status)
  return <section className="approval-card">
    <h2>Đăng ký thiết bị</h2>
    {!state && !message && <p role="status">Đang kiểm tra yêu cầu đăng ký…</p>}
    {state?.status === 'rejected' && <p>Yêu cầu đã bị từ chối.</p>}
    {state?.status === 'expired' && <p>Yêu cầu đã hết hạn. Bạn có thể gửi lại.</p>}
    {form && <form className="customer-create" onSubmit={event => { event.preventDefault(); void run(submit) }}>
      <label>Số điện thoại<input className="sheet-input" type="tel" autoComplete="tel" required maxLength={32}
        value={phone} disabled={busy} onChange={event => { setPhone(event.target.value); setMatch(undefined); setName('') }} /></label>
      {match === null && <label>Họ tên<input className="sheet-input" required maxLength={100} autoComplete="name"
        value={name} onChange={event => setName(event.target.value)} /></label>}
      {typeof match === 'string' && <p>Thành viên có tên <strong>{match}</strong>. Xác nhận nếu đây là tài khoản của bạn.</p>}
      {match !== undefined && <label>Tên máy<input className="sheet-input" value={deviceName} onChange={event => setDeviceName(event.target.value)} required maxLength={120} /></label>}
      <button className="secondary-button" disabled={busy}>{match === undefined ? 'Kiểm tra số điện thoại' : match === null ? 'Gửi yêu cầu' : 'Xác nhận và gửi yêu cầu'}</button>
    </form>}
    {state?.status === 'pending' && <div role="status"><p>Chờ duyệt máy. Gửi mã này cho Người làm thuê.</p><strong className="enrollment-code">{state.code}</strong></div>}
    {(!state || state.status === 'pending') && <button className="small-button" disabled={busy} onClick={() => void run(refresh)}>Kiểm tra trạng thái</button>}
    {state?.status === 'approved' && <><p>Người làm thuê đã duyệt thiết bị này.</p><button className="primary-button" disabled={busy} onClick={() => void run(register)}>Tạo passkey trên máy này</button></>}
    {state?.status === 'completed' && <p>Đã đăng ký. Mở Tăng tốc từ màn hình chính và đăng nhập bằng Face ID.</p>}
    {message && <p className="error-text" role="alert">{message}</p>}
  </section>
}

export function EnrollmentReview({ devices }: { devices: { id: number; user_id: number; name: string; status: string }[] }) {
  const [review, setReview] = useState<Review>({ data: [], unlinked: [] })
  const [choices, setChoices] = useState<Record<number, string>>({})
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  async function refresh() { setReview(await read<Review>('/api/enrollment')) }
  useEffect(() => { void read<Review>('/api/enrollment').then(setReview).catch(() => setMessage('Không tải được yêu cầu.')) }, [])
  async function decide(entry: Entry, approve: boolean) {
    setBusy(true)
    setMessage('')
    try {
      const identity = entry.user_id ? String(entry.user_id) : choices[entry.id]
      const active = devices.filter(device => device.status === 'ACTIVE' && device.user_id === Number(identity))
      if (active.length > 1) throw new Error('Tài khoản đang có nhiều máy hoạt động. Hãy tải lại danh sách và chỉ giữ máy đang dùng gần nhất trước khi duyệt.')
      const current = active[0]
      if (approve && current && !window.confirm('Sau khi máy mới tạo passkey thành công, máy ' + current.name + ' (#' + current.id + ') sẽ bị thu hồi.')) {
        setMessage('Đã hủy duyệt máy; máy hiện tại vẫn được giữ nguyên.')
        return
      }
      await read('/api/enrollment/' + entry.id + (approve ? '/approve' : '/reject'), approve
        ? identity === 'new'
          ? { identity, expected_device_id: null }
          : { identity: 'existing', user_id: Number(identity), expected_device_id: current?.id ?? null }
        : {})
      await refresh()
    } catch (e) { setMessage(e instanceof Error ? e.message : 'Chưa xử lý được yêu cầu.') }
    finally { setBusy(false) }
  }
  return <section className="approval-card">
    <div className="section-heading"><h2>Yêu cầu đăng ký máy</h2>
      <button className="icon-button" aria-label="Tải lại yêu cầu" title="Tải lại" onClick={() => void refresh().catch(() => setMessage('Không tải được yêu cầu.'))}><Icon name="refresh" /></button></div>
    {review.data.length === 0 && <p className="muted">Không có yêu cầu.</p>}
    {review.data.map(entry => <div className="maintenance-action" key={entry.id}>
      <strong>{entry.name} · {entry.phone} · {entry.device_name}</strong>
      {entry.status === 'pending' ? <>
        <span>Đối chiếu mã <b>{entry.confirmation_code}</b> với người đang cầm máy.</span>
        {entry.user_id ? <span>Liên kết với tài khoản {entry.name} (#{entry.user_id}).</span>
          : <label>Danh tính
            <select className="sheet-input" value={choices[entry.id] ?? ''} onChange={event => setChoices({ ...choices, [entry.id]: event.target.value })}>
              <option value="">Chọn tài khoản</option>
              {review.unlinked.map(user => <option key={user.id} value={user.id}>{user.name} · {user.email}</option>)}
              <option value="new">Tạo tài khoản mới cho {entry.name}</option>
            </select>
          </label>}
        <button className="secondary-button" disabled={busy || (!entry.user_id && !choices[entry.id])} onClick={() => void decide(entry, true)}><Icon name="check" />Duyệt máy cho tài khoản này</button>
      </> : <span>Đã duyệt, đang chờ tạo passkey.</span>}
      <button className="small-button danger-button" disabled={busy} onClick={() => void decide(entry, false)}><Icon name="cancel" />{entry.status === 'approved' ? 'Hủy phê duyệt' : 'Từ chối'}</button>
    </div>)}
    {message && <p role="alert">{message}</p>}
  </section>
}
