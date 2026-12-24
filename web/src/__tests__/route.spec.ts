import { describe, expect, it } from 'vitest'
import examples from '../../../contracts/route-examples.json'
import { callsPerSearch, checkRoute, DEFAULT_ROUTE, ordered, pairCount, parseRoute, RouteError, serializeRoute, sideLabel, type Route } from '../route'

// The shared examples (contracts/route-examples.json), also read by the
// backend's RouteParserTest: the same route gets the same reason on both sides.
const defaultRoute = examples.valid.find(example => example.name === 'default route')

function reasonFor(raw: string): string {
  try {
    parseRoute(raw)
  } catch (e) {
    if (e instanceof RouteError) {
      return e.message
    }
    throw e
  }

  return 'accepted'
}

describe('route', () => {
  it('DEFAULT_ROUTE is the shared example "default route"', () => {
    expect(defaultRoute).toBeDefined()
    expect(parseRoute(defaultRoute?.raw ?? '')).toEqual(DEFAULT_ROUTE)
  })

  it('serializeRoute writes the default route exactly as the shared example holds it', () => {
    // The backend's parser is tested on this very string.
    expect(serializeRoute(DEFAULT_ROUTE)).toBe(defaultRoute?.raw)
  })

  it('serializeRoute keeps every field of another route', () => {
    const route: Route = {
      ...DEFAULT_ROUTE,
      from: ['AMS', 'CPH'],
      to: ['HEL'],
      exceptions: [{ pair: ['CPH', 'HEL'], conditions: { airlines: ['SK'], ba: { arriveBy: null } } }],
    }

    expect(JSON.parse(serializeRoute(route))).toEqual(route)
  })
})

describe('parseRoute — the shared examples', () => {
  it.each(examples.valid.map(example => [example.name, example.raw]))('%s parses', (_name, raw) => {
    expect(reasonFor(raw)).toBe('accepted')
  })

  it.each(examples.invalid.map(example => [example.name, example.raw, example.reason]))(
    '%s is refused with exactly its reason',
    (_name, raw, reason) => {
      expect(reasonFor(raw)).toBe(reason)
    },
  )

  it.each(examples.valid.map(example => [example.name, example.raw]))('%s round-trips', (_name, raw) => {
    const route = parseRoute(raw)

    expect(parseRoute(serializeRoute(route))).toEqual(route)
  })
})

describe('parseRoute — what it gives', () => {
  it('reads every condition of a route and of its exception', () => {
    const example = examples.valid.find(e => e.name === 'every condition set, an exception with no limits')

    expect(parseRoute(example?.raw ?? '')).toEqual({
      v: 1,
      from: ['AMS', 'CPH'],
      to: ['HEL'],
      conditions: {
        airlines: ['KL'],
        maxStops: 0,
        maxConnectionMinutes: 720,
        connectVia: [],
        ab: { leaveFrom: '06:00', arriveBy: '23:59' },
        ba: { leaveFrom: '00:00', arriveBy: null },
      },
      exceptions: [{
        pair: ['CPH', 'HEL'],
        conditions: {
          airlines: ['SK', 'AY'],
          maxStops: 1,
          maxConnectionMinutes: 90,
          connectVia: ['ARN'],
          ab: { leaveFrom: null, arriveBy: '21:00' },
          ba: { leaveFrom: '12:00', arriveBy: null },
        },
      }],
    })
  })

  it('writes the route in its own key order, whatever order the text had', () => {
    const shuffled = '{"exceptions":[{"conditions":{"ba":{"leaveFrom":"12:00"},"maxStops":0},"pair":["AMS","HEL"]}],'
      + '"conditions":{"ba":{"arriveBy":null,"leaveFrom":null},"ab":{"arriveBy":null,"leaveFrom":null},'
      + '"connectVia":["ARN","CPH"],"maxConnectionMinutes":120,"maxStops":1,"airlines":["AY","SK","KL"]},'
      + '"to":["HEL","TKU"],"from":["AMS"],"v":1}'

    expect(serializeRoute(parseRoute(shuffled))).toBe(
      serializeRoute({ ...DEFAULT_ROUTE, exceptions: [{ pair: ['AMS', 'HEL'], conditions: { maxStops: 0, ba: { leaveFrom: '12:00' } } }] }),
    )
  })

  it('leaves out of an exception what it leaves out: as the route', () => {
    const raw = serializeRoute({ ...DEFAULT_ROUTE, exceptions: [{ pair: ['AMS', 'TKU'], conditions: { ab: { arriveBy: '20:00' } } }] })

    expect(parseRoute(raw).exceptions).toEqual([{ pair: ['AMS', 'TKU'], conditions: { ab: { arriveBy: '20:00' } } }])
  })

  it('a key named __proto__ is an unknown key, not a prototype', () => {
    expect(reasonFor('{"__proto__":{"v":1}}')).toBe('Unknown key "__proto__" in the route.')
  })

  it('reads a string of ten million escapes (20 million characters) without overflowing', () => {
    expect(reasonFor(`"${'\\n'.repeat(10_000_000)}"`)).toBe('The route must be a JSON object.')
  })

  it('throws only a RouteError, for text of any kind', () => {
    for (const raw of ['', ' ', 'null', 'true', '"x"', '1', '[]', '{}', '{"v":1}', '\uFEFF{}']) {
      expect(() => parseRoute(raw)).toThrow(RouteError)
    }
  })
})

