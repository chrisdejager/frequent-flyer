# Slice 3: PHPStan on the tests

Plan: `../04-slices.md`, slice 3.

## Steps

- [x] `api/tests/Support/JsonBodyTest.php` first (red: the class did not
  exist), then `api/tests/Support/JsonBody.php` as in Gate 3: `of(string|false)`,
  `get(string $path)` with dot paths, `count(string $path)`; every failure goes
  through `PHPUnit\Framework\Assert::fail()` with the path in the message
  — 2026-12-03
- [x] `api/phpstan.dist.neon`: paths `src` and `tests` — 2026-12-03
- [x] The 147 findings in `tests` fixed in the code (below) — 2026-12-03
- [x] `AGENTS.md` (*Way of working*), `docs/architecture.md` (*Quality gates*:
  text and diagram) — 2026-12-03

## Findings fixed

`tests` under the slice-2 config: 147 findings, the number the baseline
measured (`../../way-of-working/baseline.md`). Grouped by file; the count is
the number of findings.

| File | Identifiers | Fix |
|---|---|---|
| `Infrastructure/Http/SearchControllerTest.php` | 44 `offsetAccess.nonOffsetAccessible`, 14 `argument.type` | the body is read with `JsonBody` (`get('options.0.carrier')`, `count('options')`) instead of indexing the decoded `mixed`; `error` is checked with `assertIsString` before `assertStringContainsString`; the rejected-key test reads the sent `X-Api-Key` line through a private `firstHeaderLine()` that narrows MockHttpClient's `normalized_headers` with `is_array`/`is_string` |
| `Infrastructure/Source/IgnavFlightSourceTest.php` | 34 `offsetAccess.nonOffsetAccessible`, 4 `return.type`, 2 `offsetAccess.notFound`, 2 `cast.string`, 1 `argument.type`, 1 `method.nonObject`, 1 `offsetAccess.invalidOffset` | typed fixtures: `offer()` is built from `offerWithSegments(mixed $segments)` and `leg(array $overrides)`, so a test that broke one segment field (`$offer['outbound']['segments'][0]['x'] = …`) now builds that offer (`offerWithSegments([self::leg(['x' => …])])`) — the same data; `realPayload()` narrows the decoded fixture with `assertIsArray`; `searchWith()`/`searchRealPayload()` return `Itinerary[]`, as the `FlightPriceSource` port says (they claimed `list`); `$inspect` is a `?\Closure`, called with `if`; the recorded request is kept in three variables and its `headers`/`body` narrowed with `assertIsArray`/`assertIsString`; `answerPerDestination()` reads the destination with `JsonBody` |
| `Infrastructure/Source/IgnavBookingLinkSourceTest.php` | 12 `offsetAccess.nonOffsetAccessible`, 6 `argument.type`, 2 `return.type`, 2 `offsetAccess.notFound`, 1 `cast.string`, 1 `method.nonObject` | `fixture()` narrows a decoded fixture with `assertIsArray`; the tests that reorder or filter the links of the first booking option use `firstOptionLinks()` (narrowed to `list<array<mixed>>`) and `withFirstOptionLinks()`; `$inspect` and the recorded request as in `IgnavFlightSourceTest` |
| `Architecture/DomainPurityTest.php` | 3 `method.nonObject`, 2 `argument.type`, 1 `booleanAnd.leftNotBoolean`, 1 `return.type` | `file_get_contents()` through a private `read()` that asserts a string; the iterator's item checked with `instanceof \SplFileInfo`; `domainFiles()` returns `list<string>` |
| `Infrastructure/Http/BookingLinkControllerTest.php` | 4 `argument.type`, 2 `offsetAccess.nonOffsetAccessible` | the two tests that compare the whole body use a private `decoded()` that asserts the content is a string (`JsonBody` reads by path, which would not catch an extra key); the two that read `error` use `JsonBody` |
| `Infrastructure/Source/BookingLinkSourceWiringTest.php` | 2 `method.notFound`, 1 `property.nonObject` | `assertInstanceOf(BookingLinkSource::class, …)` on the container's service before it is used |
| `tests/bootstrap.php` | `function.alreadyNarrowedType`, `if.condNotBoolean` | the `method_exists(Dotenv::class, 'bootEnv')` guard is dropped (always true for the installed `symfony/dotenv`); `if ((bool) $_SERVER['APP_DEBUG'])`: `bootEnv()` always sets it to `'1'` or `'0'`, so the same branch; `declare(strict_types=1)` added (AGENTS.md: everywhere) |
| `Double/InMemoryFlightPriceSource.php` | `missingType.iterableValue` | the `@var list<int>` of `$batches` stood inside a one-line summary, where PHPStan does not read it; now on its own line |
| `Double/SpyCacheItemPool.php` | `missingType.iterableValue` | `getItems()` gets `@param string[] $keys` and `@return iterable<string, SpyCacheItem>` |

No ignore, no baseline, no inline `@var` cast; `src` is unchanged.

**Did any test change what it checks?** No assertion was removed or weakened:

- `SearchControllerTest`: `assertCount(n, $body['options'])` became
  `assertSame(n, $body->count('options'))`, which is stricter (the value must
  be a list). `assertArrayHasKey('bookingRef', …)` plus `assertNull(…)`
  became one `assertNull($body->get('options.1.bookingRef'))`: `get()` fails
  the test on a missing key (and `JsonBodyTest` pins that a key present as
  `null` is read, not taken for missing), so the key is still required. The
  same for `observedAt`.
