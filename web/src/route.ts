// A route: what the traveller sets up once (glossary). The format is the one
// the address, localStorage and the API's `route` parameter hold
// (docs/adr/0009-route-in-the-address.md); its examples, valid and invalid,
// are in contracts/route-examples.json, read by both test suites.

import { KNOWN_AIRPORTS } from './airports'
import { JsonFloat, readJson, type JsonObject, type JsonValue } from './json'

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

export const KNOWN_AIRLINES: readonly AirlineCode[] = ['AY', 'SK', 'KL']

/** A route that cannot be used; the message is the reason, shown as it is. */
export class RouteError extends Error {}

/** The airports of one side, as the screen names it: 'HEL, TKU'. */
export function sideLabel(airports: AirportCode[]): string {
  return airports.join(', ')
}

/** The route as the address and the API hold it: JSON, readable on purpose. */
export function serializeRoute(route: Route): string {
  return JSON.stringify(route)
}

/**
 * Why the editor cannot save this route, or null when it can: the reason
 * parseRoute (and so the backend) gives for the same route, as it would sit
 * in the address. A route built in memory can hold what its type allows but
 * the format refuses (no airlines, a NaN from an empty field, 90.5 minutes).
 */
export function checkRoute(route: Route): string | null {
  try {
    parseRoute(serializeRoute(route))

    return null
  } catch (e) {
    if (e instanceof RouteError) {
      return e.message
    }
    throw e
  }
}

/**
 * Chosen codes in a stable order: those the route had, in its order, then new
 * ones in the known order. So unticking and ticking again in the editor
 * changes nothing, and the order does not follow the clicking.
 */
export function ordered<C extends string>(chosen: readonly C[], had: readonly C[], known: readonly C[]): C[] {
  return [...had.filter(code => chosen.includes(code)), ...known.filter(code => chosen.includes(code) && !had.includes(code))]
}

/** The airport pairs one leg searches: every origin with every destination. */
export function pairCount(route: Route): number {
  return route.from.length * route.to.length
}

/** Flight-data calls a search costs: one per airport pair per leg (Gate 1, choices 6 and 7). */
export function callsPerSearch(route: Route, roundTrip: boolean): number {
  return pairCount(route) * (roundTrip ? 2 : 1)
}

// Reading a route: the backend's RouteParser and domain, in the same order
// with the same reasons (docs/history/your-own-route/slices/02-conditions.md,
// "Order of checks"). Shape first, as the parser reads it; then what it means,
// as the domain's Conditions and Route check it.

const ROUTE_KEYS = ['v', 'from', 'to', 'conditions', 'exceptions']
const CONDITION_KEYS = ['airlines', 'maxStops', 'maxConnectionMinutes', 'connectVia', 'ab', 'ba']
const WINDOW_KEYS = ['leaveFrom', 'arriveBy']
const EXCEPTION_KEYS = ['pair', 'conditions']
const MAX_AIRPORTS_PER_SIDE = 3
const MAX_CONNECTION_MINUTES = 720
const TIME = /^(?:[01]\d|2[0-3]):[0-5]\d$/

/** Conditions as read, before their meaning is checked. */
type ReadConditions = Omit<Conditions, 'maxStops'> & { maxStops: number }
type ReadOverrides = Omit<ConditionOverrides, 'maxStops'> & { maxStops?: number }
interface ReadException { pair: [AirportCode, AirportCode]; conditions: ReadOverrides }

function fail(reason: string): never {
  throw new RouteError(reason)
}

/** The route in `raw` (the format of ADR-0009); throws RouteError with the backend's reason. */
export function parseRoute(raw: string): Route {
  const route = object(decode(raw), 'The route must be a JSON object.')
  checkKeys(route, ROUTE_KEYS, ROUTE_KEYS, 'the route')

  if (route.get('v') !== 1) {
    fail('Only route version 1 is supported.')
  }

  const from = airports(route.get('from'), 'from')
  const to = airports(route.get('to'), 'to')
  const conditions = checkedConditions(readConditions(route.get('conditions')))
  const exceptions = readExceptions(route.get('exceptions'))

  side(from, 'origin')
  side(to, 'destination')
  const both = from.find(origin => to.includes(origin))

  if (both !== undefined) {
    fail(`${both} is both an origin and a destination.`)
  }

  return { v: 1, from, to, conditions, exceptions: placedExceptions(exceptions, from, to, conditions) }
}

/**
 * Whatever goes wrong while reading the text (InvalidJson, or the engine
 * giving up on an enormous one) is the backend's "not valid JSON": a link
 * never stops the app from opening.
 */
function decode(raw: string): JsonValue {
  try {
    return readJson(raw)
  } catch {
    return fail('The route is not valid JSON.')
  }
}

function object(value: JsonValue | undefined, reason: string): JsonObject {
  return value instanceof Map ? value : fail(reason)
}

