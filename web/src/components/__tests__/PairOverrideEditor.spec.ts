import { describe, expect, it } from 'vitest'
import { mount, type VueWrapper } from '@vue/test-utils'
import PairOverrideEditor from '../PairOverrideEditor.vue'
import { DEFAULT_ROUTE, type Conditions, type PairOverride } from '../../route'

const GENERAL = DEFAULT_ROUTE.conditions
const HEL = DEFAULT_ROUTE.exceptions[0] as PairOverride
const TKU: PairOverride = { pair: ['AMS', 'TKU'], conditions: {} }

const editor = (override: PairOverride = HEL, general: Conditions = GENERAL) =>
  mount(PairOverrideEditor, { props: { override, general } })

type Editor = VueWrapper<InstanceType<typeof PairOverrideEditor>>

const field = (wrapper: Editor, testId: string) => wrapper.find(`[data-testid="${testId}"]`)

const value = (wrapper: Editor, testId: string) => (field(wrapper, testId).element as HTMLInputElement).value

const checked = (wrapper: Editor, testId: string) => (field(wrapper, testId).element as HTMLInputElement).checked

const options = (wrapper: Editor, testId: string) => field(wrapper, testId).findAll('option').map(option => option.text())

/** The exception as last emitted. */
const changed = (wrapper: Editor) => wrapper.emitted<[PairOverride]>('change')?.at(-1)?.[0]

const TIMES = ['ab-leave-from', 'ab-arrive-by', 'ba-leave-from', 'ba-arrive-by']

describe('PairOverrideEditor — opening', () => {
  it('names the pair and shows what the exception sets; the rest is as the route', () => {
    const wrapper = editor()

    expect(field(wrapper, 'exception-name').text()).toBe('AMS ⇄ HEL')
    expect(value(wrapper, 'exception-stops')).toBe('0')
    expect(value(wrapper, 'exception-airlines')).toBe('as-route')
    expect(TIMES.map(time => value(wrapper, `exception-${time}`))).toEqual(['', '21:00', '12:00', ''])
    expect(TIMES.map(time => field(wrapper, `exception-${time}-none`).exists())).toEqual([false, false, false, false])
  })

  it('names each direction of the pair by its airports', () => {
    const wrapper = editor()

    expect(field(wrapper, 'exception-ab-label').text()).toBe('AMS → HEL')
    expect(field(wrapper, 'exception-ba-label').text()).toBe('HEL → AMS')
  })

  it('says what the route has in each "as the route" choice', () => {
    const wrapper = editor(TKU)

    expect(options(wrapper, 'exception-stops')).toEqual(['As the route (at most 1 connection)', 'Direct only', 'At most 1 connection'])
    expect(options(wrapper, 'exception-airlines')).toEqual(['As the route (Finnair, SAS, KLM)', 'Choose…'])
    expect(options(wrapper, 'exception-via')).toEqual(['As the route (ARN, CPH)', 'Choose…'])
    expect(field(wrapper, 'exception-max-connection').attributes('placeholder')).toBe('As the route (120)')
    expect(options(editor(TKU, { ...GENERAL, maxStops: 0, connectVia: [] }), 'exception-stops')[0]).toBe('As the route (direct only)')
    expect(options(editor(TKU, { ...GENERAL, connectVia: [] }), 'exception-via')[0]).toBe('As the route (any airport)')
  })

  it('shows the exception\'s own airlines, connection and connect via', () => {
    const wrapper = editor({ pair: ['AMS', 'TKU'], conditions: { airlines: ['KL'], maxStops: 1, maxConnectionMinutes: 45, connectVia: ['HEL'] } })

    expect(value(wrapper, 'exception-airlines')).toBe('choose')
    expect(['AY', 'SK', 'KL'].filter(code => checked(wrapper, `exception-airline-${code}`))).toEqual(['KL'])
    expect(value(wrapper, 'exception-stops')).toBe('1')
    expect(value(wrapper, 'exception-max-connection')).toBe('45')
    expect(value(wrapper, 'exception-via')).toBe('choose')
    expect(['AMS', 'HEL', 'TKU', 'ARN', 'CPH'].filter(code => checked(wrapper, `exception-via-${code}`))).toEqual(['HEL'])
  })

  it('a time without a limit is ticked as No limit, its field disabled', () => {
    const wrapper = editor({ pair: ['AMS', 'TKU'], conditions: { ab: { leaveFrom: null } } })

    expect(checked(wrapper, 'exception-ab-leave-from-none')).toBe(true)
    expect(field(wrapper, 'exception-ab-leave-from').attributes('disabled')).toBeDefined()
    expect(field(wrapper, 'exception-ab-arrive-by').attributes('disabled')).toBeUndefined()
  })

  it('offers No limit only for a time opened without a limit (Gate 2: the editor writes values)', () => {
    const wrapper = editor({ pair: ['AMS', 'TKU'], conditions: { ab: { leaveFrom: null } } })

    expect(TIMES.map(time => field(wrapper, `exception-${time}-none`).exists())).toEqual([true, false, false, false])
  })

  it('hides the airline chips until Choose…, and the connect via chips likewise', () => {
    const wrapper = editor(TKU)

    expect(field(wrapper, 'exception-airline-AY').exists()).toBe(false)
    expect(field(wrapper, 'exception-via-ARN').exists()).toBe(false)
  })
})

