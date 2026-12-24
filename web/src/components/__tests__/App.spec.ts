import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import App from '../../App.vue'
import type { SearchResult } from '../../types'

// Only search() is faked: ApiError and failureOf() are the real ones.
vi.mock('../../api', async importOriginal => ({
  ...await importOriginal<typeof import('../../api')>(),
  search: vi.fn(async (): Promise<SearchResult> => mockResult),
}))

import { ApiError, search } from '../../api'
import { makeOption, makeResult } from '../../__tests__/fixtures'
import { DEFAULT_ROUTE, serializeRoute, type Route } from '../../route'
import { routeQuery, STORAGE_KEY } from '../../routeState'

const finnairOption = {
  carrier: 'AY',
  carrierLabel: 'Finnair',
  origin: 'AMS',
  destination: 'HEL',
  departAt: '2026-10-29T06:00:00+00:00',
  arriveAt: '2026-10-29T14:00:00+00:00',
  stops: 0,
  via: null,
  connectionMinutes: null,
  flightNumbers: ['AY842'],
  bookingRef: null,
  observedAt: null,
  cost: {
    basePrice: 15650,
    total: 15650,
    totalFormatted: '€ 156,50',
  },
}

const klmOption = {
  carrier: 'KL',
  carrierLabel: 'KLM',
  origin: 'AMS',
  destination: 'TKU',
  departAt: '2026-10-29T08:00:00+00:00',
  arriveAt: '2026-10-29T18:00:00+00:00',
  stops: 1,
  via: 'AMS',
  connectionMinutes: 60,
  flightNumbers: ['KL1234', 'KL5678'],
  bookingRef: null,
  observedAt: null,
  cost: {
    basePrice: 19900,
    total: 19900,
    totalFormatted: '€ 199,00',
  },
}

const mockResult: SearchResult = {
  traveller: { id: 'default', name: 'Traveller' },
  searchedAt: '2026-09-17T10:00:00Z',
  options: [finnairOption, klmOption],
}

// A fixed "today" for every test in this file: the default outbound date and
// the day shift ("never before today") depend on it. Only Date is faked, so
// flushPromises (setTimeout) keeps working. Midday, so no time zone flips the day.
const TODAY = '2026-10-20'

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(new Date(`${TODAY}T12:00:00`))
  // Every test opens the app without a route in the address or on the device.
  window.history.replaceState(null, '', '/')
  window.localStorage.clear()
})

afterEach(() => {
  vi.useRealTimers()
})

describe('App — default date', () => {
  it('the outbound date starts at today, the return empty', async () => {
    const wrapper = mount(App)
    await flushPromises()

    expect((wrapper.find('[data-testid="out-date"]').element as HTMLInputElement).value).toBe(TODAY)
    expect((wrapper.find('[data-testid="back-date"]').element as HTMLInputElement).value).toBe('')
  })
})

describe('App', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('has no traveller choice: without baggage costs both get the same price', async () => {
    const wrapper = mount(App)
    await flushPromises()

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[data-testid="traveller"]').exists()).toBe(false)
    expect(wrapper.find('.traveller-label').exists()).toBe(false)
  })

  it('does not go on the network — api.search is called mocked', async () => {
    const wrapper = mount(App)
    await flushPromises()

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(vi.mocked(search)).toHaveBeenCalled()
  })

  it('searches outbound and return with the route, and the correct direction and date per leg', async () => {
    const wrapper = mount(App)
    await flushPromises()

    await wrapper.find('[data-testid="out-date"]').setValue('2026-10-29')
    await wrapper.find('[data-testid="back-date"]').setValue('2026-11-09')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(vi.mocked(search)).toHaveBeenCalledTimes(2)
    expect(vi.mocked(search)).toHaveBeenCalledWith('2026-10-29', 'ab', DEFAULT_ROUTE, 'default')
    expect(vi.mocked(search)).toHaveBeenCalledWith('2026-11-09', 'ba', DEFAULT_ROUTE, 'default')

    // Each leg gets its own column with its own options.
    const columns = wrapper.findAll('[data-testid="leg-column"]')
    expect(columns).toHaveLength(2)
    expect(columns[0].text()).toContain('Outbound')
    expect(columns[0].text()).toContain('Finnair')
    expect(columns[1].text()).toContain('Return')
    expect(columns[1].text()).toContain('Finnair')

    expect(wrapper.find('[data-testid="total-bar"]').exists()).toBe(true)
  })
})