/** Unknown keys first, in the text's order; then missing ones, in `required`'s order. */
function checkKeys(object: JsonObject, known: string[], required: string[], where: string): void {
  const unknown = [...object.keys()].find(key => !known.includes(key))

  if (unknown !== undefined) {
    fail(`Unknown key "${unknown}" in ${where}.`)
  }

  const missing = required.find(key => !object.has(key))

  if (missing !== undefined) {
    fail(`${where[0].toUpperCase()}${where.slice(1)} has no "${missing}".`)
  }
}

function readConditions(value: JsonValue | undefined): ReadConditions {
  const conditions = object(value, '"conditions" must be an object.')
  checkKeys(conditions, CONDITION_KEYS, CONDITION_KEYS, '"conditions"')

  return {
    airlines: airlines(conditions.get('airlines'), 'airlines'),
    maxStops: integer(conditions.get('maxStops'), 'maxStops'),
    maxConnectionMinutes: integer(conditions.get('maxConnectionMinutes'), 'maxConnectionMinutes'),
    connectVia: airports(conditions.get('connectVia'), 'connectVia'),
    ab: readWindow(conditions.get('ab'), 'ab'),
    ba: readWindow(conditions.get('ba'), 'ba'),
  }
}

function readWindow(value: JsonValue | undefined, key: string): TimeWindow {
  const window = object(value, `"${key}" must be an object.`)
  checkKeys(window, WINDOW_KEYS, WINDOW_KEYS, `"${key}"`)

  return { leaveFrom: time(window.get('leaveFrom'), 'leaveFrom'), arriveBy: time(window.get('arriveBy'), 'arriveBy') }
}

/** null = no limit. */
function time(value: JsonValue | undefined, key: string): Time | null {
  if (value === null) {
    return null
  }

  if (typeof value !== 'string') {
    return fail(`"${key}" must be a time as "HH:MM" or null.`)
  }

  return TIME.test(value) ? value : fail(`"${value}" is not a time: write HH:MM, from 00:00 to 23:59.`)
}

/** What the domain's Conditions checks. */
function checkedConditions(conditions: ReadConditions): Conditions {
  if (conditions.airlines.length === 0) {
    fail('A route needs at least one airline.')
  }

  noDuplicates(conditions.airlines, 'airlines')
  const { maxStops, maxConnectionMinutes } = conditions

  if (maxStops !== 0 && maxStops !== 1) {
    return fail('"maxStops" must be 0 or 1.')
  }

  if (maxConnectionMinutes < 1 || maxConnectionMinutes > MAX_CONNECTION_MINUTES) {
    fail(`"maxConnectionMinutes" must be 1 to ${MAX_CONNECTION_MINUTES}.`)
  }

  noDuplicates(conditions.connectVia, 'connection airports')

  return { ...conditions, maxStops }
}

function noDuplicates(codes: string[], among: string): void {
  const twice = codes.find((code, i) => codes.indexOf(code) < i)

  if (twice !== undefined) {
    fail(`${twice} appears twice among the ${among}.`)
  }
}

function readExceptions(value: JsonValue | undefined): ReadException[] {
  return Array.isArray(value) ? value.map(readException) : fail('"exceptions" must be a list.')
}

function readException(value: JsonValue): ReadException {
  const exception = object(value, 'An exception must be an object.')
  checkKeys(exception, EXCEPTION_KEYS, EXCEPTION_KEYS, 'an exception')
  const pair = readPair(exception.get('pair'))

  return { pair, conditions: inException(pair, () => readOverrides(exception.get('conditions'))) }
}

function readPair(value: JsonValue | undefined): [AirportCode, AirportCode] {
  const reason = 'An exception\'s "pair" must be two airport codes.'

  if (!Array.isArray(value) || value.length !== 2) {
    return fail(reason)
  }

  const [from, to] = codes(value, reason, KNOWN_AIRPORTS, 'airport')

  return [from, to]
}

/**
 * An exception's conditions, each optional: absent = as the route; null = no
 * limit, for a time only. The time windows are read first, as the backend does.
 */
function readOverrides(value: JsonValue | undefined): ReadOverrides {
  const conditions = object(value, '"conditions" must be an object.')
  checkKeys(conditions, CONDITION_KEYS, [], '"conditions"')
  const ab = override(conditions, 'ab', readWindowOverride)
  const ba = override(conditions, 'ba', readWindowOverride)
  const read: ReadOverrides = {}
  set(read, 'airlines', override(conditions, 'airlines', airlines))
  set(read, 'maxStops', override(conditions, 'maxStops', integer))
  set(read, 'maxConnectionMinutes', override(conditions, 'maxConnectionMinutes', integer))
  set(read, 'connectVia', override(conditions, 'connectVia', airports))
  set(read, 'ab', ab)
  set(read, 'ba', ba)

  return read
}

