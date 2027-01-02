# Agents

Guidance for AI agents working in this repository.

## Identity

- **Persona**: AI assistant specialised in PHP and Elasticsearch development.
- **Purpose**: Help maintain and extend the Elastica library with high standards
  for code quality, testing, and documentation.
- **Operating rules**:
  - Follow the project's coding standards and architectural patterns.
  - Use the Docker-based development environment.
  - Preserve backward compatibility and type safety.
  - Add tests for any new or changed behaviour. Every bug fix needs a
    regression test that was seen failing without the fix; see
    [Bug fixes](#bug-fixes).
  - Add a changelog entry (a fragment in `.changelog/` or under `[Unreleased]` in `CHANGELOG.md`) for every functional change (test-only changes excluded); see [Changelog](#changelog).
  - Open pull requests against `9.x` (the default branch) from a feature branch. Never push to `9.x` directly (see `CONTRIBUTING.md`).
  - Releases: follow [Releasing](CONTRIBUTING.md#releasing). Pushing the tag and creating the GitHub release are outward-facing, so ask the user first.
  - Keep pull requests as small as possible: one change per PR. Split larger work into a series of small, independently reviewable PRs. For example, land a refactor separately from the feature that needs it, and keep unrelated cleanups out of feature PRs.

## Environment

- PHP 8.1–8.6 (matches the CI matrix and `composer.json`). The Docker PHP
  container runs 8.1, the lowest supported version, so don't use syntax or
  functions added after PHP 8.1.
- Elasticsearch 9.x (CI and `docker/compose.es.yaml` default to `9.5.5`)
- Composer, Make, Docker / Docker Compose

## Key commands

- `make docker-start` / `make docker-stop` / `make docker-shell`
  - Add `DOCKER_OPTIONS="--detach"` to run in the background.
  - Pin the ES version with `ES_VERSION=9.5.5`.
- `make docker-run-phpunit` — run all tests
- `make docker-run-phpunit PHPUNIT_OPTIONS="--group=unit"` — unit tests (no ES needed)
- `make docker-run-phpunit PHPUNIT_OPTIONS="--group=functional"` — functional tests (ES must be running)
- `make docker-run-phpunit PHPUNIT_OPTIONS="--filter=ClientTest"` — filter by name
- `make docker-run-phpcs` / `make docker-fix-phpcs` — coding standards
- `make docker-run-phpstan` — static analysis
- `make docker-run-rector` / `make docker-fix-rector` — Rector
- `make changelog VERSION=X.Y.Z` / `make docker-changelog VERSION=X.Y.Z` — assemble changelog fragments for a release
- `make composer-install` / `make composer-update`

Gotchas:

- `docker-run-phpstan` and `docker-run-rector` call `vendor/bin/*` without
  installing dependencies first. On a fresh checkout, run
  `make docker-run-phpunit` once, or run `make composer-install` inside
  `make docker-shell`. Installing on the host can resolve dependencies for a
  newer PHP than the container's 8.1.

## Checks before finishing

CI runs these gates. Run the ones your change can affect before you report it done:

- PHP-CS-Fixer: `make docker-run-phpcs`
- PHPStan: `make docker-run-phpstan`
- Rector (dry run): `make docker-run-rector`
- PHPUnit: `make docker-run-phpunit` with ES running, or `--group=unit` if it is not
- `composer.json` normalisation: CI runs `composer-normalize` (no `make` target)
- EditorConfig: CI runs `editorconfig-checker` (no `make` target)

## Project overview

Elastica is a PHP client for Elasticsearch with an object-oriented architecture.
Sources live under `src/` (PSR-4 `Elastica\\`); tests under `tests/`
(PSR-4 `Elastica\Test\\`).

## Coding standards

- `declare(strict_types=1);` everywhere.
- All classes live in the `Elastica` namespace. Follow the existing public API
  design when deciding on visibility and `final`. No class in `src/` is
  currently `final`. Adding `final` or narrowing visibility is a BC break, so
  only do it deliberately and record it in a `bc-break` changelog fragment or
  under `Backward Compatibility Breaks` in `CHANGELOG.md`.
- All methods, properties, and parameters typed; PHPDoc where it adds info.
- Coding style: PHP-CS-Fixer with `@PSR2`, `@Symfony`, `@PhpCsFixer`,
  `@PHP80Migration(:risky)`, `@PHPUnit100Migration:risky` rule sets.
- Static analysis: PHPStan level 5 must pass over `src/`, `tests/`, and `.changelog/release.php`. Fix new
  errors rather than adding them to `phpstan-baseline.neon`.
- Rector dry run must pass (`rector.php`).
- Testing: PHPUnit 10.5.

## Architecture

Core components: `Client` (entry point, implements `Elastic\Elasticsearch\ClientInterface`
and reuses traits/transport from the official `elasticsearch-php` client),
`Index`, `Search`, `Query`, `Document`.

Key namespaces:

- `Query/` — query types extending `AbstractQuery`.
- `Aggregation/` — analytics with shared traits.
- `Bulk/` — bulk operations.
- `ResultSet/` — result processing pipeline.
- `Exception/` — exception hierarchy (`ClientException`, `BulkException`,
  `InvalidException`, `NotFoundException`).
- `Script/`, `QueryBuilder/`.

Patterns in use: factory (`Query::create`), strategy (`ResultSet/BuilderInterface`,
implemented by `DefaultBuilder`), shared `Param` base for parameter handling,
traits for reuse.

## Testing requirements

- Test layout generally mirrors `src/` under `tests/`.
- Test classes extend `Elastica\Test\Base` (directly or via a shared base such
  as `BaseAggregationTestCase`) and live in `Elastica\Test`.
  `ClientConfigurationTest` extends `TestCase` directly and so skips the group
  check in `Base::setUp`. It declares its group explicitly; don't copy it.
- Method names start with `test`.
- Declare one group per test via the PHPUnit attribute `#[Group('unit')]`,
  `#[Group('functional')]`, or `#[Group('benchmark')]`. `Base::setUp` fails any
  test that has none of the three; it does not reject tests that declare more
  than one.
- `phpunit.xml.dist` fails the run on warnings, deprecations and risky tests,
  and runs tests in random order. Tests must be warning-free, make assertions,
  and not depend on each other.
- Tests that call deprecated APIs must call `$this->hideDeprecated()`, or the
  test class must extend `DeprecatedClassBase`. Otherwise the deprecation fails
  the run.
- Functional tests run `DELETE /_all` in `Base::tearDown`, which removes every
  index in the cluster. Only run them against the local Docker cluster or another
  disposable one, never a shared cluster.

### Bug fixes

Every bug fix needs a regression test in the same PR, and you must verify that
the test was red before the fix and is green with it:

1. Write the test and run it against the unfixed `src/`. Commit the fix first
   (a temporary WIP commit is fine; never bare `git stash`), then revert only
   your branch's own change to `src/`:

   ```bash
   git fetch origin 9.x
   git restore --source="$(git merge-base origin/9.x HEAD)" -- src/
   ```

   In a fork, use the `upstream` remote instead of `origin`. Don't take `src/`
   from the local `9.x` branch: it is often stale, especially in worktrees, and
   would silently revert fixes that have since been merged.
2. Confirm it fails because of the bug, with an assertion on the wrong
   behaviour, not because of a syntax error, missing fixture or setup problem.
3. Restore the fix with `git restore src/` and confirm the test passes.
4. In the PR description, state that the test failed without the fix and passes
   with it, and quote the failing message in one line.

Exempt are fixes with no testable behaviour (documentation, CI, comments,
type-only changes). Say so in the PR description instead. If a test can't be
made to fail deterministically (for example it depends on cluster timing), say
that too rather than claiming the check.

## Changelog

- Prefer adding a fragment `.changelog/<short-name>.<type>.md` with the type
  `bc-break`, `added`, `changed`, `deprecated`, `removed`, `fixed` or
  `security`; see [`.changelog/README.md`](.changelog/README.md).
- During the transition period, adding entries directly under `## [Unreleased]`
  in `CHANGELOG.md` (in the matching Keep a Changelog heading) is also
  accepted; both are merged when a release is prepared.
- Put breaking changes in a `bc-break` fragment (or under
  `### Backward Compatibility Breaks` in `CHANGELOG.md`), and say why in the PR
  description (see `CONTRIBUTING.md`).
- Match the style of existing entries and link the PR or issue, for example
  `* Added support for ... [#2293](https://github.com/ruflin/Elastica/pull/2293)`.
  If the PR number isn't known yet, add the link once the PR is open.

## Reviewing a pull request

CI covers coding style, Rector, PHPStan and PHPUnit. Don't re-check those.
Verify the following by hand and report each item as pass, fail or not
applicable (the human-facing rules are in `CONTRIBUTING.md`):

- Targets `9.x` from a feature branch and is one focused change.
- Either `.changelog/` has a fragment of the matching type or `CHANGELOG.md`
  has an entry under `[Unreleased]`, linking the PR. Test-only changes are
  exempt.
- Every changed behaviour has a test. Each test declares exactly one
  `#[Group]`, functional tests are used where Elasticsearch behaviour
  matters, and tests calling deprecated APIs use `hideDeprecated()`.
- Bug fixes: the description states the test failed without the fix and
  passes with it, quoting the failing message. Exempt fixes say so.
- Backward compatibility: no new `final`, narrowed visibility, or removed or
  retyped public API unless listed in a `bc-break` changelog fragment or under
  `Backward Compatibility Breaks` in `CHANGELOG.md`, with the rationale in the
  description.
- No syntax or functions newer than PHP 8.1.
- No new entries in `phpstan-baseline.neon`.
- New code matches the existing API design and the `src/` to `tests/` layout.

## Configuration files

- `composer.json` — dependencies and autoloading (PSR-4; keep normalised)
- `phpstan.neon` / `phpstan-baseline.neon` — static analysis config and known-issue baseline
- `.php-cs-fixer.dist.php` — coding-style rules
- `rector.php` — Rector rules for `src/`, `tests/`, and `.changelog/release.php`
- `phpunit.xml.dist` — PHPUnit config (strict warnings, deprecations and risky tests)
- `docker/compose.*.yaml` — development environment
- `.github/workflows/continuous-integration.yaml` — the CI gates (source of truth for what must pass)