describe('sideLabel', () => {
  it('names one airport', () => {
    expect(sideLabel(['AMS'])).toBe('AMS')
  })

  it('names the airports of a side in the route\'s order', () => {
    expect(sideLabel(['HEL', 'TKU'])).toBe('HEL, TKU')
  })
})

const THREE_BY_TWO: Route = { ...DEFAULT_ROUTE, from: ['AMS', 'CPH', 'ARN'], to: ['HEL', 'TKU'] }

describe('ordered', () => {
  const KNOWN = ['AMS', 'HEL', 'TKU', 'ARN', 'CPH'] as const

  it('keeps the order the route had for the codes it had, then adds new ones in the known order', () => {
    expect(ordered(['ARN', 'AMS', 'CPH', 'TKU'], ['CPH', 'AMS'], KNOWN)).toEqual(['CPH', 'AMS', 'TKU', 'ARN'])
  })

  it('leaves out what is no longer chosen', () => {
    expect(ordered(['AMS'], ['CPH', 'AMS'], KNOWN)).toEqual(['AMS'])
    expect(ordered([], ['CPH', 'AMS'], KNOWN)).toEqual([])
  })
})

describe('pairCount and callsPerSearch', () => {
  it('counts one airport pair per origin and destination', () => {
    expect(pairCount({ ...DEFAULT_ROUTE, from: ['AMS'], to: ['HEL'] })).toBe(1)
    expect(pairCount(DEFAULT_ROUTE)).toBe(2)
    expect(pairCount(THREE_BY_TWO)).toBe(6)
    expect(pairCount({ ...DEFAULT_ROUTE, from: ['AMS', 'CPH', 'ARN'], to: ['HEL'] })).toBe(3)
  })

  it('a one-way search costs a call per pair', () => {
    expect(callsPerSearch(DEFAULT_ROUTE, false)).toBe(2)
    expect(callsPerSearch(THREE_BY_TWO, false)).toBe(6)
  })

  it('a round trip costs a call per pair for each leg', () => {
    expect(callsPerSearch(DEFAULT_ROUTE, true)).toBe(4)
    expect(callsPerSearch(THREE_BY_TWO, true)).toBe(12)
  })
})

const withConditions = (conditions: Partial<Route['conditions']>): Route =>
  ({ ...DEFAULT_ROUTE, conditions: { ...DEFAULT_ROUTE.conditions, ...conditions } })

// Route objects as the editor can build them, each with the reason the
// backend's parser gives for the same route (the shared examples' wording).
const UNUSABLE: { name: string; route: Route; reason: string }[] = [
  { name: 'no airlines', route: withConditions({ airlines: [] }), reason: 'A route needs at least one airline.' },
  { name: 'a duplicate airline', route: withConditions({ airlines: ['AY', 'SK', 'AY'] }), reason: 'AY appears twice among the airlines.' },
  { name: 'maxStops 2', route: withConditions({ maxStops: 2 as unknown as 0 }), reason: '"maxStops" must be 0 or 1.' },
  { name: 'a connection of 0 minutes', route: withConditions({ maxConnectionMinutes: 0 }), reason: '"maxConnectionMinutes" must be 1 to 720.' },
  { name: 'a connection of 721 minutes', route: withConditions({ maxConnectionMinutes: 721 }), reason: '"maxConnectionMinutes" must be 1 to 720.' },
  { name: 'an empty minutes field (NaN)', route: withConditions({ maxConnectionMinutes: Number.NaN }), reason: '"maxConnectionMinutes" must be a whole number.' },
  { name: 'a fraction of a minute', route: withConditions({ maxConnectionMinutes: 90.5 }), reason: '"maxConnectionMinutes" must be a whole number, written without a decimal point.' },
  { name: 'a time of one hour digit', route: withConditions({ ab: { leaveFrom: '7:00', arriveBy: null } }), reason: '"7:00" is not a time: write HH:MM, from 00:00 to 23:59.' },
  { name: 'no origins', route: { ...DEFAULT_ROUTE, from: [], exceptions: [] }, reason: 'A route needs 1 to 3 origin airports.' },
  { name: 'four origins', route: { ...DEFAULT_ROUTE, from: ['AMS', 'ARN', 'CPH', 'TKU'], to: ['HEL'], exceptions: [] }, reason: 'A route needs 1 to 3 origin airports.' },
  { name: 'no destinations', route: { ...DEFAULT_ROUTE, to: [], exceptions: [] }, reason: 'A route needs 1 to 3 destination airports.' },
  { name: 'an airport on both sides', route: { ...DEFAULT_ROUTE, from: ['AMS', 'HEL'] }, reason: 'HEL is both an origin and a destination.' },
  { name: 'an exception for a pair outside the route', route: { ...DEFAULT_ROUTE, from: ['CPH'] }, reason: 'The exception for AMS→HEL is not for an airport pair of the route.' },
]

describe('checkRoute', () => {
  it('finds nothing wrong with a usable route', () => {
    expect(checkRoute(DEFAULT_ROUTE)).toBeNull()
    expect(checkRoute(THREE_BY_TWO)).toBeNull()
  })

  it.each(UNUSABLE)('gives the backend\'s reason for $name', ({ route, reason }) => {
    expect(checkRoute(route)).toBe(reason)
  })

  it.each(UNUSABLE)('gives the same reason as parseRoute for $name', ({ route }) => {
    expect(checkRoute(route)).toBe(reasonFor(serializeRoute(route)))
  })
})
