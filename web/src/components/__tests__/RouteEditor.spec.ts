import { describe, expect, it } from 'vitest'
import { mount, type VueWrapper } from '@vue/test-utils'
import RouteEditor from '../RouteEditor.vue'
import { DEFAULT_ROUTE, serializeRoute, type Route } from '../../route'

const editor = (route: Route = DEFAULT_ROUTE) => mount(RouteEditor, { props: { route } })

type Editor = VueWrapper<InstanceType<typeof RouteEditor>>

const field = (wrapper: Editor, testId: string) => wrapper.find(`[data-testid="${testId}"]`)

const checked = (wrapper: Editor, testId: string) => (field(wrapper, testId).element as HTMLInputElement).checked

const disabled = (wrapper: Editor, testId: string) => field(wrapper, testId).attributes('disabled') !== undefined

async function save(wrapper: Editor): Promise<Route | undefined> {
  await field(wrapper, 'save-route').trigger('click')

  return wrapper.emitted<[Route]>('save')?.[0]?.[0]
}

const DIRECT: Route = {
  v: 1,
  from: ['AMS'],
  to: ['HEL'],
  conditions: {
    airlines: ['KL'],
    maxStops: 0,
    maxConnectionMinutes: 60,
    connectVia: [],
    ab: { leaveFrom: '07:00', arriveBy: null },
    ba: { leaveFrom: null, arriveBy: '22:30' },
  },
  exceptions: [],
}

describe('RouteEditor — opening', () => {
  it('shows the route: airports per side, airlines, connections, connect via and times', () => {
    const wrapper = editor()

    expect(['AMS', 'HEL', 'TKU', 'ARN', 'CPH'].filter(code => checked(wrapper, `from-${code}`))).toEqual(['AMS'])
    expect(['AMS', 'HEL', 'TKU', 'ARN', 'CPH'].filter(code => checked(wrapper, `to-${code}`))).toEqual(['HEL', 'TKU'])
    expect(['AY', 'SK', 'KL'].filter(code => checked(wrapper, `airline-${code}`))).toEqual(['AY', 'SK', 'KL'])
    expect(checked(wrapper, 'one-connection')).toBe(true)
    expect(checked(wrapper, 'direct-only')).toBe(false)
    expect((field(wrapper, 'max-connection').element as HTMLInputElement).value).toBe('120')
    expect(['AMS', 'HEL', 'TKU', 'ARN', 'CPH'].filter(code => checked(wrapper, `via-${code}`))).toEqual(['ARN', 'CPH'])
    for (const time of ['ab-leave-from', 'ab-arrive-by', 'ba-leave-from', 'ba-arrive-by']) {
      expect((field(wrapper, time).element as HTMLInputElement).value).toBe('')
    }
  })

  it('shows the times of a route that has them, and names each direction by its airports', () => {
    const wrapper = editor({ ...DIRECT, from: ['AMS', 'CPH'], to: ['HEL', 'TKU'] })

    expect((field(wrapper, 'ab-leave-from').element as HTMLInputElement).value).toBe('07:00')
    expect((field(wrapper, 'ba-arrive-by').element as HTMLInputElement).value).toBe('22:30')
    expect(field(wrapper, 'ab-label').text()).toBe('AMS, CPH → HEL, TKU')
    expect(field(wrapper, 'ba-label').text()).toBe('HEL, TKU → AMS, CPH')
  })

  it('names the airlines', () => {
    expect(editor().findAll('[data-testid="airlines"] label').map(label => label.text())).toEqual(['Finnair', 'SAS', 'KLM'])
  })
})

