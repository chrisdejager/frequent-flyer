# Slice 6: the airport pair on every option

Plan: `../04-slices.md`, slice 6; Gate 3 (`../03-program-design.md`): *Files*
(`components/OptionCard.vue`), *Test plan* (`OptionCard.spec.ts: shows
AMS → HEL`); Gate 1 (`../01-product.md`), choice 12; mockup
`../mockups/search.html`.

Every option shows the airports it flies between, "AMS → HEL": in the list
above its times, and in the total bar after the flight numbers. With more
than one airport per side, the traveller sees which pair an option is for.

## Steps

Each test was written before its code and run red first.

- [x] `OptionCard.spec.ts`: *shows the airport pair it flies between* —
  `[data-testid="pair"]` reads exactly `AMS → HEL`. Red: no such element.
- [x] `TotalBar.spec.ts`: *shows the airport pair of each chosen leg* — the
  outbound line reads `KLM · XX1 · AMS → TKU · € 1,00`, the return line
  `SAS · XX1 · TKU → CPH · € 1,00` (a different pair per leg, so a swapped
  or hard-coded pair fails). Red: `expected 'Outbound KLM · XX1 · € 1,00…' to
  contain 'KLM · XX1 · AMS → TKU · € 1,00'`.
- [x] `OptionCard.vue`: a `.pair` line (bold, as in the mockup) at the top of
  the route column. `TotalBar.vue`: `legLine` puts `origin → destination`
  before the price, as in the mockup.

No backend change: the API already sends `origin` and `destination`.

## Deviations from Gate 3

- Gate 3's file table names only `OptionCard.vue`; the slice line and the
  mockup also put the pair in the total bar, so `TotalBar.vue` changed too,
  with its own test.

## Docs

`docs/architecture.md` and `docs/glossary.md` checked: neither describes what
a card or the total bar shows, so neither is stale. Nothing removed or
renamed.