describe('PairOverrideEditor — connections', () => {
  it('direct only hides longest connection and connect via, and says why', () => {
    const wrapper = editor()

    expect(field(wrapper, 'exception-max-connection').exists()).toBe(false)
    expect(field(wrapper, 'exception-via').exists()).toBe(false)
    expect(field(wrapper, 'exception-direct-hint').text()).toBe('With "Direct only", longest connection and connect via do not apply.')
  })

  it('as the route follows the route: hidden while the route is direct only, shown when it allows a connection', () => {
    expect(field(editor(TKU, { ...GENERAL, maxStops: 0 }), 'exception-max-connection').exists()).toBe(false)
    expect(field(editor(TKU), 'exception-max-connection').exists()).toBe(true)
    expect(field(editor(TKU), 'exception-direct-hint').exists()).toBe(false)
  })

  it('allowing a connection shows the fields, even on a direct only route', async () => {
    const wrapper = editor(TKU, { ...GENERAL, maxStops: 0 })
    await field(wrapper, 'exception-stops').setValue('1')

    expect(field(wrapper, 'exception-max-connection').exists()).toBe(true)
    expect(changed(wrapper)).toEqual({ pair: ['AMS', 'TKU'], conditions: { maxStops: 1 } })
  })

  it('as the route leaves connections out again', async () => {
    const wrapper = editor()
    await field(wrapper, 'exception-stops').setValue('')

    expect(changed(wrapper)).toEqual({ pair: ['AMS', 'HEL'], conditions: { ab: { arriveBy: '21:00' }, ba: { leaveFrom: '12:00' } } })
  })

  it('saves a longest connection; an empty field is left out', async () => {
    const wrapper = editor(TKU)
    await field(wrapper, 'exception-max-connection').setValue('90')

    expect(changed(wrapper)).toEqual({ pair: ['AMS', 'TKU'], conditions: { maxConnectionMinutes: 90 } })

    await field(wrapper, 'exception-max-connection').setValue('')

    expect(changed(wrapper)).toEqual({ pair: ['AMS', 'TKU'], conditions: {} })
  })

  it('a longest connection that is no number is passed on as NaN, for the route check to name, as in the route editor', async () => {
    const wrapper = editor(TKU)
    const minutes = field(wrapper, 'exception-max-connection')
    // A browser reads 'abc' in a number field as '', with validity.badInput set.
    Object.defineProperty(minutes.element, 'validity', { value: { badInput: true }, configurable: true })
    await minutes.setValue('')

    expect(changed(wrapper)?.conditions.maxConnectionMinutes).toBeNaN()

    Object.defineProperty(minutes.element, 'validity', { value: { badInput: false }, configurable: true })
    await minutes.setValue('')

    expect(changed(wrapper)?.conditions).toEqual({})
  })

  it('a longest connection out of range is passed on as typed, for the route check to name', async () => {
    const wrapper = editor(TKU)
    await field(wrapper, 'exception-max-connection').setValue('721')

    expect(changed(wrapper)?.conditions).toEqual({ maxConnectionMinutes: 721 })
  })

  it('Choose… for connect via starts from the route\'s airports; none chosen is any airport', async () => {
    const wrapper = editor(TKU)
    await field(wrapper, 'exception-via').setValue('choose')

    expect(['AMS', 'HEL', 'TKU', 'ARN', 'CPH'].filter(code => checked(wrapper, `exception-via-${code}`))).toEqual(['ARN', 'CPH'])
    expect(changed(wrapper)?.conditions).toEqual({ connectVia: ['ARN', 'CPH'] })

    await field(wrapper, 'exception-via-ARN').setValue(false)
    await field(wrapper, 'exception-via-CPH').setValue(false)

    expect(changed(wrapper)?.conditions).toEqual({ connectVia: [] })

    await field(wrapper, 'exception-via').setValue('as-route')

    expect(changed(wrapper)?.conditions).toEqual({})
  })

  it('hidden connection fields keep what the exception was opened with', async () => {
    const wrapper = editor({ pair: ['AMS', 'TKU'], conditions: { maxStops: 1, maxConnectionMinutes: 45 } })
    await field(wrapper, 'exception-max-connection').setValue('90')
    await field(wrapper, 'exception-stops').setValue('0')

    expect(changed(wrapper)?.conditions).toEqual({ maxStops: 0, maxConnectionMinutes: 45 })
  })

  it('a route that turns direct only hides the fields of an exception as the route, and keeps what it was opened with', async () => {
    const wrapper = editor({ pair: ['AMS', 'TKU'], conditions: {} })
    await field(wrapper, 'exception-max-connection').setValue('90')
    await wrapper.setProps({ general: { ...GENERAL, maxStops: 0 } })

    expect(field(wrapper, 'exception-max-connection').exists()).toBe(false)
    expect(changed(wrapper)?.conditions).toEqual({})
  })
})

