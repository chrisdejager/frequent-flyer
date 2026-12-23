import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiError, failureOf, fetchBookingLink, search } from '../api'
import { NOT_UNDERSTOOD } from '../parseAnswer'
import { DEFAULT_ROUTE, serializeRoute } from '../route'
import { makeOption, makeResult } from './fixtures'

afterEach(() => {
  vi.unstubAllGlobals()
})

function serverAnswers(body: string, status = 200, headers: Record<string, string> = {}): void {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(body, { status, headers })))
}

/** What the API threw, so a test can read more than its message. */
async function thrownBy(promise: Promise<unknown>): Promise<unknown> {
  return promise.then(
    () => { throw new Error('expected a rejection') },
    (error: unknown) => error,
  )
}

describe('search', () => {
  it('asks for one leg of the route: date, direction, the route as it is serialized, traveller', async () => {
    const fetch = vi.fn(async (_url: string) => new Response(JSON.stringify(makeResult([]))))
    vi.stubGlobal('fetch', fetch)

    await search('2026-10-29', 'ba', DEFAULT_ROUTE, 'default')

    const url = new URL(fetch.mock.calls[0]?.[0] ?? '', 'http://localhost')
    expect(url.pathname).toBe('/api/search')
    expect(Object.fromEntries(url.searchParams)).toEqual({
      date: '2026-10-29',
      direction: 'ba',
      route: serializeRoute(DEFAULT_ROUTE),
      traveller: 'default',
    })
  })

  it('returns the answer when the app can read it', async () => {
    const answer = makeResult([makeOption('KLM', 25000)])
    serverAnswers(JSON.stringify(answer))

    await expect(search('2026-10-29', 'ab', DEFAULT_ROUTE, 'default')).resolves.toEqual(answer)
  })

  it('turns the server error message into the thrown error, so the column shows the cause', async () => {
    const message = 'Flight search is not configured: IGNAV_API_KEY is empty.'
    serverAnswers(JSON.stringify({ error: message }), 503)

    await expect(search('2026-10-29', 'ab', DEFAULT_ROUTE, 'default')).rejects.toThrow(message)
  })

  it('names the status when an error answer has no message', async () => {
    serverAnswers('<html>Bad gateway</html>', 502)

    await expect(search('2026-10-29', 'ab', DEFAULT_ROUTE, 'default')).rejects.toThrow('Search failed (502)')
  })

  it('a 200 with an answer the app cannot read throws the not-understood message', async () => {
    serverAnswers(JSON.stringify({ ...makeResult([]), options: [{ ...makeOption('KLM', 25000), stops: 1.5 }] }))

    await expect(search('2026-10-29', 'ab', DEFAULT_ROUTE, 'default')).rejects.toThrow(NOT_UNDERSTOOD)
  })

  it('a 200 that is not JSON throws the not-understood message', async () => {
    serverAnswers('<html>Maintenance</html>')

    await expect(search('2026-10-29', 'ab', DEFAULT_ROUTE, 'default')).rejects.toThrow(NOT_UNDERSTOOD)
  })
})

describe('fetchBookingLink', () => {
  it('returns the answer when the app can read it', async () => {
    serverAnswers(JSON.stringify({ status: 'no_direct_link' }))

    await expect(fetchBookingLink('0ea5aa41342f00000056346ef96d746d')).resolves.toEqual({ status: 'no_direct_link' })
  })

  it('turns the server error message into the thrown error, so the tab shows the cause', async () => {
    serverAnswers(JSON.stringify({ error: 'The booking link could not be retrieved.' }), 502)

    await expect(fetchBookingLink('0ea5aa41342f00000056346ef96d746d')).rejects.toThrow(
      'The booking link could not be retrieved.',
    )
  })

  it('names the status when an error answer has no message', async () => {
    serverAnswers('{}', 500)

    await expect(fetchBookingLink('0ea5aa41342f00000056346ef96d746d')).rejects.toThrow(
      'Failed to fetch booking link (500)',
    )
  })

  it('a 200 with an answer the app cannot read throws the not-understood message', async () => {
    serverAnswers(JSON.stringify({ status: 'found' }))

    await expect(fetchBookingLink('0ea5aa41342f00000056346ef96d746d')).rejects.toThrow(NOT_UNDERSTOOD)
  })

  it('a 200 that is not JSON throws the not-understood message', async () => {
    serverAnswers('')

    await expect(fetchBookingLink('0ea5aa41342f00000056346ef96d746d')).rejects.toThrow(NOT_UNDERSTOOD)
  })
})

