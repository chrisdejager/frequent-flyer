import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import RouteSummary from '../RouteSummary.vue'
import { DEFAULT_ROUTE, type Route } from '../../route'

const summary = (route: Route, isDefault = false) => mount(RouteSummary, { props: { route, isDefault } })

const text = (wrapper: ReturnType<typeof summary>, testId: string) =>
  wrapper.findAll(`[data-testid="${testId}"]`).map(element => element.text())

const MINE: Route = {
  v: 1,
  from: ['AMS', 'CPH'],
  to: ['HEL', 'TKU'],
  conditions: {
    airlines: ['KL', 'AY'],
    maxStops: 1,
    maxConnectionMinutes: 90,
    connectVia: [],
    ab: { leaveFrom: '06:00', arriveBy: '23:59' },
    ba: { leaveFrom: null, arriveBy: null },
  },
  exceptions: [
    { pair: ['CPH', 'TKU'], conditions: { airlines: ['SK'], maxConnectionMinutes: 45, connectVia: ['ARN', 'CPH', 'HEL'], ab: { leaveFrom: null } } },
    { pair: ['AMS', 'TKU'], conditions: { connectVia: [] } },
    { pair: ['AMS', 'HEL'], conditions: {} },
  ],
}

describe('RouteSummary', () => {
  it('shows the default route as Gate 1 describes it', () => {
    const wrapper = summary(DEFAULT_ROUTE, true)

    expect(wrapper.find('[data-testid="route-airports"]').text()).toBe('AMS ⇄ HEL, TKU')
    expect(text(wrapper, 'route-condition')).toEqual([
      'At most 1 connection, via ARN or CPH, ≤ 2 h',
      'Finnair, SAS, KLM',
      'Any time',
    ])
    expect(text(wrapper, 'route-exception')).toEqual([
      'Exception AMS ⇄ HEL: direct only · AMS → HEL: arrive by 21:00 · HEL → AMS: leave from 12:00',
    ])
  })

  it('shows the sides, every condition and a line per exception of another route', () => {
    const wrapper = summary(MINE)

    expect(wrapper.find('[data-testid="route-airports"]').text()).toBe('AMS, CPH ⇄ HEL, TKU')
    expect(text(wrapper, 'route-condition')).toEqual([
      'At most 1 connection, ≤ 1 h 30 min',
      'KLM, Finnair',
      'AMS, CPH → HEL, TKU: leave from 06:00, arrive by 23:59',
    ])
    expect(text(wrapper, 'route-exception')).toEqual([
      'Exception CPH ⇄ TKU: SAS · via ARN, CPH or HEL · connection ≤ 45 min · CPH → TKU: leave any time',
      'Exception AMS ⇄ TKU: via any airport',
      'Exception AMS ⇄ HEL: as the route',
    ])
  })

  it('names direct only, and the return\'s times, on the route', () => {
    const route: Route = {
      ...MINE,
      conditions: { ...MINE.conditions, maxStops: 0, ab: { leaveFrom: null, arriveBy: null }, ba: { leaveFrom: null, arriveBy: '20:00' } },
      exceptions: [{ pair: ['CPH', 'HEL'], conditions: { maxStops: 1, ba: { leaveFrom: '07:00', arriveBy: null } } }],
    }
    const wrapper = summary(route)

    expect(text(wrapper, 'route-condition')).toEqual(['Direct only', 'KLM, Finnair', 'HEL, TKU → AMS, CPH: arrive by 20:00'])
    expect(text(wrapper, 'route-exception')).toEqual([
      'Exception CPH ⇄ HEL: at most 1 connection, ≤ 1 h 30 min · HEL → CPH: leave from 07:00, arrive any time',
    ])
  })

  it('an exception that allows a connection on a Direct only route shows the connection settings it takes from the route', () => {
    const route: Route = {
      ...DEFAULT_ROUTE,
      conditions: { ...DEFAULT_ROUTE.conditions, maxStops: 0 },
      exceptions: [
        { pair: ['AMS', 'TKU'], conditions: { maxStops: 1 } },
        { pair: ['AMS', 'HEL'], conditions: { maxStops: 1, connectVia: ['HEL'], maxConnectionMinutes: 45, airlines: ['AY'] } },
      ],
    }

    expect(text(summary(route), 'route-exception')).toEqual([
      'Exception AMS ⇄ TKU: at most 1 connection, via ARN or CPH, ≤ 2 h',
      'Exception AMS ⇄ HEL: at most 1 connection, via HEL, ≤ 45 min · Finnair',
    ])
  })

  it('an exception that ends up direct only says so, and names no connection settings', () => {
    const own: Route = {
      ...DEFAULT_ROUTE,
      exceptions: [{ pair: ['AMS', 'HEL'], conditions: { maxStops: 0, maxConnectionMinutes: 45, connectVia: ['HEL'] } }],
    }
    const fromRoute: Route = {
      ...DEFAULT_ROUTE,
      conditions: { ...DEFAULT_ROUTE.conditions, maxStops: 0 },
      exceptions: [
        { pair: ['AMS', 'HEL'], conditions: { maxConnectionMinutes: 45, connectVia: ['HEL'], airlines: ['AY'] } },
        { pair: ['AMS', 'TKU'], conditions: {} },
      ],
    }

    expect(text(summary(own), 'route-exception')).toEqual(['Exception AMS ⇄ HEL: direct only'])
    expect(text(summary(fromRoute), 'route-exception')).toEqual([
      'Exception AMS ⇄ HEL: direct only · Finnair',
      'Exception AMS ⇄ TKU: direct only',
    ])
  })

  it('on a route that allows a connection, the route\'s line already says how', () => {
    const route: Route = { ...DEFAULT_ROUTE, exceptions: [{ pair: ['AMS', 'TKU'], conditions: { maxStops: 1 } }] }

    expect(text(summary(route), 'route-exception')).toEqual(['Exception AMS ⇄ TKU: at most 1 connection'])
  })

  it('a connection time of whole hours, and of minutes only', () => {
    const hours = summary({ ...MINE, conditions: { ...MINE.conditions, maxConnectionMinutes: 60 } })
    const minutes = summary({ ...MINE, conditions: { ...MINE.conditions, maxConnectionMinutes: 59 } })

    expect(text(hours, 'route-condition')[0]).toBe('At most 1 connection, ≤ 1 h')
    expect(text(minutes, 'route-condition')[0]).toBe('At most 1 connection, ≤ 59 min')
  })

  it('offers Back to default route on another route, and emits reset', async () => {
    const wrapper = summary(MINE)

    await wrapper.find('[data-testid="reset-route"]').trigger('click')

    expect(wrapper.emitted('reset')).toHaveLength(1)
  })

  it('hides Back to default route on the default route', () => {
    expect(summary(DEFAULT_ROUTE, true).find('[data-testid="reset-route"]').exists()).toBe(false)
  })

  it('offers Edit route on any route, and emits edit', async () => {
    for (const wrapper of [summary(DEFAULT_ROUTE, true), summary(MINE)]) {
      const edit = wrapper.find('[data-testid="edit-route"]')
      expect(edit.text()).toBe('Edit route')

      await edit.trigger('click')

      expect(wrapper.emitted('edit')).toHaveLength(1)
      expect(wrapper.emitted('reset')).toBeUndefined()
    }
  })
})
