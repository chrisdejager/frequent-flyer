import { describe, expect, it } from 'vitest'
import examples from '../../../contracts/route-examples.json'
import { DEFAULT_ROUTE, serializeRoute, type Route } from '../route'

// The shared examples (contracts/route-examples.json), also read by the
// backend's RouteParserTest.
const defaultRoute = examples.valid.find(example => example.name === 'default route')

describe('route', () => {
  it('DEFAULT_ROUTE is the shared example "default route"', () => {
    expect(defaultRoute).toBeDefined()
    expect(DEFAULT_ROUTE).toEqual(JSON.parse(defaultRoute?.raw ?? ''))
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