describe('PairOverrideEditor — airlines', () => {
  it('Choose… starts from the route\'s airlines and saves the chosen ones in the known order', async () => {
    const wrapper = editor(TKU, { ...GENERAL, airlines: ['KL', 'SK'] })
    await field(wrapper, 'exception-airlines').setValue('choose')

    expect(['AY', 'SK', 'KL'].filter(code => checked(wrapper, `exception-airline-${code}`))).toEqual(['SK', 'KL'])
    expect(changed(wrapper)?.conditions).toEqual({ airlines: ['KL', 'SK'] })

    await field(wrapper, 'exception-airline-SK').setValue(false)
    await field(wrapper, 'exception-airline-AY').setValue(true)

    expect(changed(wrapper)?.conditions).toEqual({ airlines: ['KL', 'AY'] })
  })

  it('names the airlines', async () => {
    const wrapper = editor(TKU)
    await field(wrapper, 'exception-airlines').setValue('choose')

    expect(wrapper.findAll('[data-testid="exception-airline-chips"] label').map(label => label.text())).toEqual(['Finnair', 'SAS', 'KLM'])
  })

  it('as the route leaves the airlines out', async () => {
    const wrapper = editor({ pair: ['AMS', 'TKU'], conditions: { airlines: ['AY'] } })
    await field(wrapper, 'exception-airlines').setValue('as-route')

    expect(changed(wrapper)?.conditions).toEqual({})
  })
})