async function searchWith(outDate: string, backDate: string) {
  const wrapper = mount(App)
  await flushPromises()
  await wrapper.find('[data-testid="out-date"]').setValue(outDate)
  await wrapper.find('[data-testid="back-date"]').setValue(backDate)
  await wrapper.find('form').trigger('submit')
  await flushPromises()

  return wrapper
}

describe('App — total', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('default is the cheapest outbound + cheapest return', async () => {
    // Per direction its own result; the API sends each cheapest first.
    vi.mocked(search).mockImplementation(async (_date, direction) =>
      direction === 'ab'
        ? makeResult([makeOption('KLM', 15650), makeOption('SAS', 17000)])
        : makeResult([makeOption('Finnair', 9875), makeOption('SAS', 12000)]),
    )

    const wrapper = await searchWith('2026-10-29', '2026-11-09')

    expect(wrapper.find('[data-testid="total-sum"]').text()).toBe('€ 255,25')
    expect(wrapper.find('[data-testid="total-bar"]').text()).toContain('Cheapest combination')
  })

  it('clicking another option updates the total without a new search', async () => {
    vi.mocked(search).mockImplementation(async (_date, direction) =>
      direction === 'ab'
        ? makeResult([makeOption('KLM', 15650), makeOption('SAS', 17000)])
        : makeResult([makeOption('Finnair', 9875)]),
    )

    const wrapper = await searchWith('2026-10-29', '2026-11-09')
    expect(vi.mocked(search)).toHaveBeenCalledTimes(2)

    // Second card from the outbound column: SAS € 170.00.
    const outColumn = wrapper.findAll('[data-testid="leg-column"]')[0]
    await outColumn.findAll('article')[1].trigger('click')

    const bar = wrapper.find('[data-testid="total-bar"]')
    expect(wrapper.find('[data-testid="total-sum"]').text()).toBe('€ 268,75')
    expect(bar.text()).toContain('SAS')
    // No longer the cheapest — the bar should not claim that either.
    expect(bar.text()).toContain('Your choice')
    expect(bar.text()).not.toContain('Cheapest combination')
    expect(vi.mocked(search)).toHaveBeenCalledTimes(2)

    // Back to the cheapest: the bar says so again.
    await outColumn.findAll('article')[0].trigger('click')
    expect(bar.text()).toContain('Cheapest combination')
  })
})

describe('App — dates', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(search).mockImplementation(async () => makeResult([makeOption('KLM', 15650)]))
  })

  it('searches only once without return date', async () => {
    const wrapper = await searchWith('2026-10-29', '')

    expect(vi.mocked(search)).toHaveBeenCalledOnce()
    expect(vi.mocked(search)).toHaveBeenCalledWith('2026-10-29', 'ab', DEFAULT_ROUTE, 'default')
    expect(wrapper.findAll('[data-testid="leg-column"]')).toHaveLength(1)
    expect(wrapper.find('[data-testid="total-sum"]').text()).toBe('€ 156,50')
    expect(wrapper.find('[data-testid="total-bar"]').text()).toContain('Outbound only')
  })

  it('does not search with return date before departure date and shows a message', async () => {
    // :min keeps the picker from offering such a date, but a typed date can still
    // get past it in a browser. jsdom instead empties a value below min, which
    // would turn this into a one-way search; so drop min to reach the guard.
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('[data-testid="out-date"]').setValue('2026-11-09')
    wrapper.find('[data-testid="back-date"]').element.removeAttribute('min')
    await wrapper.find('[data-testid="back-date"]').setValue('2026-10-29')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(vi.mocked(search)).not.toHaveBeenCalled()
    expect(wrapper.find('[data-testid="form-error"]').text()).toContain('Return date is before departure date')
    expect(wrapper.find('[data-testid="total-bar"]').exists()).toBe(false)
  })

  it('a return date filled in after the search does not show an empty return column', async () => {
    const wrapper = await searchWith('2026-10-29', '')
    await wrapper.find('[data-testid="back-date"]').setValue('2026-11-09')

    expect(wrapper.findAll('[data-testid="leg-column"]')).toHaveLength(1)
  })
})