describe('RouteEditor — airports', () => {
  it('an airport chosen on one side is disabled on the other', async () => {
    const wrapper = editor()

    expect(disabled(wrapper, 'from-HEL')).toBe(true)
    expect(disabled(wrapper, 'from-TKU')).toBe(true)
    expect(field(wrapper, 'from-HEL').element.closest('label')?.getAttribute('title')).toBe('Already a destination')
    expect(disabled(wrapper, 'to-AMS')).toBe(true)
    expect(field(wrapper, 'to-AMS').element.closest('label')?.getAttribute('title')).toBe('Already an origin')
    expect(disabled(wrapper, 'to-ARN')).toBe(false)

    await field(wrapper, 'from-ARN').setValue(true)

    expect(disabled(wrapper, 'to-ARN')).toBe(true)
    expect(disabled(wrapper, 'from-CPH')).toBe(false)
  })

  it('a fourth airport cannot be chosen on a side', async () => {
    const wrapper = editor({ ...DIRECT, from: ['AMS'], to: ['HEL'] })
    await field(wrapper, 'from-CPH').setValue(true)
    await field(wrapper, 'from-ARN').setValue(true)

    expect(disabled(wrapper, 'from-TKU')).toBe(true)
    expect(field(wrapper, 'from-TKU').element.closest('label')?.getAttribute('title')).toBe('Up to 3 per side')
    expect(disabled(wrapper, 'to-TKU')).toBe(false)

    await field(wrapper, 'from-TKU').setValue(true)
    expect((await save(wrapper))?.from).toEqual(['AMS', 'ARN', 'CPH'])
  })

  it('a side without airports says so and cannot be saved', async () => {
    const wrapper = editor(DIRECT)
    await field(wrapper, 'to-HEL').setValue(false)

    expect(field(wrapper, 'editor-error').text()).toBe('A route needs 1 to 3 destination airports.')
    expect(disabled(wrapper, 'save-route')).toBe(true)
  })

  it('keeps the route\'s order for the airports it had, and adds new ones in the known order', async () => {
    const wrapper = editor({ ...DIRECT, from: ['CPH', 'AMS'] })
    await field(wrapper, 'from-ARN').setValue(true)
    await field(wrapper, 'from-AMS').setValue(false)
    await field(wrapper, 'from-AMS').setValue(true)

    expect((await save(wrapper))?.from).toEqual(['CPH', 'AMS', 'ARN'])
  })

  it('unticking and ticking again saves the route exactly as it was', async () => {
    const wrapper = editor()
    await field(wrapper, 'to-HEL').setValue(false)
    await field(wrapper, 'to-HEL').setValue(true)
    await field(wrapper, 'airline-AY').setValue(false)
    await field(wrapper, 'airline-AY').setValue(true)
    await field(wrapper, 'via-ARN').setValue(false)
    await field(wrapper, 'via-ARN').setValue(true)

    const saved = await save(wrapper)
    expect(saved && serializeRoute(saved)).toBe(serializeRoute(DEFAULT_ROUTE))
  })

  it('adds new airlines and connection airports in the known order', async () => {
    const wrapper = editor({ ...DIRECT, conditions: { ...DIRECT.conditions, maxStops: 1 } })
    await field(wrapper, 'airline-SK').setValue(true)
    await field(wrapper, 'airline-AY').setValue(true)
    await field(wrapper, 'via-CPH').setValue(true)
    await field(wrapper, 'via-AMS').setValue(true)

    const saved = await save(wrapper)
    expect(saved?.conditions.airlines).toEqual(['KL', 'AY', 'SK'])
    expect(saved?.conditions.connectVia).toEqual(['AMS', 'CPH'])
  })
})

