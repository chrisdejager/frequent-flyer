// A route: what the traveller sets up once (glossary). The format is the one
// the address, localStorage and the API's `route` parameter hold
// (docs/adr/0009-route-in-the-address.md); its examples, valid and invalid,
// are in contracts/route-examples.json, read by both test suites.

export type AirportCode = 'AMS' | 'HEL' | 'TKU' | 'ARN' | 'CPH'
export type AirlineCode = 'AY' | 'SK' | 'KL'
/** 'HH:MM', 00:00 to 23:59. */
export type Time = string

/** null = no limit. */
export interface TimeWindow { leaveFrom: Time | null; arriveBy: Time | null }

export interface Conditions {
  airlines: AirlineCode[]
  maxStops: 0 | 1
  maxConnectionMinutes: number
  /** Empty = any connection airport. */
  connectVia: AirportCode[]
  ab: TimeWindow
  ba: TimeWindow
}

/** An exception's conditions: absent = as the route; null = no limit. */
export interface ConditionOverrides {
  airlines?: AirlineCode[]
  maxStops?: 0 | 1
  maxConnectionMinutes?: number
  connectVia?: AirportCode[]
  ab?: Partial<TimeWindow>
  ba?: Partial<TimeWindow>
}

/** An exception: one airport pair [a `from` airport, a `to` airport], both directions. */
export interface PairOverride { pair: [AirportCode, AirportCode]; conditions: ConditionOverrides }

/** `ab` flies from `from` to `to`, `ba` back. */
export interface Route {
  v: 1
  from: AirportCode[]
  to: AirportCode[]
  conditions: Conditions
  exceptions: PairOverride[]
}

/** Today's demo route, as a route: what opens when no other route is set. */
export const DEFAULT_ROUTE: Route = {
  v: 1,
  from: ['AMS'],
  to: ['HEL', 'TKU'],
  conditions: {
    airlines: ['AY', 'SK', 'KL'],
    maxStops: 1,
    maxConnectionMinutes: 120,
    connectVia: ['ARN', 'CPH'],
    ab: { leaveFrom: null, arriveBy: null },
    ba: { leaveFrom: null, arriveBy: null },
  },
  exceptions: [
    { pair: ['AMS', 'HEL'], conditions: { maxStops: 0, ab: { arriveBy: '21:00' }, ba: { leaveFrom: '12:00' } } },
  ],
}

/** The route as the address and the API hold it: JSON, readable on purpose. */
export function serializeRoute(route: Route): string {
  return JSON.stringify(route)
}
