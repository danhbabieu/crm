import { useEffect } from 'react'
import { apiFetch } from './http.ts'

const lifetime = 300_000
const reportInterval = 3_000
const storageKey = 'crm.idle-session'
const interactions = ['pointerdown', 'pointermove', 'keydown', 'input', 'wheel', 'touchmove', 'click']

type Clock = { id: string; remaining_ms: number }

export function watchIdleSession() {
  let active = true
  let id = ''
  let deadline = Date.now() + lifetime
  let lastSent = 0
  let pendingAt = 0
  let sending = false
  let expiryTimer = 0
  let reportTimer = 0
  const controller = new AbortController()

  function lock() {
    if (!active) return
    active = false
    controller.abort()
    const root = document.getElementById('root')
    if (root) root.hidden = true
    // Drop drafts, queued gestures and in-flight component state together.
    window.location.reload()
  }

  function check() {
    if (!active) return false
    if (id) {
      const [sharedId, timestamp] = (localStorage.getItem(storageKey) ?? '').split(':')
      const shared = Number(timestamp)
      if (sharedId === id && Number.isFinite(shared)) deadline = Math.max(deadline, shared)
    }
    clearTimeout(expiryTimer)
    if (Date.now() >= deadline) {
      lock()
      return false
    }
    expiryTimer = window.setTimeout(check, deadline - Date.now())
    return true
  }

  function accept(clock: Clock) {
    if (!active) return
    if (!clock.id || !Number.isFinite(clock.remaining_ms) || (id && id !== clock.id)) {
      lock()
      return
    }
    const next = Date.now() + Math.min(lifetime, clock.remaining_ms)
    deadline = id ? Math.max(deadline, next) : next
    id = clock.id
    check()
    if (active) localStorage.setItem(storageKey, `${id}:${deadline}`)
  }

  async function report() {
    clearTimeout(reportTimer)
    if (!pendingAt || sending || !id || !check()) return
    const age = Math.max(0, Date.now() - pendingAt)
    pendingAt = 0
    if (age >= lifetime) return
    lastSent = Date.now()
    sending = true
    try {
      const result = await apiFetch('/api/session/activity', {
        method: 'POST', signal: controller.signal, cache: 'no-store',
        headers: { 'Content-Type': 'application/json', 'X-Idle-Session': id },
        body: JSON.stringify({ age_ms: age }),
      })
      if (result.ok) accept(await result.json() as Clock)
    } catch { /* The last confirmed deadline still applies offline. */ }
    finally {
      sending = false
      if (active && pendingAt) scheduleReport()
    }
  }

  function scheduleReport() {
    clearTimeout(reportTimer)
    const delay = Math.max(0, lastSent + reportInterval - Date.now())
    if (!delay) void report()
    else reportTimer = window.setTimeout(report, delay)
  }

  function interact(event: Event) {
    if (!event.isTrusted || document.hidden) return
    if (!check()) {
      event.preventDefault()
      event.stopImmediatePropagation()
      return
    }
    pendingAt = Date.now()
    if (!sending && id) scheduleReport()
  }

  function visibility() {
    const root = document.getElementById('root')
    if (document.hidden && root) root.hidden = true
    if (!check()) return
    if (!document.hidden && root) root.hidden = false
    if (document.hidden && pendingAt) void report()
  }

  function sync(event: StorageEvent) {
    if (!id || event.key !== storageKey) return
    if (event.newValue && !event.newValue.startsWith(id + ':')) lock()
    else check()
  }

  check()
  void apiFetch('/api/session/status', { cache: 'no-store', signal: controller.signal })
    .then(async result => {
      if (!result.ok) return
      accept(await result.json() as Clock)
      if (pendingAt && active) scheduleReport()
    }).catch(() => { /* Retain the local timeout if the connection drops. */ })

  for (const name of interactions) window.addEventListener(name, interact, true)
  window.addEventListener('storage', sync)
  window.addEventListener('pageshow', visibility)
  window.addEventListener('focus', visibility)
  window.addEventListener('crm-session-unauthorized', lock)
  document.addEventListener('visibilitychange', visibility)
  return () => {
    active = false
    controller.abort()
    clearTimeout(expiryTimer)
    clearTimeout(reportTimer)
    for (const name of interactions) window.removeEventListener(name, interact, true)
    window.removeEventListener('storage', sync)
    window.removeEventListener('pageshow', visibility)
    window.removeEventListener('focus', visibility)
    window.removeEventListener('crm-session-unauthorized', lock)
    document.removeEventListener('visibilitychange', visibility)
  }
}

export function useIdleSession(authenticated: boolean) {
  useEffect(() => authenticated ? watchIdleSession() : undefined, [authenticated])
}
