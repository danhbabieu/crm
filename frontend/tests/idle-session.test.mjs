import assert from 'node:assert/strict'
import { setImmediate } from 'node:timers/promises'
import test from 'node:test'
import { watchIdleSession } from '../src/useIdleSession.ts'

function browser(t) {
  let now = 1_000_000
  let reloads = 0
  const requests = []
  const stored = new Map()
  const listeners = new Map()
  const root = { hidden: false }
  const target = {
    addEventListener: (name, fn) => listeners.set(name, fn),
    removeEventListener: name => listeners.delete(name),
  }
  const location = { href: 'https://example.test/', origin: 'https://example.test', reload: () => reloads++ }
  const document = { ...target, cookie: '', hidden: false, getElementById: () => root }
  const globals = {
    location, document,
    window: { ...target, setTimeout, location },
    localStorage: { getItem: key => stored.get(key), setItem: (key, value) => stored.set(key, value) },
    fetch: async (url, options) => {
      requests.push([url, options.method])
      return Response.json({ id: 'test-session', remaining_ms: 300_000 })
    },
  }
  let stop
  t.after(() => stop?.())
  for (const [key, value] of Object.entries(globals)) {
    const previous = Object.getOwnPropertyDescriptor(globalThis, key)
    Object.defineProperty(globalThis, key, { value, configurable: true })
    t.after(() => {
      if (previous) Object.defineProperty(globalThis, key, previous)
      else delete globalThis[key]
    })
  }
  t.mock.method(Date, 'now', () => now)
  stop = watchIdleSession()
  return {
    requests, document, root, stored,
    reloads: () => reloads,
    advance: ms => { now += ms },
    fire: (name, event = {}) => listeners.get(name)?.(event),
  }
}

test('resuming a suspended tab at the deadline locks it before handling the first tap', async t => {
  const page = browser(t)
  await setImmediate()
  page.document.hidden = true
  page.fire('visibilitychange')
  page.advance(300_000)
  page.document.hidden = false
  let prevented = false
  page.fire('pointerdown', { isTrusted: true, preventDefault: () => { prevented = true }, stopImmediatePropagation() {} })
  assert.equal(prevented, true)
  assert.equal(page.reloads(), 1)
  assert.equal(page.root.hidden, true)
  assert.deepEqual(page.requests, [['/api/session/status', undefined]])
})

test('only visible trusted gestures renew the session', async t => {
  const page = browser(t)
  await setImmediate()
  page.advance(200_000)
  page.fire('focus')
  page.fire('keydown', { isTrusted: false })
  page.document.hidden = true
  page.fire('pointermove', { isTrusted: true })
  page.document.hidden = false
  page.fire('pageshow')
  page.fire('keydown', { isTrusted: true })
  await setImmediate()
  page.advance(200_000)
  page.fire('focus')
  assert.equal(page.reloads(), 0)
  assert.deepEqual(page.requests, [['/api/session/status', undefined], ['/api/session/activity', 'POST']])
})

test('a suspended tab honors confirmed activity from another tab in the same session', async t => {
  const page = browser(t)
  await setImmediate()
  page.advance(320_000)
  page.stored.set('crm.idle-session', 'test-session:1400000')
  page.fire('pageshow')
  assert.equal(page.reloads(), 0)
  page.advance(80_000)
  page.fire('visibilitychange')
  assert.equal(page.reloads(), 1)
})
