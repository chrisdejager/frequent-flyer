import type { BookingLinkResult, Cost, Option, Pattern, SearchResult } from './types'

/**
 * Turns the server's answers (`unknown` once read as JSON) into the app's
 * types. Every field the app uses is checked; anything else is never shown
 * as flights, prices or a Book button (Gate 2, decision 6: hand-written
 * guards, no library). Fields the app does not know are dropped.
 */

/** The message the app shows for an answer it cannot read. */
export const NOT_UNDERSTOOD = 'The server sent an answer this app does not understand. Try again later.'

type Fields = Readonly<Record<string, unknown>>

function notUnderstood(): never {
  throw new Error(NOT_UNDERSTOOD)
}

/** An array passes too, but has none of the fields the parsers then read. */
function isFields(value: unknown): value is Fields {
  return typeof value === 'object' && value !== null
}

function fields(value: unknown): Fields {
  return isFields(value) ? value : notUnderstood()
}

function text(value: unknown): string {
  return typeof value === 'string' ? value : notUnderstood()
}

/** Cents and counts: the server only sends whole numbers. */
function integer(value: unknown): number {
  return typeof value === 'number' && Number.isInteger(value) ? value : notUnderstood()
}

/** A moment the app can read (Gate 3, least confident decision 6: `Date.parse`). */
function moment(value: unknown): string {
  const written = text(value)

  return Number.isNaN(Date.parse(written)) ? notUnderstood() : written
}

/** null is a value here; a missing field is not. */
function nullable<T>(value: unknown, read: (value: unknown) => T): T | null {
  return value === null ? null : read(value)
}

function list<T>(value: unknown, read: (value: unknown) => T): T[] {
  return Array.isArray(value) ? value.map(item => read(item)) : notUnderstood()
}

function pattern(value: unknown): Pattern {
  return value === 'helsinki' || value === 'through' ? value : notUnderstood()
}

function cost(value: unknown): Cost {
  const body = fields(value)

  return {
    basePrice: integer(body.basePrice),
    total: integer(body.total),
    totalFormatted: text(body.totalFormatted),
  }
}

function option(value: unknown): Option {
  const body = fields(value)

  return {
    carrier: text(body.carrier),
    carrierLabel: text(body.carrierLabel),
    pattern: pattern(body.pattern),
    origin: text(body.origin),
    destination: text(body.destination),
    departAt: moment(body.departAt),
    arriveAt: moment(body.arriveAt),
    stops: integer(body.stops),
    via: nullable(body.via, text),
    connectionMinutes: nullable(body.connectionMinutes, integer),
    flightNumbers: list(body.flightNumbers, text),
    cost: cost(body.cost),
    bookingRef: nullable(body.bookingRef, text),
    observedAt: nullable(body.observedAt, moment),
  }
}

/** Throws Error(NOT_UNDERSTOOD) unless every field the app uses has the right type. */
export function parseSearchResult(body: unknown): SearchResult {
  const answer = fields(body)
  const traveller = fields(answer.traveller)

  return {
    traveller: { id: text(traveller.id), name: text(traveller.name) },
    searchedAt: moment(answer.searchedAt),
    options: list(answer.options, option),
  }
}

/** Throws Error(NOT_UNDERSTOOD) unless the answer is one of the two the app knows. */
export function parseBookingLinkResult(body: unknown): BookingLinkResult {
  const answer = fields(body)

  switch (answer.status) {
    case 'found':
      return { status: 'found', url: text(answer.url), provider: text(answer.provider) }
    case 'no_direct_link':
      return { status: 'no_direct_link' }
    default:
      return notUnderstood()
  }
}

/** The `error` string of an error body; null when there is none. */
export function errorMessageIn(body: unknown): string | null {
  if (!isFields(body) || typeof body.error !== 'string' || body.error === '') {
    return null
  }

  return body.error
}