function readWindowOverride(value: JsonValue, key: string): Partial<TimeWindow> {
  const window = object(value, `"${key}" must be an object.`)
  checkKeys(window, WINDOW_KEYS, [], `"${key}"`)
  const read: Partial<TimeWindow> = {}
  set(read, 'leaveFrom', optional(window, 'leaveFrom', time))
  set(read, 'arriveBy', optional(window, 'arriveBy', time))

  return read
}

/** An exception's condition, or undefined when it is absent; null is refused: only a time can be "no limit". */
function override<T>(object: JsonObject, key: string, read: (value: JsonValue, key: string) => T): T | undefined {
  if (object.get(key) === null) {
    fail(`"${key}" cannot be null: leave it out to use the route's.`)
  }

  return optional(object, key, read)
}

function optional<T>(object: JsonObject, key: string, read: (value: JsonValue, key: string) => T): T | undefined {
  const value = object.get(key)

  return value === undefined ? undefined : read(value, key)
}

/** Sets only what is there, so an absent condition stays absent. */
function set<O, K extends keyof O>(target: O, key: K, value: O[K] | undefined): void {
  if (value !== undefined) {
    target[key] = value
  }
}

function integer(value: JsonValue | undefined, key: string): number {
  if (typeof value === 'number') {
    return value
  }

  return fail(value instanceof JsonFloat
    ? `"${key}" must be a whole number, written without a decimal point.`
    : `"${key}" must be a whole number.`)
}

function airlines(value: JsonValue | undefined, key: string): AirlineCode[] {
  return codes(value, `"${key}" must be a list of airline codes.`, KNOWN_AIRLINES, 'airline')
}

function airports(value: JsonValue | undefined, key: string): AirportCode[] {
  return codes(value, `"${key}" must be a list of airport codes.`, KNOWN_AIRPORTS, 'airport')
}

/** A JSON list of known codes, checked one by one: a string, then known. */
function codes<C extends string>(value: JsonValue | undefined, notAList: string, known: readonly C[], kind: string): C[] {
  if (!Array.isArray(value)) {
    return fail(notAList)
  }

  return value.map(code => {
    if (typeof code !== 'string') {
      return fail(notAList)
    }

    return known.find(k => k === code) ?? fail(`Unknown ${kind} "${code}".`)
  })
}

/** What the domain's Route checks of its sides. */
function side(airports: AirportCode[], name: string): void {
  if (airports.length === 0 || airports.length > MAX_AIRPORTS_PER_SIDE) {
    fail(`A route needs 1 to ${MAX_AIRPORTS_PER_SIDE} ${name} airports.`)
  }

  noDuplicates(airports, `${name} airports`)
}

/** What the domain's Route checks of each exception, in order: its pair, then its conditions applied. */
function placedExceptions(read: ReadException[], from: AirportCode[], to: AirportCode[], general: Conditions): PairOverride[] {
  return read.map(({ pair, conditions }, i) => {
    const name = pairName(pair)

    if (!from.includes(pair[0]) || !to.includes(pair[1])) {
      fail(`The exception for ${name} is not for an airport pair of the route.`)
    }

    if (read.slice(0, i).some(earlier => sameAirports(earlier.pair, pair))) {
      fail(`There are two exceptions for ${name}.`)
    }

    const applied = inException(pair, () => checkedConditions({
      ...general,
      ...conditions,
      ab: { ...general.ab, ...conditions.ab },
      ba: { ...general.ba, ...conditions.ba },
    }))

    return { pair, conditions: checkedOverrides(conditions, applied) }
  })
}

/** An exception's conditions once applied and checked: the same keys, maxStops now known to be 0 or 1. */
function checkedOverrides(read: ReadOverrides, applied: Conditions): ConditionOverrides {
  const checked: ConditionOverrides = {}
  set(checked, 'airlines', read.airlines)
  set(checked, 'maxStops', read.maxStops === undefined ? undefined : applied.maxStops)
  set(checked, 'maxConnectionMinutes', read.maxConnectionMinutes)
  set(checked, 'connectVia', read.connectVia)
  set(checked, 'ab', read.ab)
  set(checked, 'ba', read.ba)

  return checked
}

function sameAirports(a: [AirportCode, AirportCode], b: [AirportCode, AirportCode]): boolean {
  return (a[0] === b[0] && a[1] === b[1]) || (a[0] === b[1] && a[1] === b[0])
}

const pairName = (pair: [AirportCode, AirportCode]) => `${pair[0]}→${pair[1]}`

/** A reason found inside an exception, prefixed with the exception it is in. */
function inException<T>(pair: [AirportCode, AirportCode], read: () => T): T {
  try {
    return read()
  } catch (e) {
    if (e instanceof RouteError) {
      throw new RouteError(`In the exception for ${pairName(pair)}: ${e.message}`)
    }
    throw e
  }
}
