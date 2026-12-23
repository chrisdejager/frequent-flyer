import { describe, expect, it, vi } from 'vitest'
import { DEFAULT_ROUTE, serializeRoute, type Route } from '../route'
import { deviceStorage, openRoute, routeQuery, saveRoute, STORAGE_KEY } from '../routeState'

const MINE: Route = {
  ...DEFAULT_ROUTE,
  from: ['AMS', 'CPH'],
  to: ['HEL'],
  exceptions: [{ pair: ['CPH', 'HEL'], conditions: { maxStops: 0 } }],
}
const STORED: Route = { ...DEFAULT_ROUTE, from: ['ARN'], exceptions: [] }

/** A Storage stand-in holding at most the one key. */
function storageWith(item: string | null) {
  const items = new Map<string, string>(item === null ? [] : [[STORAGE_KEY, item]])

  return {
    getItem: vi.fn((key: string) => items.get(key) ?? null),
    setItem: vi.fn((key: string, value: string) => { items.set(key, value) }),
  }
}

describe('openRoute', () => {
  it('a readable address wins over the stored route and is written to storage', () => {
    const storage = storageWith(serializeRoute(STORED))

    const opened = openRoute(routeQuery(MINE), storage)

    expect(opened).toEqual({ route: MINE, message: null })
    expect(storage.setItem).toHaveBeenCalledWith(STORAGE_KEY, serializeRoute(MINE))
  })

  it('reads the address among other parameters', () => {
    const opened = openRoute(`?x=1&route=${encodeURIComponent(serializeRoute(MINE))}`, storageWith(null))

    expect(opened.route).toEqual(MINE)
  })

  it('an unreadable address gives its reason and the stored route, and stores nothing', () => {
    const storage = storageWith(serializeRoute(STORED))

    const opened = openRoute(`?route=${encodeURIComponent('{"v":2}')}`, storage)

    expect(opened).toEqual({ route: STORED, message: 'The route has no "from".' })
    expect(storage.setItem).not.toHaveBeenCalled()
  })

  it('an empty route in the address is unreadable too', () => {
    expect(openRoute('?route=', storageWith(null))).toEqual({ route: DEFAULT_ROUTE, message: 'The route is not valid JSON.' })
  })

  it('an unreadable address with nothing stored gives the default route', () => {
    const opened = openRoute('?route=%7B', storageWith(null))

    expect(opened).toEqual({ route: DEFAULT_ROUTE, message: 'The route is not valid JSON.' })
  })

  it('no address gives the stored route, without a message', () => {
    expect(openRoute('', storageWith(serializeRoute(STORED)))).toEqual({ route: STORED, message: null })
  })

  it('no address and nothing stored gives the default route', () => {
    expect(openRoute('', storageWith(null))).toEqual({ route: DEFAULT_ROUTE, message: null })
  })

  it('unreadable storage gives the default route without a message', () => {
    expect(openRoute('', storageWith('{"v":1'))).toEqual({ route: DEFAULT_ROUTE, message: null })
  })

  it('storage that cannot be read gives the default route', () => {
    const storage = { getItem: () => { throw new Error('SecurityError') }, setItem: vi.fn() }

    expect(openRoute('', storage)).toEqual({ route: DEFAULT_ROUTE, message: null })
  })

  it('storage that cannot be written still opens the address\'s route', () => {
    const storage = { getItem: () => null, setItem: () => { throw new Error('QuotaExceededError') } }

    expect(openRoute(routeQuery(MINE), storage)).toEqual({ route: MINE, message: null })
  })
})

describe('saveRoute', () => {
  it('writes the route to the address, replacing the history entry, and to storage', () => {
    const history = { replaceState: vi.fn() }
    const storage = storageWith(null)

    saveRoute(MINE, history, storage)

    expect(history.replaceState).toHaveBeenCalledWith(null, '', routeQuery(MINE))
    expect(storage.setItem).toHaveBeenCalledWith(STORAGE_KEY, serializeRoute(MINE))
  })

  it('the saved route is the one that opens next time', () => {
    const storage = storageWith(null)

    saveRoute(MINE, { replaceState: vi.fn() }, storage)

    expect(openRoute('', storage).route).toEqual(MINE)
  })
})

describe('routeQuery', () => {
  it('is ?route= with the route URL-encoded', () => {
    expect(routeQuery(DEFAULT_ROUTE)).toBe(`?route=${encodeURIComponent(serializeRoute(DEFAULT_ROUTE))}`)
  })

  it('reads back as the same route from the address', () => {
    expect(new URLSearchParams(routeQuery(MINE)).get('route')).toBe(serializeRoute(MINE))
  })
})

describe('deviceStorage', () => {
  it('is localStorage when it can be reached', () => {
    expect(deviceStorage(() => window.localStorage)).toBe(window.localStorage)
  })

  it('is a storage that holds nothing when localStorage cannot be reached', () => {
    const storage = deviceStorage(() => { throw new Error('SecurityError') })

    storage.setItem(STORAGE_KEY, 'x')
    expect(storage.getItem(STORAGE_KEY)).toBeNull()
  })
})
