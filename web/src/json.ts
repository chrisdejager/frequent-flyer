// JSON read as the backend's json_decode() reads it, so parseRoute() can give
// the same reason as the backend's RouteParser for the same text. JSON.parse()
// alone cannot: it reads 1.0 as 1, where PHP reads a float; it accepts an
// unpaired surrogate escape, a key starting with "\u0000" and any depth, which
// PHP refuses as invalid JSON. Checked by contracts/route-examples.json.

/** A number PHP decodes as a float: with a decimal point or exponent, or beyond a 64-bit integer. */
export class JsonFloat {
  constructor(readonly value: number) {}
}

/** Objects as Maps: the keys in the text's order (as PHP keeps them), any key a key. */
export type JsonValue = null | boolean | number | string | JsonFloat | JsonValue[] | JsonObject
export interface JsonObject extends Map<string, JsonValue> {}

export class InvalidJson extends Error {}

/** json_decode()'s default depth is 512: 512 nested arrays or objects are refused, 511 are read. */
const MAX_DEPTH = 511
const INT64_MAX = '9223372036854775807'
const INT64_MIN = '9223372036854775808' // without its minus sign

const SPACE = /[ \t\n\r]*/y
const SCALAR = /-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?|true|false|null/y
const UNPAIRED_SURROGATE = /[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]/

/** @throws InvalidJson where json_decode() fails */
export function readJson(text: string): JsonValue {
  try {
    JSON.parse(text)
  } catch {
    throw new InvalidJson()
  }

  // Valid JSON from here on: the reader only needs to find its tokens.
  return new Reader(text).value(0)
}

class Reader {
  private at = 0

  constructor(private readonly text: string) {}

  value(depth: number): JsonValue {
    this.skipSpace()
    const first = this.text[this.at]

    if (first === '{' || first === '[') {
      if (depth === MAX_DEPTH) {
        throw new InvalidJson()
      }

      return first === '{' ? this.object(depth + 1) : this.array(depth + 1)
    }

    return first === '"' ? this.string() : this.scalar()
  }

  private object(depth: number): JsonObject {
    const object: JsonObject = new Map()
    this.at++

    while (this.next('}')) {
      const key = this.string()

      if (key.startsWith('\u0000')) {
        throw new InvalidJson()
      }

      this.skipSpace()
      this.at++ // ':'
      object.set(key, this.value(depth))
    }

    return object
  }

  private array(depth: number): JsonValue[] {
    const array: JsonValue[] = []
    this.at++

    while (this.next(']')) {
      array.push(this.value(depth))
    }

    return array
  }

  /** Past a ',' if there is one; false (and past the end) at `end`. */
  private next(end: string): boolean {
    this.skipSpace()

    if (this.text[this.at] === ',') {
      this.at++
      this.skipSpace()
    }

    if (this.text[this.at] === end) {
      this.at++

      return false
    }

    return true
  }

  private string(): string {
    this.skipSpace()
    const value = JSON.parse(this.stringToken()) as string

    if (UNPAIRED_SURROGATE.test(value)) {
      throw new InvalidJson()
    }

    return value
  }

  private scalar(): JsonValue {
    const token = this.token(SCALAR)

    if (token === 'true' || token === 'false' || token === 'null') {
      return JSON.parse(token) as boolean | null
    }

    return isPhpFloat(token) ? new JsonFloat(Number(token)) : Number(token)
  }

  /**
   * The string from its opening quote to its closing one. A loop, not a
   * regular expression: one that matches escapes overflows its stack on a
   * string of millions of them.
   */
  private stringToken(): string {
    const start = this.at
    let end = start + 1

    while (this.text[end] !== '"') {
      end += this.text[end] === '\\' ? 2 : 1
    }

    this.at = end + 1

    return this.text.slice(start, this.at)
  }

  private token(pattern: RegExp): string {
    pattern.lastIndex = this.at
    const token = pattern.exec(this.text)?.[0] ?? ''
    this.at += token.length

    return token
  }

  private skipSpace(): void {
    this.token(SPACE)
  }
}

function isPhpFloat(token: string): boolean {
  if (/[.eE]/.test(token)) {
    return true
  }

  const digits = token.replace('-', '')
  const limit = token.startsWith('-') ? INT64_MIN : INT64_MAX

  // JSON writes no leading zeros, so at equal length text order is number order.
  return digits.length > limit.length || (digits.length === limit.length && digits > limit)
}