describe('RouteEditor — conditions', () => {
  it('no airlines: a message, and Save is disabled', async () => {
    const wrapper = editor(DIRECT)
    expect(field(wrapper, 'editor-error').exists()).toBe(false)

    await field(wrapper, 'airline-KL').setValue(false)

    expect(field(wrapper, 'editor-error').text()).toBe('A route needs at least one airline.')
    expect(disabled(wrapper, 'save-route')).toBe(true)
    await field(wrapper, 'save-route').trigger('click')
    expect(wrapper.emitted('save')).toBeUndefined()
  })

  it('Direct only hides longest connection and connect via', async () => {
    const wrapper = editor()
    expect(field(wrapper, 'max-connection').exists()).toBe(true)
    expect(field(wrapper, 'via-ARN').exists()).toBe(true)

    await field(wrapper, 'direct-only').setValue()

    expect(field(wrapper, 'max-connection').exists()).toBe(false)
    expect(field(wrapper, 'via-ARN').exists()).toBe(false)

    await field(wrapper, 'one-connection').setValue()

    expect(field(wrapper, 'max-connection').exists()).toBe(true)
  })

  it('Direct only saves the route\'s connection settings, not what was typed in the hidden fields', async () => {
    const wrapper = editor()
    await field(wrapper, 'max-connection').setValue('')
    await field(wrapper, 'via-HEL').setValue(true)
    expect(field(wrapper, 'editor-error').text()).toBe('"maxConnectionMinutes" must be a whole number.')

    await field(wrapper, 'direct-only').setValue()

    expect(field(wrapper, 'editor-error').exists()).toBe(false)
    expect((await save(wrapper))?.conditions).toEqual({ ...DEFAULT_ROUTE.conditions, maxStops: 0 })
  })

  it('Direct only keeps the connection fields while an exception allows a connection, and saves what is typed', async () => {
    const route: Route = {
      ...DEFAULT_ROUTE,
      conditions: { ...DEFAULT_ROUTE.conditions, maxStops: 0 },
      exceptions: [
        { pair: ['AMS', 'TKU'], conditions: { maxStops: 1 } },
        { pair: ['AMS', 'HEL'], conditions: { ab: { arriveBy: '21:00' } } },
      ],
    }
    const wrapper = editor(route)

    expect(field(wrapper, 'max-connection').exists()).toBe(true)
    expect(field(wrapper, 'connection-used-by').text())
      .toBe('Used by the exception for AMS ⇄ TKU, which allows a connection.')

    await field(wrapper, 'max-connection').setValue('90')
    await field(wrapper, 'via-HEL').setValue(true)

    expect((await save(wrapper))?.conditions).toEqual({
      ...route.conditions, maxConnectionMinutes: 90, connectVia: ['ARN', 'CPH', 'HEL'],
    })
  })

  it('an exception that allows a connection with its own longest connection and connect via does not keep the route\'s fields', () => {
    const wrapper = editor({
      ...DEFAULT_ROUTE,
      conditions: { ...DEFAULT_ROUTE.conditions, maxStops: 0 },
      exceptions: [
        { pair: ['AMS', 'TKU'], conditions: { maxStops: 1, maxConnectionMinutes: 45, connectVia: ['HEL'] } },
        { pair: ['AMS', 'HEL'], conditions: { maxStops: 1, maxConnectionMinutes: 45 } },
      ],
    })

    expect(field(wrapper, 'connection-used-by').text()).toBe('Used by the exception for AMS ⇄ HEL, which allows a connection.')

    const own = editor({
      ...DEFAULT_ROUTE,
      conditions: { ...DEFAULT_ROUTE.conditions, maxStops: 0 },
      exceptions: [{ pair: ['AMS', 'TKU'], conditions: { maxStops: 1, maxConnectionMinutes: 45, connectVia: ['HEL'] } }],
    })

    expect(field(own, 'max-connection').exists()).toBe(false)

    const viaOnly = editor({
      ...DEFAULT_ROUTE,
      conditions: { ...DEFAULT_ROUTE.conditions, maxStops: 0 },
      exceptions: [{ pair: ['AMS', 'TKU'], conditions: { maxStops: 1, connectVia: ['HEL'] } }],
    })

    expect(field(viaOnly, 'max-connection').exists()).toBe(true)
  })

  it('names every exception that uses the connection fields', () => {
    const wrapper = editor({
      ...DEFAULT_ROUTE,
      conditions: { ...DEFAULT_ROUTE.conditions, maxStops: 0 },
      exceptions: [
        { pair: ['AMS', 'TKU'], conditions: { maxStops: 1 } },
        { pair: ['AMS', 'HEL'], conditions: { maxStops: 1 } },
      ],
    })

    expect(field(wrapper, 'connection-used-by').text())
      .toBe('Used by the exceptions for AMS ⇄ TKU and AMS ⇄ HEL, which allow a connection.')
  })

  it('with At most 1 connection, the fields need no exception to explain them', () => {
    const wrapper = editor({ ...DEFAULT_ROUTE, exceptions: [{ pair: ['AMS', 'TKU'], conditions: { maxStops: 1 } }] })

    expect(field(wrapper, 'max-connection').exists()).toBe(true)
    expect(field(wrapper, 'connection-used-by').exists()).toBe(false)
  })

  it('an exception that left the route no longer keeps the connection fields', async () => {
    const wrapper = editor({
      ...DEFAULT_ROUTE,
      conditions: { ...DEFAULT_ROUTE.conditions, maxStops: 0 },
      exceptions: [{ pair: ['AMS', 'TKU'], conditions: { maxStops: 1 } }],
    })
    await field(wrapper, 'to-TKU').setValue(false)

    expect(field(wrapper, 'max-connection').exists()).toBe(false)
  })

  it('a longest connection out of range says why and cannot be saved', async () => {
    const wrapper = editor()
    await field(wrapper, 'max-connection').setValue('721')

    expect(field(wrapper, 'editor-error').text()).toBe('"maxConnectionMinutes" must be 1 to 720.')
    expect(disabled(wrapper, 'save-route')).toBe(true)
  })

  it('saves every condition as edited; an empty time is no limit', async () => {
    const wrapper = editor()
    await field(wrapper, 'from-CPH').setValue(true)
    await field(wrapper, 'airline-SK').setValue(false)
    await field(wrapper, 'max-connection').setValue('90')
    await field(wrapper, 'via-CPH').setValue(false)
    await field(wrapper, 'via-HEL').setValue(true)
    await field(wrapper, 'ab-leave-from').setValue('06:30')
    await field(wrapper, 'ab-arrive-by').setValue('21:00')
    await field(wrapper, 'ba-leave-from').setValue('12:00')

    expect(await save(wrapper)).toEqual({
      ...DEFAULT_ROUTE,
      from: ['AMS', 'CPH'],
      conditions: {
        airlines: ['AY', 'KL'],
        maxStops: 1,
        maxConnectionMinutes: 90,
        connectVia: ['ARN', 'HEL'],
        ab: { leaveFrom: '06:30', arriveBy: '21:00' },
        ba: { leaveFrom: '12:00', arriveBy: null },
      },
    })
  })

  it('clearing a time saves it as no limit', async () => {
    const wrapper = editor(DIRECT)
    await field(wrapper, 'ab-leave-from').setValue('')

    expect((await save(wrapper))?.conditions.ab).toEqual({ leaveFrom: null, arriveBy: null })
  })
})

