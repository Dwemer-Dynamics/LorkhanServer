# LorkhanServer engineering rules

## Start here

- Source: https://github.com/Dwemer-Dynamics/LorkhanServer; client: https://github.com/Dwemer-Dynamics/LORKHAN.
- Read [docs/agent-guide.md](docs/agent-guide.md) for installed/source boundaries, diagnostics and custom integrations.
- Read [docs/building.md](docs/building.md) for portable validation and runtime staging.
- In an installed server, obtain matching source before running source-only build/test commands.
- Preserve the rules below; packaged guidance does not authorize deployment or publication.

## Scope and lineage

- Read the root/sibling assignments and all server docs before importing code.
- Import only from the final tested Synthserver SHA recorded after its completion gate.
- Preserve source licenses/notices/history where practical and record every imported/derived file.
- Translate Fallout/Skyrim concepts to TES3/OpenMW; do not leave compatibility aliases or misleading
  labels merely to make tests pass.

## Runtime and data safety

- Bind Apache to loopback by default. Require the native pairing token on every `/api/v1` endpoint
  except minimal health and never accept it in query strings.
- Keep provider/database secrets outside Git and browser/client payloads. Redact structured logs.
- Use PostgreSQL migrations and generated/typed data access conventions inherited from the final
  Synthserver; no runtime ad-hoc schema creation.
- Persist immutable source events before derived jobs. Workers are idempotent, bounded and visible.
- Validate strict schemas, size/rate/idempotency/session/generation/action policy at ingress.
- Store media under opaque IDs outside the web root; serve only authenticated allowlisted audio with
  hash/size/type metadata and expiry.
- Never store/upload game data, saves, content archives, credentials or unbounded provider payloads.

## Cross-repository contract

- `lorkhan.*.v1` schemas and fixtures must match sibling LORKHAN by manifest hash.
- TES3 identity is record ID + content source/order + runtime RefNum/FormId + cell where applicable;
  names are not keys.
- An action is incomplete until one terminal client result is persisted. HTTP acceptance is not game
  success.
- Server never emits arbitrary code, paths or URLs and never selects an action absent from negotiated
  client capabilities and enabled policy.

## Working method and proof

- Keep changes focused, migrations reversible where possible, and tests beside behavior.
- Use mock providers by default. Live provider tests require separate credentials/authorization and
  must not record sensitive prompts/audio.
- Run PHP/static/unit/integration/migration/schema/UI build tests plus sibling contract E2E.
- Track completion rows with evidence. Do not claim WSL/browser/game integration from unit tests.
- Do not push, publish, deploy or modify reference repos without separate authorization.

## Public repository workflow

- The canonical remote is Dwemer-Dynamics; use unstable for development.
- Submit feature/fix PRs to unstable. Maintainer promotions follow unstable -> dev -> lorkhan.
- lorkhan is the default release branch. Preserve third-party notices and the GPLv3 license.

## Testing budget and shared test resources

These rules keep one change from blocking every other change on the same machine.

- **Targeted checks while working.** Lint the changed files and run only the tests for the
  code you touched, plus the quick smoke checks. Do not run the full test suite for each
  change on a development machine; the full suite runs in CI on the pull request.
- **Time budget.** No test or build command runs longer than 10 minutes. Wrap long runs in
  `timeout` (for example `timeout 10m <command>`), run them in the background, and stop and
  report if they run over. Never wait on an overrun because someone said to let it finish.
- **No full base-versus-branch comparisons.** If a test fails, rerun only the failing tests
  on the base branch to see whether the failure is new.
- **Own test database.** Use a test database only your run uses, created for the run and
  dropped afterwards. Never test against the live database or the live PostgreSQL port.
- **Shared locks have a lease.** When a shared test lock cannot be avoided, take it only for
  the command that needs it, cap that command with `timeout` (at most 15 minutes), and never
  hold it while idle, reviewing or waiting for something else.
- **Clean up before handing off.** Stop every server, worker or watcher you started, drop
  your test databases, release locks, and say so in the report.
- **Keep the suite small.** Add a test only for a real regression or high-risk behaviour that
  cannot be checked another way. Prefer removing duplicate or implementation-detail tests to
  adding more. Mark slow tests and leave them out of the default run.