describe('App — robust', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('an error on one side leaves the other side standing', async () => {
    vi.mocked(search).mockImplementation(async (_date, direction) => {
      if (direction === 'ba') {
        throw new Error('ignav returned 503')
      }
      return makeResult([makeOption('KLM', 15650)])
    })

    const wrapper = await searchWith('2026-10-29', '2026-11-09')
    const [outColumn, backColumn] = wrapper.findAll('[data-testid="leg-column"]')

    expect(outColumn.text()).toContain('KLM')
    expect(backColumn.text()).toContain('ignav returned 503')
    expect(wrapper.find('[data-testid="total-sum"]').text()).toBe('€ 156,50')
    expect(wrapper.find('[data-testid="total-bar"]').text()).toContain('Return missing')
  })

  it('a failed search shows its request id in that leg\'s column', async () => {
    vi.mocked(search).mockImplementation(async (_date, direction) => {
      if (direction === 'ba') {
        throw new ApiError('The flight source is unavailable.', 'c0a8e1f4b29d4e7a')
      }
      return makeResult([makeOption('KLM', 15650)])
    })

    const wrapper = await searchWith('2026-10-29', '2026-11-09')
    const [outColumn, backColumn] = wrapper.findAll('[data-testid="leg-column"]')

    expect(backColumn.text()).toContain('The flight source is unavailable.')
    expect(backColumn.find('[data-testid="request-id"]').text()).toContain('c0a8e1f4b29d4e7a')
    expect(outColumn.find('[data-testid="request-id"]').exists()).toBe(false)
  })

  it('a new search clears the failure and its request id', async () => {
    vi.mocked(search).mockRejectedValueOnce(new ApiError('The flight source is unavailable.', 'c0a8e1f4b29d4e7a'))

    const wrapper = await searchWith('2026-10-29', '')
    expect(wrapper.find('[data-testid="request-id"]').exists()).toBe(true)

    vi.mocked(search).mockResolvedValue(makeResult([makeOption('KLM', 15650)]))
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[data-testid="request-id"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="leg-column"]').text()).not.toContain('unavailable')
  })

  it('the search button is disabled while one side is still loading', async () => {
    // This is what prevents a race between two search actions (owner decision
    // slice 5, ADR-0002: no requestId counter; not the request id a failure
    // shows). Without :disabled a second search could start while the first
    // is still running.
    let releaseBack!: (r: SearchResult) => void
    vi.mocked(search).mockImplementation((_date, direction) =>
      direction === 'ba'
        ? new Promise(resolve => { releaseBack = resolve })
        : Promise.resolve(makeResult([makeOption('KLM', 15650)])),
    )

    const wrapper = await searchWith('2026-10-29', '2026-11-09')
    const button = wrapper.find('button[type="submit"]')

    // Outbound is in, return not yet: button stays disabled.
    expect(wrapper.find('[data-testid="leg-column"]').text()).toContain('KLM')
    expect(button.attributes('disabled')).toBeDefined()
    expect(button.text()).toBe('Searching…')

    releaseBack(makeResult([makeOption('Finnair', 9875)]))
    await flushPromises()

    expect(button.attributes('disabled')).toBeUndefined()
    expect(button.text()).toBe('Search 4 flight-data calls')
  })
})

