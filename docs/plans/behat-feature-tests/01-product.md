# Product: Behat feature tests

## Problem
"I set up my route with my own conditions: these airlines, direct to Helsinki,
not too long a connection, home before nine. The app says it follows them, and
there are hundreds of tests, but I can't read a single one. When I want to know
whether *arrive by 21:00* means Helsinki time, or what happens to a direct-only
exception, I have to ask a programmer or try it by hand and spend searches on
it."

The owner wants a handful of rules written down as examples they can read,
confirm, and trust to keep working: each example is checked against the real
app on every change.

## Success metric
**Scenarios the owner confirms in one reading, without asking what a word or a
number means: all of them (target 6 of 6).** Measured twice: on the drafts below
at this gate, and on the real scenarios at the review of the last slice. A
scenario the owner has to ask about is rewritten until it passes.

## Announcement — the blog post before the feature
**Your route's rules, in plain English.** Frequent Flyer now describes the most
important rules of your route as short examples anyone can read: "a flight that
lands in Helsinki after nine in the evening is not shown", with the flights,
times and prices written out. They are not documentation that drifts: every
example is run against the app on every change, and the change is refused if
one stops being true. The first six cover the default route; when you wonder
what a condition does, read its example.

## Scope
**In:**
- Six scenarios about what a search shows for a route (below), written so the
  owner can read and confirm them.
- They run with every test run and with the quality checks, never touch the
  internet and spend no searches.

**Out (later):**
- A round trip adding up the outbound and the return: the screen does that
  sum, not the search; it belongs with the screen tests (Playwright, later).
- The screen itself, the route editor, the address and the device memory.
- Booking links, the day shift, the flight-data call count.
- Every edge case: those stay in the programmer's tests. A scenario exists only
  for a rule the owner wants to read.

## Behaviour rules
The scenarios as the owner would read them. Times are local times of the
airport they belong to; prices are what the flight source asks. Unless a
scenario says otherwise, the route is the **default route**: AMS → HEL, TKU;
Finnair, SAS and KLM; at most one connection, via ARN or CPH, of at most
2 hours; exception AMS ⇄ HEL: direct only, arrive by 21:00 going out, leave
from 12:00 coming back.

### 1. The cheapest flight comes first
```gherkin
Given these flights from Amsterdam on 12 March 2027:
  | to       | airline | departs | arrives | connection       | price |
  | Helsinki | Finnair | 09:00   | 12:30   | direct           | €189  |
  | Helsinki | KLM     | 07:10   | 10:40   | direct           | €142  |
  | Turku    | SAS     | 08:00   | 14:05   | in ARN, 55 min   | €210  |
When I search my route from Amsterdam on 12 March 2027
Then I see these flights, in this order:
  | to       | airline | price |
  | Helsinki | KLM     | €142  |
  | Helsinki | Finnair | €189  |
  | Turku    | SAS     | €210  |
```

### 2. An airline that is not on my route is not shown
```gherkin
Given my route allows only Finnair and KLM
And these flights from Amsterdam on 12 March 2027:
  | to       | airline | departs | arrives | connection | price |
  | Helsinki | SAS     | 06:45   | 10:15   | direct     | €99   |
  | Helsinki | Finnair | 09:00   | 12:30   | direct     | €189  |
When I search my route from Amsterdam on 12 March 2027
Then I see only the Finnair flight of €189
```

### 3. A flight that lands in Helsinki after 21:00 is not shown
```gherkin
Given these flights from Amsterdam on 12 March 2027:
  | to       | airline | departs | arrives | connection | price |
  | Helsinki | KLM     | 18:10   | 21:40   | direct     | €119  |
  | Helsinki | Finnair | 17:00   | 20:30   | direct     | €176  |
When I search my route from Amsterdam on 12 March 2027
Then I see only the Finnair flight of €176
```
21:40 is Helsinki time, an hour ahead of Amsterdam: the KLM flight leaves at
18:10 Amsterdam time and lands too late.

### 4. Direct only to Helsinki, one connection is fine to Turku
```gherkin
Given these flights from Amsterdam on 12 March 2027:
  | to       | airline | departs | arrives | connection     | price |
  | Helsinki | SAS     | 07:00   | 12:20   | in ARN, 60 min | €131  |
  | Turku    | SAS     | 07:00   | 12:45   | in ARN, 60 min | €148  |
When I search my route from Amsterdam on 12 March 2027
Then I see only the SAS flight to Turku of €148
```

### 5. A connection longer than 2 hours is not shown
```gherkin
Given these flights from Amsterdam on 12 March 2027:
  | to    | airline | departs | arrives | connection      | price |
  | Turku | SAS     | 07:00   | 14:20   | in CPH, 2 h 35  | €122  |
  | Turku | SAS     | 08:00   | 13:55   | in ARN, 1 h 10  | €158  |
When I search my route from Amsterdam on 12 March 2027
Then I see only the SAS flight of €158
```

### 6. Separate tickets are never shown
```gherkin
Given these flights from Amsterdam on 12 March 2027:
  | to    | airline | departs | arrives | connection                        | price |
  | Turku | SAS     | 07:00   | 12:40   | in ARN, 50 min, separate tickets  | €95   |
  | Turku | SAS     | 08:00   | 13:55   | in ARN, 1 h 10                    | €158  |
When I search my route from Amsterdam on 12 March 2027
Then I see only the SAS flight of €158
```
With separate tickets you collect your bags and check in again in Stockholm;
a missed connection is your problem.

## Screens
No UI. The scenarios above are what the owner reads; the real ones keep their
words, tables and examples.
