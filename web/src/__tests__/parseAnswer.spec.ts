import { describe, expect, it } from 'vitest'
import { NOT_UNDERSTOOD, errorMessageIn, parseBookingLinkResult, parseSearchResult } from '../parseAnswer'
import { makeOption, makeResult } from './fixtures'

const MISSING = Symbol('missing')

/** A body as the server could send it: the fixture with one field changed or left out. */
function withField(body: object, field: string, value: unknown): Record<string, unknown> {
  const changed: Record<string, unknown> = { ...body }
  if (value === MISSING) {
    delete changed[field]
  } else {
    changed[field] = value
  }
  return changed
}

function answerWithOption(option: Record<string, unknown>): unknown {
  return { ...makeResult([]), options: [option] }
}

describe('parseSearchResult', () => {
  it('parses a real search answer', () => {
    const answer = makeResult([makeOption('KLM', 25000), makeOption('Finnair', 31000, { basePrice: 30000 })])

    expect(parseSearchResult(JSON.parse(JSON.stringify(answer)))).toEqual(answer)
  })

  it('keeps only the fields the app knows', () => {
    const answer = makeResult([makeOption('KLM', 25000)])
    const body = { ...answer, extra: 1, options: [{ ...answer.options[0], extra: 2 }] }

    expect(parseSearchResult(body)).toEqual(answer)
  })

  it('understands an option without a pattern', () => {
    // The API no longer sends the demo route's shapes (Gate 2, decision 8).
    const option = makeOption('KLM', 25000)

    expect('pattern' in option).toBe(false)
    expect(parseSearchResult(answerWithOption({ ...option }))).toEqual(makeResult([option]))
  })

  it.each([
    ['carrier', MISSING],
    ['carrier', 42],
    ['carrierLabel', MISSING],
    ['carrierLabel', null],
    ['origin', MISSING],
    ['origin', 1],
    ['destination', MISSING],
    ['destination', []],
    ['departAt', 'soon'],
    ['departAt', MISSING],
    ['departAt', 1793001600000],
    ['arriveAt', 'soon'],
    ['arriveAt', MISSING],
    ['stops', 1.5],
    ['stops', '1'],
    ['stops', MISSING],
    ['via', 1],
    ['via', MISSING],
    ['connectionMinutes', 60.5],
    ['connectionMinutes', '60'],
    ['connectionMinutes', MISSING],
    ['flightNumbers', 'XX1'],
    ['flightNumbers', [1]],
    ['flightNumbers', MISSING],
    ['cost', MISSING],
    ['cost', null],
    ['cost', 'cheap'],
    ['bookingRef', 1],
    ['bookingRef', MISSING],
    ['observedAt', 'soon'],
    ['observedAt', MISSING],
  ])('refuses an option whose %s is %o', (field, value) => {
    const option = withField(makeOption('KLM', 25000), field, value)

    expect(() => parseSearchResult(answerWithOption(option))).toThrow(NOT_UNDERSTOOD)
  })

  it.each([
    ['basePrice', 1.5],
    ['basePrice', MISSING],
    ['total', '25000'],
    ['total', MISSING],
    ['totalFormatted', 25000],
    ['totalFormatted', MISSING],
  ])('refuses an option whose cost.%s is %o', (field, value) => {
    const option = makeOption('KLM', 25000)
    const changed = { ...option, cost: withField(option.cost, field, value) }

    expect(() => parseSearchResult(answerWithOption(changed))).toThrow(NOT_UNDERSTOOD)
  })

  it.each([
    ['traveller', MISSING],
    ['traveller', 'default'],
    ['traveller', { name: 'Traveller' }],
    ['traveller', { id: 1, name: 'Traveller' }],
    ['traveller', { id: 'default' }],
    ['searchedAt', 'soon'],
    ['searchedAt', MISSING],
    ['options', {}],
    ['options', MISSING],
    ['options', [null]],
    ['options', ['KLM']],
  ])('refuses a search answer whose %s is %o', (field, value) => {
    const body = withField(makeResult([makeOption('KLM', 25000)]), field, value)

    expect(() => parseSearchResult(body)).toThrow(NOT_UNDERSTOOD)
  })

  it.each([[null], [[]], ['options'], [undefined]])('refuses %o as a search answer', body => {
    expect(() => parseSearchResult(body)).toThrow(NOT_UNDERSTOOD)
  })

  it('accepts null where the app allows it', () => {
    const option = { ...makeOption('KLM', 25000), via: null, connectionMinutes: null, bookingRef: null, observedAt: null }
    const answer = makeResult([option])

    expect(parseSearchResult(answer)).toEqual(answer)
  })
})

describe('parseBookingLinkResult', () => {
  it('parses both booking-link answers', () => {
    const found = { status: 'found', url: 'https://www.klm.com/book', provider: 'KLM' }

    expect(parseBookingLinkResult(found)).toEqual(found)
    expect(parseBookingLinkResult({ status: 'no_direct_link' })).toEqual({ status: 'no_direct_link' })
  })

  it('keeps only the fields the app knows', () => {
    expect(parseBookingLinkResult({ status: 'no_direct_link', url: 'https://example.com' })).toEqual({ status: 'no_direct_link' })
  })

  it.each([
    [{ status: 'maybe' }],
    [{}],
    [{ status: 1 }],
    [{ status: 'found', provider: 'KLM' }],
    [{ status: 'found', url: 1, provider: 'KLM' }],
    [{ status: 'found', url: 'https://www.klm.com/book' }],
    [{ status: 'found', url: 'https://www.klm.com/book', provider: null }],
    [null],
    [['found']],
  ])('refuses %o', body => {
    expect(() => parseBookingLinkResult(body)).toThrow(NOT_UNDERSTOOD)
  })
})

describe('errorMessageIn', () => {
  it('finds the error message in an error body', () => {
    expect(errorMessageIn({ error: 'That date does not exist. Pick a date as YYYY-MM-DD.' })).toBe(
      'That date does not exist. Pick a date as YYYY-MM-DD.',
    )
  })

  it.each([[{}], [{ error: 42 }], [{ error: '' }], [null], ['error'], [undefined]])(
    'returns null without one: %o',
    body => {
      expect(errorMessageIn(body)).toBeNull()
    },
  )
})