describe('App — departing from', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(search).mockImplementation(async () => makeResult([makeOption('KLM', 15650)]))
  })

  it('offers the two sides of the route, the from side first', async () => {
    const wrapper = mount(App)
    await flushPromises()

    const options = wrapper.findAll('[data-testid="start"] option')
    expect(options.map(option => (option.element as HTMLOptionElement).value)).toEqual(['from', 'to'])
    expect(options.map(option => option.text())).toEqual(['AMS', 'HEL, TKU'])
    expect(wrapper.find('form').text()).toContain('Outbound (AMS → HEL, TKU)')
    expect(wrapper.find('form').text()).toContain('Return (HEL, TKU → AMS)')
    expect((wrapper.find('[data-testid="start"]').element as HTMLSelectElement).value).toBe('from')
  })

  it('departing from the route\'s to side searches ba first, then ab', async () => {
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('[data-testid="start"]').setValue('to')

    expect(wrapper.find('form').text()).toContain('Outbound (HEL, TKU → AMS)')
    expect(wrapper.find('form').text()).toContain('Return (AMS → HEL, TKU)')

    await wrapper.find('[data-testid="out-date"]').setValue('2026-10-25')
    await wrapper.find('[data-testid="back-date"]').setValue('2026-10-29')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(vi.mocked(search)).toHaveBeenCalledWith('2026-10-25', 'ba', DEFAULT_ROUTE, 'default')
    expect(vi.mocked(search)).toHaveBeenCalledWith('2026-10-29', 'ab', DEFAULT_ROUTE, 'default')
  })
})

describe('App — return date picker', () => {
  it('the return picker cannot go before the outbound date', async () => {
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('[data-testid="out-date"]').setValue('2026-11-03')

    expect(wrapper.find('[data-testid="back-date"]').attributes('min')).toBe('2026-11-03')
  })

  it('moving the outbound past the return takes the return along', async () => {
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('[data-testid="out-date"]').setValue('2026-10-29')
    await wrapper.find('[data-testid="back-date"]').setValue('2026-11-02')
    await wrapper.find('[data-testid="out-date"]').setValue('2026-11-05')

    expect((wrapper.find('[data-testid="back-date"]').element as HTMLInputElement).value).toBe('2026-11-05')
  })

  it('an empty return stays empty: one-way stays one-way', async () => {
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('[data-testid="out-date"]').setValue('2026-11-05')

    expect((wrapper.find('[data-testid="back-date"]').element as HTMLInputElement).value).toBe('')
  })
})

describe('App — day shift', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(search).mockImplementation(async () => makeResult([makeOption('KLM', 15650)]))
  })

  it('a day forward on the outbound searches only the outbound, on the next day', async () => {
    const wrapper = await searchWith('2026-10-29', '2026-11-09')
    vi.mocked(search).mockClear()

    await wrapper.findAll('[data-testid="leg-column"]')[0].find('[data-testid="next-day"]').trigger('click')
    await flushPromises()

    expect(vi.mocked(search)).toHaveBeenCalledOnce()
    expect(vi.mocked(search)).toHaveBeenCalledWith('2026-10-30', 'ab', DEFAULT_ROUTE, 'default')
    const [outColumn, backColumn] = wrapper.findAll('[data-testid="leg-column"]')
    expect(outColumn.find('h2').text()).toContain('30 oktober')
    expect(backColumn.find('h2').text()).toContain('9 november')
    expect((wrapper.find('[data-testid="out-date"]').element as HTMLInputElement).value).toBe('2026-10-30')
  })

  it('shifting uses the searched date, not a date typed into the form since', async () => {
    const wrapper = await searchWith('2026-10-29', '2026-11-09')
    await wrapper.find('[data-testid="back-date"]').setValue('2026-12-01')
    vi.mocked(search).mockClear()

    await wrapper.findAll('[data-testid="leg-column"]')[1].find('[data-testid="prev-day"]').trigger('click')
    await flushPromises()

    expect(vi.mocked(search)).toHaveBeenCalledWith('2026-11-08', 'ba', DEFAULT_ROUTE, 'default')
  })

  it('the outbound cannot be shifted past the return', async () => {
    const wrapper = await searchWith('2026-11-09', '2026-11-09')

    const [outColumn, backColumn] = wrapper.findAll('[data-testid="leg-column"]')
    expect(outColumn.find('[data-testid="next-day"]').attributes('disabled')).toBeDefined()
    expect(backColumn.find('[data-testid="prev-day"]').attributes('disabled')).toBeDefined()
  })

  it('the arrows are disabled while a search is running', async () => {
    let release!: (r: SearchResult) => void
    vi.mocked(search).mockImplementation(() => new Promise(resolve => { release = resolve }))

    const wrapper = await searchWith('2026-10-29', '')

    expect(wrapper.find('[data-testid="next-day"]').attributes('disabled')).toBeDefined()
    release(makeResult([makeOption('KLM', 15650)]))
    await flushPromises()
    expect(wrapper.find('[data-testid="next-day"]').attributes('disabled')).toBeUndefined()
  })
})

