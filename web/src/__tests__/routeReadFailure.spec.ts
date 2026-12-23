import { describe, expect, it, vi } from 'vitest'

// The reader failing in a way it was not written for (the engine giving up on
// an enormous text): parseRoute still answers with the backend's reason.
vi.mock('../json', async importOriginal => ({
  ...await importOriginal<typeof import('../json')>(),
  readJson: () => { throw new RangeError('Maximum call stack size exceeded') },
}))

import { parseRoute, RouteError } from '../route'
import { openRoute } from '../routeState'

describe('parseRoute — when reading the text fails', () => {
  it('any error from reading is the backend\'s "not valid JSON", as a RouteError', () => {
    expect(() => parseRoute('{}')).toThrow(new RouteError('The route is not valid JSON.'))
  })

  it('so a link still opens the app, with that message', () => {
    const opened = openRoute('?route=%7B%7D', { getItem: () => null, setItem: () => {} })

    expect(opened.message).toBe('The route is not valid JSON.')
  })
})
