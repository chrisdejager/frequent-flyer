import { NOT_UNDERSTOOD, errorMessageIn, parseBookingLinkResult, parseSearchResult } from './parseAnswer'
import { serializeRoute, type Route } from './route'
import type { BookingLinkResult, Direction, Failure, SearchResult, TravellerId } from './types'

/** The header every /api answer carries its request id in. */
const REQUEST_ID = 'X-Request-Id'

/** A failed call to the API, with the request id of its answer (null without one). */
export class ApiError extends Error {
  constructor(
    message: string,
    readonly requestId: string | null,
  ) {
    super(message)
    this.name = 'ApiError'
  }
}

/** Any thrown value as a Failure: an ApiError keeps its id, anything else has none. */
export function failureOf(error: unknown): Failure {
  if (error instanceof ApiError) {
    return { message: error.message, requestId: error.requestId }
  }

  return { message: error instanceof Error ? error.message : String(error), requestId: null }
}

/** One leg: every airport pair of the route in this direction, on this date. */
export async function search(
  date: string,
  direction: Direction,
  route: Route,
  traveller: TravellerId,
): Promise<SearchResult> {
  const params = new URLSearchParams({ date, direction, route: serializeRoute(route), traveller })

  return get(`/api/search?${params}`, parseSearchResult, 'Search failed')
}

export async function fetchBookingLink(ref: string): Promise<BookingLinkResult> {
  const params = new URLSearchParams({ ref })

  return get(`/api/booking-link?${params}`, parseBookingLinkResult, 'Failed to fetch booking link')
}

/**
 * Every answer is parsed before the app sees it: an error answer gives its
 * message (or the status), anything else must be an answer the app can read.
 * Either failure carries the answer's request id, read from the header, so
 * an answer that is not understood still has one.
 */
async function get<T>(url: string, parse: (body: unknown) => T, failure: string): Promise<T> {
  const response = await fetch(url)
  const requestId = response.headers.get(REQUEST_ID)
  const body: unknown = await response.json().catch(() => undefined)

  if (!response.ok) {
    throw new ApiError(errorMessageIn(body) ?? `${failure} (${response.status})`, requestId)
  }

  try {
    // A body that is not JSON reads as undefined, which no parser accepts.
    return parse(body)
  } catch {
    throw new ApiError(NOT_UNDERSTOOD, requestId)
  }
}