describe('App — no stale results while searching', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  /** First search answers at once; every later call waits until released. */
  async function searchThenHold() {
    let release!: (r: SearchResult) => void
    vi.mocked(search).mockImplementation(async () => makeResult([makeOption('Oldair', 15650)]))
    const wrapper = await searchWith('2026-10-29', '2026-11-09')
    vi.mocked(search).mockImplementation(() => new Promise(resolve => { release = resolve }))

    return { wrapper, release: (r: SearchResult) => release(r) }
  }

  it('a day shift clears that side at once and leaves the other side standing', async () => {
    const { wrapper, release } = await searchThenHold()

    await wrapper.findAll('[data-testid="leg-column"]')[0].find('[data-testid="next-day"]').trigger('click')

    const [outColumn, backColumn] = wrapper.findAll('[data-testid="leg-column"]')
    expect(outColumn.text()).not.toContain('Oldair')
    expect(outColumn.text()).toContain('Searching')
    expect(backColumn.text()).toContain('Oldair')
    expect(wrapper.find('[data-testid="total-sum"]').text()).toBe('…')

    release(makeResult([makeOption('Newair', 9875)]))
    await flushPromises()
    expect(wrapper.findAll('[data-testid="leg-column"]')[0].text()).toContain('Newair')
    expect(wrapper.find('[data-testid="total-sum"]').text()).toBe('€ 255,25')
  })

  it('a new search from the form clears both sides at once', async () => {
    const { wrapper } = await searchThenHold()

    await wrapper.find('[data-testid="out-date"]').setValue('2026-10-30')
    await wrapper.find('form').trigger('submit')

    for (const column of wrapper.findAll('[data-testid="leg-column"]')) {
      expect(column.text()).not.toContain('Oldair')
    }
  })
})

const MINE: Route = {
  ...DEFAULT_ROUTE,
  from: ['AMS', 'CPH'],
  to: ['HEL'],
  exceptions: [{ pair: ['CPH', 'HEL'], conditions: { maxStops: 0 } }],
}

