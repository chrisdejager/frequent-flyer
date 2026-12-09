# Slice 2 — Glossary and contexts

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.
Plan: `../04-slices.md`, slice 2; Gate 2 (`../02-architecture.md`): *Domain
map*, *The glossary*; Gate 3 (`../03-program-design.md`): the glossary's
structure and the doc rows of *Files*.

- [x] 2a. `docs/glossary.md` — done 2026-12-08: an intro (one meaning per
  word; where the code lags, the row says *differs* and when it follows),
  then one table per context (trip search, reference data, fare source) with
  the columns *Word*, *Meaning*, *In the code*, *Avoid*, *Code follows*. The
  eight decisions of Gate 2 as decided, and its other words (demo route,
  search, connection, stop, connection airport, base price, total cost,
  booking link, fare source, observed at, airport). Every name in *In the
  code* checked against `api/src`, `SearchResultPresenter`,
  `web/src/types.ts` and the components, not copied from the plan.
  Proven: `make docs-check` 17 of 17 Mermaid blocks parse; every relative
  link in the five changed docs resolves (a script over the Markdown links
  and heading anchors: 0 bad).
- [x] 2b. Contexts — done 2026-12-08: `docs/architecture.md` gets
  *Contexts* (before *Components*): Gate 2's domain map as is, the
  roadmap's sentence on arrows and ports, a link to the glossary. The
  roadmap's *Bounded contexts* is now a pointer to it and to the glossary.
  `AGENTS.md` lists `docs/glossary.md` under *Read this first*, and the
  `architecture.md` line names contexts and layers. Proven: as 2a (the
  moved block still counts once: 17 of 17).
- [x] 2c. Phase 0 item 2 marked done — done 2026-12-08: roadmap item 2
  "Done (8 Dec 2026, link)" as item 1, the link to this plan folder until it
  moves to `docs/history/`; `../../way-of-working/00-status.md` *State*:
  item 2 done (in review), item 3 next.
- [x] 2d. Success metric 1 — counted 2026-12-08 against
  `../../way-of-working/baseline.md`, row *Glossary*: **0 of 8 open.**
  1. Itinerary vs "option" → *itinerary* and *option*, two meanings.
  2. *leg* (frontend) vs segment (adapter) → *leg* and *segment*.
  3. *outbound* NL → FI vs first leg → *outbound* / *return*.
  4. Carrier vs Airline → *airline*.
  5. RuleSet vs Conditions → *condition* and *rule*.
  6. `through` vs `ThroughTicket` → *through ticket* (and *self-transfer*).
  7. `Route` vs the saved route → *route* and *airport pair*.
  8. Traveller vs User → *traveller*; *user* under *Avoid*.

  The code still differs on 1 (messages only), 2, 3, 4, 6 and 7; each row
  says when it follows (owner decision 1: no renames here).
- [x] 2e. Full run — done 2026-12-08 on `be2be2a` (after the review
  fixes), `origin/main` fetched (merge base `960ab75`): `make test` green
  (PHP 166 tests, 397 assertions; frontend 83 tests in 9 files);
  `make quality` green: PHPStan with PHPat no errors, PHP suite with
  coverage OK, CRAP all 94 methods below 10, mutation 0 mutants on the 2
  changed `src` lines (slice 1's `declare`; this slice changes no code),
  `vue-tsc` clean, 17 of 17 Mermaid blocks parse.

Decisions for slice 2:
1. **Names in the plan that the code contradicts.** Gate 2 row 4 says the
   UI says "airline": it does not; the UI shows the airline's name
   (`carrierLabel`) with no word for it. The glossary says so.
2. **More differences than Gate 2 lists**, recorded in the rows: the error
   message in `Itinerary` ("A travel option ...") and the
   `RequiredStopCount` message ("this option has ...") say *option* for an
   itinerary (`Itinerary`'s follows in roadmap item 3, which changes
   `Itinerary`; `RequiredStopCount`'s in phase 1, when the rules get their
   values from conditions);
   `RoutePattern::ThroughTicket` names only the demo route's TKU shape,
   narrower than the word; `PriceHistory::record()` receives the search time
   as `$observedAt`; the code says *flight source* (`FlightPriceSource`,
   `FlightSourceUnavailable`, ADR-0003) for the fare source, and no roadmap
   item renames it, so that row says "Not planned".
3. **Three words beyond Gate 2's list**: *trip* (Gate 1's announcement
   names it, and *leg* is defined by it), *direction* (the API's
   `direction`, distinct from outbound / return) and *offer* (ignav's word,
   so the adapter's `$offer` and ignav's `outbound` are not read as
   conflicts).
4. **The roadmap's sentence adjusted to the current state.** "the ignav
   adapter and the reference data implement them" became: the ignav adapters
   implement `FlightPriceSource` and `BookingLinkSource`, `NullPriceHistory`
   implements `PriceHistory`, and the phase 2 reference dataset *may*
   implement one (phase 2 decides no port; today reference data are enums).
   Plus two sentences: `Infrastructure/Http` and `Infrastructure/Persistence`
   belong to trip search (the Gate 2 map, kept as is, does not show them),
   and the contexts are not folders yet (Gate 2, *Domain map*).
5. *Avoid* for words the code still uses (*carrier*, *flight source*) reads
   "outside code names", so the column does not forbid the code's own
   names until they follow.
6. `../../way-of-working/baseline.md` still points to the roadmap's context
   map: left as is, a dated measurement (as slice 1, decision 4).

7. **Review fixes (2026-12-08)**: *leg* reads "One half of a trip" instead
   of Gate 2's "one direction of a trip", so *direction* keeps one meaning
   (a wording deviation; same meaning); *search* covers the airport pairs
   "in the leg's direction"; decisions 2 and 4 above as amended; the
   `AGENTS.md` line says the words are for new plans, code and UI copy and
   that existing code names follow per *Code follows* (owner decision 1).

Doubts left for the owner:
- *Fare source* vs the code's *flight source*: no roadmap item renames it,
  so that row says "Not planned". Also, *base price* lists *fare* under
  *Avoid* while the context is called *Fare source*.
- *observed at*: the `PriceHistory` row names no roadmap item, only "a
  database, a feature of its own".

Known gap, not this slice: `docs/architecture.md`'s main flow still lists
"route" among the checks of `RuleSet::filter` (baseline drift 1, roadmap
phase 0 item 5).

Deviations from Gate 3: none in structure; decisions 3, 4 and 7 add to or
reword Gate 2's content.
