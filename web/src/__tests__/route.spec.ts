import { describe, expect, it } from 'vitest'
import examples from '../../../contracts/route-examples.json'
import { DEFAULT_ROUTE, parseRoute, RouteError, serializeRoute, sideLabel, type Route } from '../route'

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