describe('RouteEditor — exceptions', () => {
  it('keeps the route\'s exceptions unchanged through an edit and save', async () => {
    const wrapper = editor()
    await field(wrapper, 'airline-KL').setValue(false)

    expect((await save(wrapper))?.exceptions).toEqual(DEFAULT_ROUTE.exceptions)
    expect(field(wrapper, 'dropped-exception').exists()).toBe(false)
  })

  it('an exception whose pair leaves the route is named and left out of the saved route', async () => {
    const wrapper = editor()
    await field(wrapper, 'from-CPH').setValue(true)
    await field(wrapper, 'from-AMS').setValue(false)

    const notice = field(wrapper, 'dropped-exception')
    expect(notice.text()).toBe('Saving leaves out the exception for AMS ⇄ HEL: that pair is no longer in the route.')
    expect(notice.attributes('role')).toBe('status')
    expect(notice.classes()).toContain('warning')
    expect((await save(wrapper))?.exceptions).toEqual([])
  })

  it('choosing the airport again brings its exception back', async () => {
    const wrapper = editor()
    await field(wrapper, 'from-AMS').setValue(false)
    await field(wrapper, 'from-AMS').setValue(true)

    expect(field(wrapper, 'dropped-exception').exists()).toBe(false)
    expect((await save(wrapper))?.exceptions).toEqual(DEFAULT_ROUTE.exceptions)
  })
})