describe('the request id of a failure', () => {
  const ref = '0ea5aa41342f00000056346ef96d746d'

  // The server's error form: {"error", "requestId"} (ApiErrorTest, Http/RequestIdTest).
  it('an error answer throws ApiError with its message and the X-Request-Id header', async () => {
    serverAnswers(
      JSON.stringify({ error: 'The booking link could not be retrieved.', requestId: '9b3f6e02d1c84a55' }),
      502,
      { 'X-Request-Id': '9b3f6e02d1c84a55' },
    )

    const error = await thrownBy(fetchBookingLink(ref))

    expect(error).toBeInstanceOf(ApiError)
    expect(error).toMatchObject({
      message: 'The booking link could not be retrieved.',
      requestId: '9b3f6e02d1c84a55',
    })
  })

  it.each([
    [400, 'Provide a valid date as YYYY-MM-DD.'],
    [503, 'The flight source is unavailable.'],
    [404, 'Not Found'],
    [500, 'Something went wrong on our side.'],
  ])('a %i in the error form shows the server\'s message', async (status, message) => {
    serverAnswers(JSON.stringify({ error: message, requestId: '7e2b9c4d1a0f3e58' }), status, {
      'X-Request-Id': '7e2b9c4d1a0f3e58',
    })

    await expect(thrownBy(search('2026-10-29', 'ab', DEFAULT_ROUTE, 'default'))).resolves.toMatchObject({
      message,
      requestId: '7e2b9c4d1a0f3e58',
    })
  })

  it('an error answer without a message names the status and keeps the id', async () => {
    serverAnswers('<html>Bad gateway</html>', 502, { 'X-Request-Id': 'c0a8e1f4b29d4e7a' })

    await expect(thrownBy(search('2026-10-29', 'ab', DEFAULT_ROUTE, 'default'))).resolves.toMatchObject({
      message: 'Search failed (502)',
      requestId: 'c0a8e1f4b29d4e7a',
    })
  })

  it('an answer it cannot parse throws NOT_UNDERSTOOD with the header\'s id', async () => {
    serverAnswers('<html>Maintenance</html>', 200, { 'X-Request-Id': '5d17a0c39e8b4f21' })

    const error = await thrownBy(search('2026-10-29', 'ab', DEFAULT_ROUTE, 'default'))

    expect(error).toBeInstanceOf(ApiError)
    expect(error).toMatchObject({ message: NOT_UNDERSTOOD, requestId: '5d17a0c39e8b4f21' })
  })

  it('an answer without the header gives requestId null', async () => {
    serverAnswers(JSON.stringify({ error: 'Invalid or missing ref.' }), 400)

    await expect(thrownBy(fetchBookingLink(ref))).resolves.toMatchObject({ requestId: null })
  })

  it('failureOf keeps an ApiError\'s id and gives null for any other error', () => {
    expect(failureOf(new ApiError('The flight source is unavailable.', 'c0a8e1f4b29d4e7a'))).toEqual({
      message: 'The flight source is unavailable.',
      requestId: 'c0a8e1f4b29d4e7a',
    })
    expect(failureOf(new TypeError('Failed to fetch'))).toEqual({ message: 'Failed to fetch', requestId: null })
    expect(failureOf('a thrown string')).toEqual({ message: 'a thrown string', requestId: null })
  })
})