describe('App — which route opens', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(search).mockImplementation(async () => makeResult([makeOption('KLM', 15650)]))
  })

  it('without a link or a stored route, the default route opens: its summary, no Back to default route', async () => {
    const wrapper = mount(App)
    await flushPromises()

    expect(wrapper.find('[data-testid="route-airports"]').text()).toBe('AMS ⇄ HEL, TKU')
    expect(wrapper.find('[data-testid="reset-route"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Demo route')
  })

  it('a link opens its route: the summary, Departing from and every search use it', async () => {
    window.history.replaceState(null, '', routeQuery(MINE))
    const wrapper = mount(App)
    await flushPromises()

    expect(wrapper.find('[data-testid="route-airports"]').text()).toBe('AMS, CPH ⇄ HEL')
    expect(wrapper.findAll('[data-testid="start"] option').map(option => option.text())).toEqual(['AMS, CPH', 'HEL'])
    expect(wrapper.find('form').text()).toContain('Outbound (AMS, CPH → HEL)')

    await wrapper.find('[data-testid="back-date"]').setValue('2026-10-29')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(vi.mocked(search)).toHaveBeenCalledWith(TODAY, 'ab', MINE, 'default')
    expect(vi.mocked(search)).toHaveBeenCalledWith('2026-10-29', 'ba', MINE, 'default')
  })

  it('a link\'s route is remembered on this device', async () => {
    window.history.replaceState(null, '', routeQuery(MINE))
    mount(App)
    await flushPromises()

    expect(window.localStorage.getItem(STORAGE_KEY)).toBe(serializeRoute(MINE))
  })

  it('without a link, the last route opens, and the address then holds it', async () => {
    window.localStorage.setItem(STORAGE_KEY, serializeRoute(MINE))
    const wrapper = mount(App)
    await flushPromises()

    expect(wrapper.find('[data-testid="route-airports"]').text()).toBe('AMS, CPH ⇄ HEL')
    expect(window.location.search).toBe(routeQuery(MINE))
  })

  it('an unreadable link shows its reason, opens the last route and makes no search call', async () => {
    window.localStorage.setItem(STORAGE_KEY, serializeRoute(MINE))
    const link = `?route=${encodeURIComponent('{"v":1,"from":["XXX"]}')}`
    window.history.replaceState(null, '', link)
    const wrapper = mount(App)
    await flushPromises()

    // The faulty link stays in the address, to be fixed by hand or reloaded with its message.
    expect(window.location.search).toBe(link)

    expect(wrapper.find('[data-testid="link-error-text"]').text()).toBe('The route in this link can\'t be read: The route has no "to".')
    expect(wrapper.find('[data-testid="route-airports"]').text()).toBe('AMS, CPH ⇄ HEL')
    expect(vi.mocked(search)).not.toHaveBeenCalled()
    expect(window.localStorage.getItem(STORAGE_KEY)).toBe(serializeRoute(MINE))
  })

  it('a readable link is rewritten in the route\'s own form', async () => {
    const shuffled = JSON.stringify({ exceptions: MINE.exceptions, conditions: MINE.conditions, to: MINE.to, from: MINE.from, v: 1 })
    window.history.replaceState(null, '', `?route=${encodeURIComponent(shuffled)}`)
    mount(App)
    await flushPromises()

    expect(window.location.search).toBe(routeQuery(MINE))
  })

  it('the message of an unreadable link can be dismissed', async () => {
    window.history.replaceState(null, '', '?route=%7B')
    const wrapper = mount(App)
    await flushPromises()
    expect(wrapper.find('[data-testid="reset-route"]').exists()).toBe(false)

    await wrapper.find('[data-testid="dismiss-link-error"]').trigger('click')

    expect(wrapper.find('[data-testid="link-error"]').exists()).toBe(false)
    expect(window.location.search).toBe('?route=%7B')
  })

  it('a readable link shows no message', async () => {
    window.history.replaceState(null, '', routeQuery(MINE))
    const wrapper = mount(App)
    await flushPromises()

    expect(wrapper.find('[data-testid="link-error"]').exists()).toBe(false)
  })
})