- Several tests gained narrowing assertions (`assertIsArray`,
  `assertIsString`, `assertInstanceOf`) before a value is used. That is why the
  assertion count rose from 259 to 374 with 2 tests more.
- `body` of the recorded request was `(string)`-cast before decoding; it is
  now asserted to be a string. HttpClient always sends JSON bodies as strings,
  so the tests pass unchanged.

## Decisions

- **`JsonBody::get()` uses `array_key_exists`, not `isset`**: the API sends
  `bookingRef` and `observedAt` as `null` on purpose; `isset` would call them
  missing. With `isset` (tried, reverted) `test_reads_a_nested_value_by_path`
  fails.
- **`get()` fails on a step into a non-array** (`options.0.origin.x` when
  `origin` is a string): that path does not exist either. The message names
  the full path and the step: `The JSON body has no "options.0.orign" (no
  "orign" there).`
- **`count()` demands a list**, as Gate 3 says; a JSON object at the path
  fails the test.
- **Whole-body comparisons stay whole** (`BookingLinkControllerTest`): Gate 3's
  `JsonBody` has no "everything" accessor, and reading three paths would no
  longer catch an extra key. A private `decoded()` in that test narrows the
  content instead.
- **The MockHttpClient options are narrowed at runtime, not described in a
  docblock.** PHPStan does not read a `@param` docblock on a closure passed
  as an argument or assigned to a variable (tried both: the offsets stayed
  `mixed`), and a docblock would only be a claim. `firstHeaderLine()` in
  `SearchControllerTest` checks each level with `is_array`/`is_string`.
- **The fixture helpers stay in each test class** (`fixture()`,
  `realPayload()`), not in `tests/Support/`: two small private methods, each
  local to the fixtures beside its test.

## How proven (2026-12-03, on `72f9000` + this slice's changes, not committed as tests)

- Before the fixes: `phpstan analyse src tests`, offline in the php
  container: 147 findings, all in `tests` (table above), exit 1.
- `JsonBodyTest` before `JsonBody` existed: `Tests: 2, Assertions: 0,
  Errors: 2.` After: `OK (2 tests, 7 assertions)`.
- Mutation by hand: `get()` returning `null` for a missing path instead of
  failing (reverted): `1) App\Tests\Support\JsonBodyTest::test_a_missing_path_fails_the_test
  Failed asserting that exception of type "PHPUnit\Framework\AssertionFailedError" is thrown.`,
  `Tests: 2, Assertions: 5, Failures: 1.`
- Mutation by hand: `isset($value[$key])` instead of `array_key_exists`
  (reverted): `1) App\Tests\Support\JsonBodyTest::test_reads_a_nested_value_by_path`,
  `Tests: 2, Assertions: 6, Failures: 1.`
- A deliberate error in a test file (`strlen($body->get('options'))` in
  `JsonBodyTest`) turns `make quality` red with one line and stops there:
  `/repo/api/tests/Support/JsonBodyTest.php:19:Parameter #1 $string of function strlen expects string, mixed given. [identifier=argument.type]`,
  then `make: *** [Makefile:88: phpstan] Error 1`. Reverted.
- After: `make quality` green: PHPStan exit 0 with no findings on `src` and
  `tests`, `vue-tsc --noEmit` clean, `9 of 9 Mermaid blocks in 49 files parse` (this log included).
- `make test` green: `OK (144 tests, 374 assertions)`, 83 frontend tests.

Every deliberate break was reverted; `git status` shows only this slice's files.

## Review fixes (on `6fdf292`)

1. **`count()`'s list check is pinned.** The reviewer removed
   `!array_is_list($value)` from `count()` and all 144 tests stayed green,
   while this log calls `count()` stricter than `assertCount()`. New in
   `JsonBodyTest`: `test_count_on_an_object_fails_the_test` (`count()` on a
   JSON object fails the test, the message naming the path). With the list
   check removed (reverted):
   `1) App\Tests\Support\JsonBodyTest::test_count_on_an_object_fails_the_test
   Failed asserting that exception of type "PHPUnit\Framework\AssertionFailedError" is thrown.`,
   `Tests: 3, Assertions: 8, Failures: 1.`

Full run after the review fixes (on `6fdf292` + the fix): `make test` green,
145 PHP tests (377 assertions) and 83 frontend tests; `make quality` green,
PHPStan 0 errors on `src` and `tests`, `vue-tsc --noEmit` clean, `9 of 9
Mermaid blocks in 49 files parse`.

## Known gaps

- `JsonBody`'s other clear-message failures (content `false`, invalid JSON, a
  scalar body, a step into a scalar) have no test of their own: a test
  through them still fails (`TypeError` or `JsonException`), but only the
  readable message is unpinned.

## Deviations from Gate 3

- Gate 3's neon has paths `src`, `tests`, `tools`; this slice has `src` and
  `tests`. `api/tools/` does not exist until slice 5, and PHPStan fails on a
  path that does not exist; slice 5 adds it. `04-slices.md` names `tools` in
  this slice's proof for the same reason.
- Gate 3 and `04-slices.md` say "7 test files"; 6 test files had findings
  (table above), plus `tests/bootstrap.php` and the 2 doubles. The 147 findings
  are the baseline's 147.
- `04-slices.md` expects 143 PHP tests; it is 145: slice 2's review added one
  (its log says so), and this slice's review a third `JsonBodyTest` case.