describe('RouteEditor — editing exceptions', () => {
  const exception = (wrapper: Editor, pair: string) => wrapper.find(`[data-testid="exception-${pair}"]`)

  const offered = (wrapper: Editor) => field(wrapper, 'add-exception').findAll('option').map(option => option.text())

  async function addException(wrapper: Editor, pair: string): Promise<void> {
    await field(wrapper, 'add-exception').setValue(pair)
  }

  it('shows an editor per exception of the route', () => {
    const wrapper = editor()

    expect(wrapper.findAll('[data-testid="exception-name"]').map(name => name.text())).toEqual(['AMS ⇄ HEL'])
    expect((exception(wrapper, 'AMS-HEL').find('[data-testid="exception-stops"]').element as HTMLSelectElement).value).toBe('0')
  })

  it('+ Exception for… offers only the route\'s pairs without an exception', async () => {
    const wrapper = editor()

    expect(offered(wrapper)).toEqual(['+ Exception for…', 'AMS ⇄ TKU'])

    await field(wrapper, 'from-CPH').setValue(true)

    expect(offered(wrapper)).toEqual(['+ Exception for…', 'AMS ⇄ TKU', 'CPH ⇄ HEL', 'CPH ⇄ TKU'])
  })

  it('+ Exception for… adds an exception that follows the route, and offers its pair no more', async () => {
    const wrapper = editor({ ...DEFAULT_ROUTE, from: ['AMS', 'CPH'] })
    await addException(wrapper, 'CPH-TKU')

    expect(wrapper.findAll('[data-testid="exception-name"]').map(name => name.text())).toEqual(['AMS ⇄ HEL', 'CPH ⇄ TKU'])
    expect(offered(wrapper)).toEqual(['+ Exception for…', 'AMS ⇄ TKU', 'CPH ⇄ HEL'])
    expect((field(wrapper, 'add-exception').element as HTMLSelectElement).value).toBe('')
    expect((await save(wrapper))?.exceptions).toEqual([...DEFAULT_ROUTE.exceptions, { pair: ['CPH', 'TKU'], conditions: {} }])
  })

  it('a removed exception can be added again', async () => {
    const wrapper = editor()
    await addException(wrapper, 'AMS-TKU')
    await exception(wrapper, 'AMS-TKU').find('[data-testid="exception-remove"]').trigger('click')
    await addException(wrapper, 'AMS-TKU')

    expect(exception(wrapper, 'AMS-TKU').exists()).toBe(true)
  })

  it('+ Exception for… is gone once every pair has an exception', async () => {
    const wrapper = editor()
    await addException(wrapper, 'AMS-TKU')

    expect(field(wrapper, 'add-exception').exists()).toBe(false)
  })

  it('saves what is filled in an exception', async () => {
    const wrapper = editor()
    await addException(wrapper, 'AMS-TKU')
    const tku = exception(wrapper, 'AMS-TKU')
    await tku.find('[data-testid="exception-max-connection"]').setValue('90')
    await tku.find('[data-testid="exception-ab-arrive-by"]').setValue('20:00')
    await tku.find('[data-testid="exception-ba-leave-from"]').setValue('07:30')

    expect((await save(wrapper))?.exceptions).toEqual([
      ...DEFAULT_ROUTE.exceptions,
      { pair: ['AMS', 'TKU'], conditions: { maxConnectionMinutes: 90, ab: { arriveBy: '20:00' }, ba: { leaveFrom: '07:30' } } },
    ])
  })

  it('an empty field in an exception is left out of the saved route', async () => {
    const wrapper = editor()
    const hel = exception(wrapper, 'AMS-HEL')
    await hel.find('[data-testid="exception-ab-arrive-by"]').setValue('')
    await addException(wrapper, 'AMS-TKU')
    const tku = exception(wrapper, 'AMS-TKU')
    await tku.find('[data-testid="exception-max-connection"]').setValue('90')
    await tku.find('[data-testid="exception-max-connection"]').setValue('')

    expect((await save(wrapper))?.exceptions).toEqual([
      { pair: ['AMS', 'HEL'], conditions: { maxStops: 0, ba: { leaveFrom: '12:00' } } },
      { pair: ['AMS', 'TKU'], conditions: {} },
    ])
  })

  it('Remove leaves the exception out of the saved route and offers its pair again', async () => {
    const wrapper = editor()
    await exception(wrapper, 'AMS-HEL').find('[data-testid="exception-remove"]').trigger('click')

    expect(exception(wrapper, 'AMS-HEL').exists()).toBe(false)
    expect(offered(wrapper)).toEqual(['+ Exception for…', 'AMS ⇄ HEL', 'AMS ⇄ TKU'])
    expect((await save(wrapper))?.exceptions).toEqual([])
  })

  it('an exception the route cannot use gives the backend\'s reason, naming the exception, and cannot be saved', async () => {
    const wrapper = editor()
    await addException(wrapper, 'AMS-TKU')
    await exception(wrapper, 'AMS-TKU').find('[data-testid="exception-max-connection"]').setValue('721')

    expect(field(wrapper, 'editor-error').text()).toBe('In the exception for AMS→TKU: "maxConnectionMinutes" must be 1 to 720.')
    expect(disabled(wrapper, 'save-route')).toBe(true)

    const minutes = exception(wrapper, 'AMS-TKU').find('[data-testid="exception-max-connection"]')
    Object.defineProperty(minutes.element, 'validity', { value: { badInput: true } })
    await minutes.setValue('')

    // NaN is written as null, which an exception refuses with this reason.
    expect(field(wrapper, 'editor-error').text())
      .toBe('In the exception for AMS→TKU: "maxConnectionMinutes" cannot be null: leave it out to use the route\'s.')
    expect(disabled(wrapper, 'save-route')).toBe(true)
  })

  it('an exception follows the route\'s conditions as they are edited', async () => {
    const wrapper = editor()
    await field(wrapper, 'airline-KL').setValue(false)

    expect(exception(wrapper, 'AMS-HEL').find('[data-testid="exception-airlines"] option').text()).toBe('As the route (Finnair, SAS)')
  })

  it('an exception set to allow a connection keeps the route\'s connection fields under Direct only', async () => {
    const wrapper = editor()
    await field(wrapper, 'direct-only').setValue(true)

    expect(field(wrapper, 'max-connection').exists()).toBe(false)

    await exception(wrapper, 'AMS-HEL').find('[data-testid="exception-stops"]').setValue('1')

    expect(field(wrapper, 'connection-used-by').text()).toBe('Used by the exception for AMS ⇄ HEL, which allows a connection.')
  })

  it('an exception whose pair left the route has no editor, and comes back with its edits', async () => {
    const wrapper = editor()
    await exception(wrapper, 'AMS-HEL').find('[data-testid="exception-ab-arrive-by"]').setValue('20:00')
    await field(wrapper, 'to-HEL').setValue(false)

    expect(exception(wrapper, 'AMS-HEL').exists()).toBe(false)
    expect(field(wrapper, 'dropped-exception').exists()).toBe(true)

    await field(wrapper, 'to-HEL').setValue(true)

    expect((await save(wrapper))?.exceptions).toEqual([
      { pair: ['AMS', 'HEL'], conditions: { maxStops: 0, ab: { arriveBy: '20:00' }, ba: { leaveFrom: '12:00' } } },
    ])
  })
})

