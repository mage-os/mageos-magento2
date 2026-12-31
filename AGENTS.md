# AGENTS.md

Instructions for agents working on the Mage-OS core (`mage-os/mageos-magento2`). Not for store projects.

## Repository

- This is the core: fix code in place (`app/code/Magento/*`, `lib/internal/Magento/Framework`, `setup/`). "Don't modify core, write a plugin" does not apply.
- Core code keeps `Magento\` / `magento/*`. `MageOS\` is for the interactive installer (`setup/src/MageOS`) and standalone add-on modules (e.g. Mage-OS Lab), which live in their own repositories, not here.
- PRs target `main`. Never commit to `2.4-develop` (upstream mirror) or `release/N.x` (maintainer backports).
- Upstream Magento is merged into `main` regularly: keep diffs to upstream files minimal; no drive-by reformatting or renames. `git log origin/2.4-develop..main -- <path>` shows Mage-OS-only changes.
- Security issues: follow `SECURITY.md`, never public.

## Commands (from repo root)

```bash
# Unit: --no-extensions is required (Allure fails to load otherwise and PHPUnit exits 1)
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist --no-extensions app/code/Magento/<Module>/Test/Unit

# Integration: needs dev/tests/integration/etc/install-config-mysql.php (copy the .dist)
cd dev/tests/integration && ../../../vendor/bin/phpunit -c phpunit.xml.dist testsuite/Magento/<Module>/...

# Coding standard, as CI runs it (warnings fail too, usually missing docblock/@param)
vendor/bin/phpcs --standard=Magento2 --severity=5 --warning-severity=8 --error-severity=8 <files>

# DI compile, as CI runs it
bin/magento module:enable --all && bin/magento setup:di:compile
```

- Run only the touched modules' suites. CI runs phpcs on changed files, unit/integration tests for Nx-affected modules, DI compile, and Sansec eComscan. Nothing runs phpmd, PHPStan, MFTF, API-functional or JS tests.
- Integration runs reinstall Magento each time (`TESTS_CLEANUP=enabled`). To iterate, copy `phpunit.xml.dist` to gitignored `phpunit.xml` and disable it. Ignore the `TestModule*` copies the bootstrap puts in `app/code/Magento/`.
- The installer suite and `Magento\Test\Integrity\ComposerTest` already fail on `main`; compare before blaming your change.

## Code rules

- Apply the [secure development checklist](https://devdocs.mage-os.org/docs/main/best-practices-for-secure-development) when writing or reviewing code. Check permissions and record ownership on the server. Validate input, preserve CSRF protection, bind SQL values and escape output for its context. Keep secrets out of logs and private data out of shared caches.
- **Backward compatibility:** no changes to public/protected signatures or `@api` interfaces. New constructor deps go last as `?Foo $foo = null` with `$foo ?? ObjectManager::getInstance()->get(Foo::class)`; no other ObjectManager use.
- **PHP 8.3 must work** (CI tests 8.4 only). No property hooks, asymmetric visibility, or `new Foo()->bar()`; guard newer APIs with `PHP_VERSION_ID`.
- **Constructors must be side-effect free.** On PHP 8.4 compiled DI returns lazy ghosts, so constructors run on first use, not at injection. Tests build eagerly and won't catch this. A class that must construct eagerly gets `#[\Magento\Framework\ObjectManager\Attribute\NonLazy]`.
- **New files:** `declare(strict_types=1);` and header `Copyright © Mage-OS. All rights reserved.` / `See COPYING.txt for license details.` Keep Adobe headers on upstream files.
- **New module/theme/language pack:** add to `replace` in root `composer.json`, then `composer update --lock`. Component `composer.json` has no `version`. New third-party dependencies need agreement in an issue first.
- **`db_schema.xml` changes:** regenerate the whitelist with `bin/magento setup:db-declaration:generate-whitelist --module-name=Magento_<Module>`.
- **Check performance** when writing or reviewing code. Look for per-item queries and network calls in loops, plugins and observers. [Load data in bounded batches](https://devdocs.mage-os.org/docs/main/performance-best-practices#content-write-fast-custom-code). Preserve full page caching. Include the store or customer group in cache keys when results vary and invalidate affected entries when data changes.

## Tests (PHPUnit 12)

- When changing access controls, test both allowed and denied requests. For customer-owned records, verify that one customer cannot read or change another customer's data.
- Use attributes: `#[DataProvider('x')]` with `public static` providers. `@dataProvider` annotations are silently ignored. `addMethods()`, `withConsecutive()`, `getMockForAbstractClass()` are gone; use `Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait` (`createPartialMockWithReflection()`, `createInvocationMatcher()`).
- Integration fixtures: prefer `Magento\TestFramework\Fixture` attributes (`#[DataFixture]`, `#[DbIsolation]`, `#[Config]`, ...) over `@magentoDataFixture`.
- Abstract base classes end in `TestCase`, not `Test` (PHPUnit warns, which fails CI).
- If a change can affect performance, [compare it with the base revision](https://devdocs.mage-os.org/docs/main/performance-testing#content-check-a-change-for-regressions) using the same data and cache state. For lists, try one item and a full page. Verify the output and report the workload, results for each revision and any gaps.

## PRs

Maintainers expect the following. If the user asks to skip one, say so before proceeding:
- Search open PRs and issues first; discuss larger changes in an issue.
- Reproduce a bug before fixing it; the PR template asks for the steps.
- Fixes and new logic need tests: `<Module>/Test/Unit/`, `lib/internal/Magento/Framework/<Component>/Test/Unit/`, or `dev/tests/integration/testsuite/Magento/<Module>/`.
- One focused change per PR. Commit subjects are imperative; bodies explain cause and fix.
- Fill every required section of `.github/PULL_REQUEST_TEMPLATE.md`.
- Titles: `Fix #<issue>: <summary>` or `Backport magento/magento2#<pr>: <summary>`; prefix `[4.x]` for release branches. Branches: `fix/<issue>-<slug>`, `feature/<issue>-<slug>`, `chore/<slug>`, `backport/<pr>-<slug>`.
- Keep agent instructions in this file only: no tool-specific copies, no nested agent files under `app/`, `lib/`, `setup/`, `dev/` (they ship in packages).
