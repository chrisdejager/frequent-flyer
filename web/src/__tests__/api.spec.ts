import { afterEach, describe, expect, it, vi } from 'vitest'
import { fetchBookingLink, search } from '../api'
import { NOT_UNDERSTOOD } from '../parseAnswer'
import { makeOption, makeResult } from './fixtures'

afterEach(() => {
  vi.unstubAllGlobals()
})

function serverAnswers(body: string, status = 200): void {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(body, { status })))
}

describe('search', () => {
  it('returns the answer when the app can read it', async () => {
    const answer = makeResult([makeOption('KLM', 25000)])
    serverAnswers(JSON.stringify(answer))

    await expect(search('2026-10-29', 'nl-fi', 'default')).resolves.toEqual(answer)
  })

  it('turns the server error message into the thrown error, so the column shows the cause', async () => {
    const message = 'Flight search is not configured: IGNAV_API_KEY is empty.'
    serverAnswers(JSON.stringify({ error: message }), 503)

    await expect(search('2026-10-29', 'nl-fi', 'default')).rejects.toThrow(message)
  })

  it('names the status when an error answer has no message', async () => {
    serverAnswers('<html>Bad gateway</html>', 502)

    await expect(search('2026-10-29', 'nl-fi', 'default')).rejects.toThrow('Search failed (502)')
  })

  it('a 200 with an answer the app cannot read throws the not-understood message', async () => {
    serverAnswers(JSON.stringify({ ...makeResult([]), options: [{ ...makeOption('KLM', 25000), stops: 1.5 }] }))

    await expect(search('2026-10-29', 'nl-fi', 'default')).rejects.toThrow(NOT_UNDERSTOOD)
  })

  it('a 200 that is not JSON throws the not-understood message', async () => {
    serverAnswers('<html>Maintenance</html>')

    await expect(search('2026-10-29', 'nl-fi', 'default')).rejects.toThrow(NOT_UNDERSTOOD)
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