describe('PairOverrideEditor — times', () => {
  it('saves a time per direction; an empty field is left out', async () => {
    const wrapper = editor(TKU)
    await field(wrapper, 'exception-ab-arrive-by').setValue('20:00')
    await field(wrapper, 'exception-ba-leave-from').setValue('07:30')

    expect(changed(wrapper)?.conditions).toEqual({ ab: { arriveBy: '20:00' }, ba: { leaveFrom: '07:30' } })

    await field(wrapper, 'exception-ab-arrive-by').setValue('')

    expect(changed(wrapper)?.conditions).toEqual({ ba: { leaveFrom: '07:30' } })
  })

  it('unticking No limit leaves an empty field, as the route; a typed time is saved, and ticking again is no limit', async () => {
    const wrapper = editor({ pair: ['AMS', 'TKU'], conditions: { ab: { arriveBy: null } } })
    await field(wrapper, 'exception-ab-arrive-by-none').setValue(false)

    expect(value(wrapper, 'exception-ab-arrive-by')).toBe('')
    expect(field(wrapper, 'exception-ab-arrive-by').attributes('disabled')).toBeUndefined()
    expect(changed(wrapper)?.conditions).toEqual({})

    await field(wrapper, 'exception-ab-arrive-by').setValue('20:00')

    expect(changed(wrapper)?.conditions).toEqual({ ab: { arriveBy: '20:00' } })

    await field(wrapper, 'exception-ab-arrive-by-none').setValue(true)

    expect(changed(wrapper)?.conditions).toEqual({ ab: { arriveBy: null } })
    expect(field(wrapper, 'exception-ab-arrive-by').attributes('disabled')).toBeDefined()
  })

  it('keeps leave and arrive in the format\'s order', async () => {
    const wrapper = editor({ pair: ['AMS', 'TKU'], conditions: { ba: { leaveFrom: null } } })
    await field(wrapper, 'exception-ba-arrive-by').setValue('23:00')

    expect(JSON.stringify(changed(wrapper)?.conditions)).toBe('{"ba":{"leaveFrom":null,"arriveBy":"23:00"}}')
  })
})

describe('PairOverrideEditor — remove and the given exception', () => {
  it('Remove emits remove and names the exception it removes', async () => {
    const wrapper = editor()
    const remove = field(wrapper, 'exception-remove')

    expect(remove.text()).toBe('Remove')
    expect(remove.attributes('aria-label')).toBe('Remove the exception for AMS ⇄ HEL')

    await remove.trigger('click')

    expect(wrapper.emitted('remove')).toHaveLength(1)
  })

  it('emits nothing until something is changed', async () => {
    const wrapper = editor()
    await wrapper.setProps({ general: { ...GENERAL, airlines: ['AY'] } })

    expect(wrapper.emitted('change')).toBeUndefined()
  })

  it('emits nothing more when only the route\'s conditions change around it', async () => {
    const wrapper = editor(TKU)
    await field(wrapper, 'exception-via').setValue('choose')
    await wrapper.setProps({ general: { ...GENERAL, airlines: ['AY'] } })

    expect(wrapper.emitted('change')).toHaveLength(1)
  })

  it('keeps the conditions in the format\'s order', async () => {
    const wrapper = editor()
    await field(wrapper, 'exception-airlines').setValue('choose')

    expect(JSON.stringify(changed(wrapper)?.conditions))
      .toBe('{"airlines":["AY","SK","KL"],"maxStops":0,"ab":{"arriveBy":"21:00"},"ba":{"leaveFrom":"12:00"}}')
  })

  it('does not change the exception it was given', async () => {
    const given = JSON.parse(JSON.stringify(HEL)) as PairOverride
    const wrapper = editor(given)
    await field(wrapper, 'exception-stops').setValue('1')
    await field(wrapper, 'exception-ab-arrive-by').setValue('')
    await field(wrapper, 'exception-ba-leave-from').setValue('')

    expect(given).toEqual(HEL)
  })
})