describe('App — back to default route', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(search).mockImplementation(async () => makeResult([makeOption('KLM', 15650)]))
  })

  async function searchedOnALink(link: string) {
    window.history.replaceState(null, '', link)
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    return wrapper
  }

  it('opens the default route, writes it to the address and the device, and clears the results', async () => {
    const wrapper = await searchedOnALink(routeQuery(MINE))
    expect(wrapper.find('[data-testid="leg-column"]').exists()).toBe(true)

    await wrapper.find('[data-testid="reset-route"]').trigger('click')

    expect(wrapper.find('[data-testid="route-airports"]').text()).toBe('AMS ⇄ HEL, TKU')
    expect(wrapper.find('[data-testid="reset-route"]').exists()).toBe(false)
    expect(window.location.search).toBe(routeQuery(DEFAULT_ROUTE))
    expect(window.localStorage.getItem(STORAGE_KEY)).toBe(serializeRoute(DEFAULT_ROUTE))
    expect(wrapper.find('[data-testid="leg-column"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="total-bar"]').exists()).toBe(false)

    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(vi.mocked(search)).toHaveBeenLastCalledWith(TODAY, 'ab', DEFAULT_ROUTE, 'default')
  })

  it('clears the message of an unreadable link', async () => {
    window.localStorage.setItem(STORAGE_KEY, serializeRoute(MINE))
    const wrapper = await searchedOnALink('?route=%7B')

    await wrapper.find('[data-testid="reset-route"]').trigger('click')

    expect(wrapper.find('[data-testid="link-error"]').exists()).toBe(false)
  })

  it('an answer that arrives after the route changed is not shown', async () => {
    window.history.replaceState(null, '', routeQuery(MINE))
    const releases: ((r: SearchResult) => void)[] = []
    vi.mocked(search).mockImplementation(() => new Promise(resolve => { releases.push(resolve) }))
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('form').trigger('submit')

    await wrapper.find('[data-testid="reset-route"]').trigger('click')
    expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeUndefined()
    await wrapper.find('form').trigger('submit')
    releases[1](makeResult([makeOption('Newair', 9875)]))
    releases[0](makeResult([makeOption('Oldair', 15650)]))
    await flushPromises()

    expect(wrapper.text()).toContain('Newair')
    expect(wrapper.text()).not.toContain('Oldair')
  })

  it('a failure that arrives after the route changed is not shown', async () => {
    window.history.replaceState(null, '', routeQuery(MINE))
    const rejects: ((e: Error) => void)[] = []
    vi.mocked(search)
      .mockImplementationOnce(() => new Promise((_resolve, reject) => { rejects.push(reject) }))
      .mockImplementationOnce(async () => makeResult([makeOption('Newair', 9875)]))
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('form').trigger('submit')
    await wrapper.find('[data-testid="reset-route"]').trigger('click')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    rejects[0](new ApiError('The flight source is unavailable.', 'c0a8e1f4b29d4e7a'))
    await flushPromises()

    expect(wrapper.text()).toContain('Newair')
    expect(wrapper.text()).not.toContain('The flight source is unavailable.')
  })

  it('a late answer under the earlier route does not end a search under the new one', async () => {
    window.history.replaceState(null, '', routeQuery(MINE))
    const releases: ((r: SearchResult) => void)[] = []
    vi.mocked(search).mockImplementation(() => new Promise(resolve => { releases.push(resolve) }))
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('form').trigger('submit')
    await wrapper.find('[data-testid="reset-route"]').trigger('click')
    await wrapper.find('form').trigger('submit')

    releases[0](makeResult([makeOption('Oldair', 15650)]))
    await flushPromises()

    expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeDefined()
    releases[1](makeResult([makeOption('Newair', 9875)]))
    await flushPromises()
    expect(wrapper.text()).toContain('Newair')
    expect(wrapper.text()).not.toContain('Oldair')
  })
})

describe('App — the cost of a search', () => {
  it('the Search button shows the calls of the default route, one way and round trip', async () => {
    const wrapper = mount(App)
    await flushPromises()
    expect(wrapper.find('[data-testid="search-cost"]').text()).toBe('2 flight-data calls')

    await wrapper.find('[data-testid="back-date"]').setValue('2026-10-29')
    expect(wrapper.find('[data-testid="search-cost"]').text()).toBe('4 flight-data calls')

    await wrapper.find('[data-testid="back-date"]').setValue('')
    expect(wrapper.find('[data-testid="search-cost"]').text()).toBe('2 flight-data calls')
  })

  it('the calls follow the route that is open', async () => {
    window.history.replaceState(null, '', routeQuery({ ...DEFAULT_ROUTE, from: ['AMS', 'CPH', 'ARN'], exceptions: [] }))
    const wrapper = mount(App)
    await flushPromises()
    expect(wrapper.find('[data-testid="search-cost"]').text()).toBe('6 flight-data calls')
  })

  it('one call is one call', async () => {
    window.history.replaceState(null, '', routeQuery({ ...DEFAULT_ROUTE, to: ['HEL'] }))
    const wrapper = mount(App)
    await flushPromises()
    expect(wrapper.find('[data-testid="search-cost"]').text()).toBe('1 flight-data call')
  })
})