describe('RouteEditor — cost and buttons', () => {
  it('the cost line follows the airports', async () => {
    const wrapper = editor()
    expect(field(wrapper, 'editor-cost').text())
      .toBe('One search: 2 flight-data calls per leg (1 origin × 2 destinations), 4 for outbound and return.')

    await field(wrapper, 'from-CPH').setValue(true)
    expect(field(wrapper, 'editor-cost').text())
      .toBe('One search: 4 flight-data calls per leg (2 origins × 2 destinations), 8 for outbound and return.')

    await field(wrapper, 'to-TKU').setValue(false)
    await field(wrapper, 'from-CPH').setValue(false)
    expect(field(wrapper, 'editor-cost').text())
      .toBe('One search: 1 flight-data call per leg (1 origin × 1 destination), 2 for outbound and return.')
  })

  it('Save emits the route once', async () => {
    const wrapper = editor()

    expect(await save(wrapper)).toEqual(DEFAULT_ROUTE)
    expect(wrapper.emitted('save')).toHaveLength(1)
  })

  it('Cancel emits no route', async () => {
    const wrapper = editor()
    await field(wrapper, 'airline-KL').setValue(false)
    await field(wrapper, 'cancel-edit').trigger('click')

    expect(wrapper.emitted('cancel')).toHaveLength(1)
    expect(wrapper.emitted('save')).toBeUndefined()
  })

  it('editing does not change the route it was given', async () => {
    const route: Route = JSON.parse(JSON.stringify(DEFAULT_ROUTE)) as Route
    const wrapper = editor(route)
    await field(wrapper, 'from-CPH').setValue(true)
    await field(wrapper, 'airline-KL').setValue(false)
    await field(wrapper, 'via-HEL').setValue(true)
    await field(wrapper, 'ab-leave-from').setValue('06:30')

    expect(route).toEqual(DEFAULT_ROUTE)
  })
})
