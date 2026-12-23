// Which route opens, and where it is kept: the address (?route=, a bookmark is
// a route) and this device's localStorage, both in the format of ADR-0009.
// Opening: a readable address, else the stored route, else the default route
// (Gate 1, choices 8 and 9).

import { DEFAULT_ROUTE, parseRoute, RouteError, serializeRoute, type Route } from './route'

export const STORAGE_KEY = 'frequent-flyer.route'

type RouteStorage = Pick<Storage, 'getItem' | 'setItem'>

/** The route that opens; message: why the address's route could not be read, else null. */
export interface Opened { route: Route; message: string | null }

export function openRoute(search: string, storage: RouteStorage): Opened {
  const raw = new URLSearchParams(search).get('route')

  if (raw === null) {
    return { route: storedRoute(storage), message: null }
  }

  try {
    const route = parseRoute(raw)
    store(route, storage)

    return { route, message: null }
  } catch (e) {
    if (!(e instanceof RouteError)) {
      throw e
    }

    return { route: storedRoute(storage), message: e.message }
  }
}

/** The route in the address (without a new history entry) and in this device's storage. */
export function saveRoute(route: Route, history: Pick<History, 'replaceState'>, storage: Pick<Storage, 'setItem'>): void {
  history.replaceState(null, '', routeQuery(route))
  store(route, storage)
}

export function routeQuery(route: Route): string {
  return `?route=${encodeURIComponent(serializeRoute(route))}`
}

/**
 * localStorage, or a storage that holds nothing where the browser refuses it
 * (reading window.localStorage throws when the user blocks site data).
 */
export function deviceStorage(localStorage: () => Storage = () => window.localStorage): RouteStorage {
  try {
    return localStorage()
  } catch {
    return { getItem: () => null, setItem: () => {} }
  }
}

/** The stored route; the default when there is none, or none that can be read. */
function storedRoute(storage: RouteStorage): Route {
  try {
    const item = storage.getItem(STORAGE_KEY)

    return item === null ? DEFAULT_ROUTE : parseRoute(item)
  } catch {
    return DEFAULT_ROUTE
  }
}

/** A full or refused storage loses only the memory, not the route that opens. */
function store(route: Route, storage: Pick<Storage, 'setItem'>): void {
  try {
    storage.setItem(STORAGE_KEY, serializeRoute(route))
  } catch {
    // Nothing to do: the address still holds the route.
  }
}
