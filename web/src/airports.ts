import type { AirportCode } from './route'

/** The airports a route can have (Gate 1: the five known ones), in the order the backend's Airport lists them. */
export const KNOWN_AIRPORTS: readonly AirportCode[] = ['AMS', 'HEL', 'TKU', 'ARN', 'CPH']

const TIMEZONES: Record<string, string> = {
  AMS: 'Europe/Amsterdam',
  HEL: 'Europe/Helsinki',
  TKU: 'Europe/Helsinki',
  ARN: 'Europe/Stockholm',
  CPH: 'Europe/Copenhagen',
}

export function timezoneFor(airport: string): string {
  return TIMEZONES[airport] ?? 'UTC'
}
