import { errorMessageIn, parseBookingLinkResult, parseSearchResult } from './parseAnswer'
import type { BookingLinkResult, Direction, SearchResult, TravellerId } from './types'

export async function search(
  date: string,
  direction: Direction,
  traveller: TravellerId,
): Promise<SearchResult> {
  const params = new URLSearchParams({ date, direction, traveller })

  return get(`/api/search?${params}`, parseSearchResult, 'Search failed')
}

export async function fetchBookingLink(ref: string): Promise<BookingLinkResult> {
  const params = new URLSearchParams({ ref })

  return get(`/api/booking-link?${params}`, parseBookingLinkResult, 'Failed to fetch booking link')
}

/**
 * Every answer is parsed before the app sees it: an error answer gives its
 * message (or the status), anything else must be an answer the app can read.
 */
async function get<T>(url: string, parse: (body: unknown) => T, failure: string): Promise<T> {
  const response = await fetch(url)
  const body: unknown = await response.json().catch(() => undefined)

  if (!response.ok) {
    throw new Error(errorMessageIn(body) ?? `${failure} (${response.status})`)
  }

  // A body that is not JSON reads as undefined, which no parser accepts.
  return parse(body)
}
