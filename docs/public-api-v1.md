# Public API V1

Provider app ID: `flzplaner`  
Namespace: `OCA\FlzPlaner\PublicApi\V1`  
Contract version: `1.0`

Consumers first check native app activation, then
`class_exists(PlannedShiftQueryEvent::class)`, then dispatch the event. A
missing, disabled, or incompatible provider must be handled as an empty
result without a fatal error and without any fallback to private app
state, foreign tables, or internal classes.

## Versionshandshake (FR-02)

`OCA\FlzPlaner\PublicApi\V1\Contract` is the central handshake class of this
public V1 boundary: `Contract::APP_ID === 'flzplaner'`,
`Contract::VERSION === '1.0'`, and `Contract::supports($requestedVersion)`
returns `true` only for exactly `1.0`. Consumers check activation, then
`class_exists(Contract::class)`, then `Contract::supports('1.0')` and treat
any other outcome fail-closed (empty result / `INCOMPATIBLE` status — never
rights, never fallback data). The public value objects
(`PlannedShiftSummary`, `AcuteShiftTeam`) expose
`CONTRACT_VERSION = Contract::VERSION` and `contractVersion()`, so the
per-object version always matches the app-level handshake. Contract test:
`tests/Contract/PublicApiV1ContractTest.php` (handshake, fail-closed event
semantics, `InvalidArgumentException` on manipulated values, additive
compatibility of existing fields).

## Planned shift query

`PlannedShiftQueryEvent` asks activated providers synchronously for
aggregated planned shift counts (enabled shift slots) per team and planning
month within a time range. The constructor takes a half-open interval
(`start`, `end`, `start < end`, otherwise `InvalidArgumentException`) and an
optional list of team codes. An empty team list means "all teams"
(`allTeams()` returns `true`, `teamCodes()` returns `[]`).

`add(PlannedShiftSummary)` accepts only summaries for requested teams whose
month (`JJJJ-MM`, UTC) overlaps the query interval; everything else is
silently ignored. `summaries()` returns the accepted list.

`PlannedShiftSummary` is an immutable value object with `teamCode` (trimmed,
max 100 chars, non-empty), `month` (`JJJJ-MM`), and `plannedShifts`
(non-negative int). It deliberately contains no personal data — only team
code, month, and the count of enabled slots. `contractVersion()` returns
`1.0`; `toArray()` serializes `teamCode`/`month`/`plannedShifts`. Invalid
values throw `InvalidArgumentException`.

The provider listener answers from the app's own shift plan table and
contributes only aggregations — never person-level assignments. Known
consumer: `flz_prognose` (`HeadcountForecastService`), which aggregates with
a k-anonymity threshold of k >= 5 (`minGroupSize` is reported as 5) and
fails closed both without a listener and on provider errors. Contract test:
`tests/planned-shift-event-v1-contract.php` in the parent workspace,
anchored in `check-apps`.

## Compatibility

V1 changes are additive. A breaking semantic or type change requires a new
major public namespace and consumer migration. Fail-closed is contractual:
an empty result without an installed provider or listener is never an
authoritative statement about planned shifts and never grants permissions.
