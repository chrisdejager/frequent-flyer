export type Pattern = 'helsinki' | 'through'
/** Which way a leg flies, relative to the route: from its `from` side to its `to` side (ab), or back (ba). */
export type Direction = 'ab' | 'ba'
export type TravellerId = 'default'
/** The side of the route a trip starts on: Departing from. */
export type StartSide = 'from' | 'to'

export type BookingLinkResult =
  | { status: 'found'; url: string; provider: string }
  | { status: 'no_direct_link' }

export interface Cost {
  basePrice: number
  total: number
  totalFormatted: string
}

export interface Option {
  carrier: string
  carrierLabel: string
  pattern: Pattern
  origin: string
  destination: string
  departAt: string
  arriveAt: string
  stops: number
  via: string | null
  connectionMinutes: number | null
  flightNumbers: string[]
  cost: Cost
  /** Reference to fetch the booking link; null = no Book button. */
  bookingRef: string | null
  /** When the source fetched this price (ISO); null = unknown. */
  observedAt: string | null
}

export interface SearchResult {
  traveller: { id: string; name: string }
  searchedAt: string
  options: Option[]
}

/** What went wrong, and the request id to find it in the server's log by. */
export interface Failure {
  message: string
  /** The answer's X-Request-Id; null when there was no answer or no header. */
  requestId: string | null
}

export interface LegState {
  direction: Direction
  /** 'YYYY-MM-DD'; '' = this leg is not searched. */
  date: string
  result: SearchResult | null
  /** null = the last search of this leg did not fail. */
  failure: Failure | null
  loading: boolean
  /** Index in result.options; null = nothing chosen. */
  selected: number | null
}