describe('App — edit route', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(search).mockImplementation(async () => makeResult([makeOption('KLM', 15650)]))
  })

  async function searched() {
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('[data-testid="leg-column"]').exists()).toBe(true)

    return wrapper
  }

  it('Edit route opens the editor in place of the summary', async () => {
    const wrapper = mount(App)
    await flushPromises()

    await wrapper.find('[data-testid="edit-route"]').trigger('click')

    expect(wrapper.find('[data-testid="route-editor"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="route-summary"]').exists()).toBe(false)
    expect((wrapper.find('[data-testid="from-AMS"]').element as HTMLInputElement).checked).toBe(true)
  })

  it('Cancel closes the editor and changes nothing', async () => {
    const wrapper = await searched()
    await wrapper.find('[data-testid="edit-route"]').trigger('click')
    await wrapper.find('[data-testid="from-CPH"]').setValue(true)

    await wrapper.find('[data-testid="cancel-edit"]').trigger('click')

    expect(wrapper.find('[data-testid="route-editor"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="route-airports"]').text()).toBe('AMS ⇄ HEL, TKU')
    expect(window.location.search).toBe(routeQuery(DEFAULT_ROUTE))
    expect(window.localStorage.getItem(STORAGE_KEY)).toBeNull()
    expect(wrapper.find('[data-testid="leg-column"]').exists()).toBe(true)
  })

  it('saving a route changes the address and the device\'s memory, clears the results, and the next search sends it', async () => {
    const wrapper = await searched()
    await wrapper.find('[data-testid="edit-route"]').trigger('click')
    await wrapper.find('[data-testid="from-CPH"]').setValue(true)
    await wrapper.find('[data-testid="airline-SK"]').setValue(false)
    const saved: Route = {
      ...DEFAULT_ROUTE,
      from: ['AMS', 'CPH'],
      conditions: { ...DEFAULT_ROUTE.conditions, airlines: ['AY', 'KL'] },
    }

    await wrapper.find('[data-testid="save-route"]').trigger('click')

    expect(wrapper.find('[data-testid="route-editor"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="route-airports"]').text()).toBe('AMS, CPH ⇄ HEL, TKU')
    expect(window.location.search).toBe(routeQuery(saved))
    expect(window.localStorage.getItem(STORAGE_KEY)).toBe(serializeRoute(saved))
    expect(wrapper.find('[data-testid="leg-column"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="total-bar"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="search-cost"]').text()).toBe('4 flight-data calls')
    expect(wrapper.find('[data-testid="reset-route"]').exists()).toBe(true)

    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(vi.mocked(search)).toHaveBeenLastCalledWith(TODAY, 'ab', saved, 'default')
  })

  it('an answer that arrives after a save is not shown', async () => {
    const releases: ((r: SearchResult) => void)[] = []
    vi.mocked(search).mockImplementation(() => new Promise(resolve => { releases.push(resolve) }))
    const wrapper = mount(App)
    await flushPromises()
    await wrapper.find('form').trigger('submit')
    await wrapper.find('[data-testid="edit-route"]').trigger('click')
    await wrapper.find('[data-testid="from-CPH"]').setValue(true)
    await wrapper.find('[data-testid="save-route"]').trigger('click')

    releases[0](makeResult([makeOption('Oldair', 15650)]))
    await flushPromises()

    expect(wrapper.text()).not.toContain('Oldair')
    expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeUndefined()
  })
})
