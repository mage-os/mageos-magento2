# AGENTS.md

Guidance for AI coding agents working on the `mage-os/mageos-magento2` repository. `CLAUDE.md` and `GEMINI.md` only import this file. It is not part of the Mage-OS distribution and does not apply to store projects.

## What this repository is

- Mage-OS is an independent distribution of Magento Open Source and must stay compatible with existing Magento themes and extensions.
- This is the core itself. Fixes go directly into `app/code/Magento/<Module>`, `lib/internal/Magento/Framework` and `setup/`. Store-project advice such as "never modify core, write a plugin" does not apply.
- The code keeps the `Magento\` namespace and `magento/*` package names. Only the interactive installer uses `MageOS\`.
- `main` is the target for PRs. `release/N.x` are release lines that maintainers backport to. `2.4-develop` mirrors upstream Magento: never commit to it.
- Maintainers regularly merge upstream Magento into `main`. Keep diffs to upstream files small and local: reformatting or renaming code you don't need to touch causes merge conflicts. `git log origin/2.4-develop..main -- <path>` lists the Mage-OS-only changes to a file.
- Features that can live outside the core belong in separate modules, not here.

## Picking up work

- Check that no open PR already covers the issue, and discuss larger changes in an issue first.
- Never report or fix security problems in public: see `SECURITY.md`.
- Reproduce a bug before fixing it and keep the steps: the PR template asks for them.

## Commands

Run everything from the repository root. No local environment is prescribed; CI uses Warden. `supported-services.json` lists the PHP and service versions CI tests.

```bash
# Unit tests: always pass --no-extensions, or the Allure extension fails to load and PHPUnit exits 1
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist --no-extensions app/code/Magento/Sales/Test/Unit

# Integration tests: run from dev/tests/integration and keep the extensions
cp dev/tests/integration/etc/install-config-mysql.php.dist dev/tests/integration/etc/install-config-mysql.php   # set hosts and credentials
cd dev/tests/integration && ../../../vendor/bin/phpunit -c phpunit.xml.dist testsuite/Magento/Sales/Controller/Adminhtml/Order/Creditmemo/GridWithDeletedWebsiteTest.php

# The coding standard gate
vendor/bin/phpcs --standard=Magento2 --severity=5 --warning-severity=8 --error-severity=8 <files>

# DI compilation, run by CI on every push
bin/magento module:enable --all && bin/magento setup:di:compile
```

- Run the suites of the modules you touched, not the whole unit suite. CI does the same.
- `TESTS_CLEANUP` is `enabled` in `phpunit.xml.dist`, so every integration run reinstalls Magento. While iterating, copy it to the gitignored `phpunit.xml` and set it to `disabled`.
- The integration bootstrap copies `_files/Magento/TestModule*` into `app/code/Magento/`. The copies are gitignored; leave them alone.
- Some tests already fail on `main` (the installer suite, `Magento\Test\Integrity\ComposerTest`). Compare with `main` before assuming your change broke them.

## CI on pull requests

- **Coding standard:** the phpcs gate, on the files the PR changes. Warnings fail too, usually a missing docblock or `@param`.
- **Unit and integration tests:** only for the modules Nx marks as affected. The full integration suite runs on manual dispatch only.
- **`setup:di:compile`:** with all modules enabled, so a broken constructor or DI config anywhere fails it.
- **Sansec eComscan:** scans the whole tree.

phpmd, PHPStan, MFTF, API-functional and JavaScript tests exist but no workflow runs them.

## Mage-OS-specific mechanisms

- **Lazy-ghost DI (PHP 8.4+, compiled DI only).** For types the compiler marks as safe, `ObjectManager\Factory\Compiled::create()` returns a lazy ghost, and the constructor runs only on first use. Constructors in `Magento\` or `MageOS\` are trusted, and third-party ones only if the scanner proves them free of side effects.
  - The trap: without compiled metadata, and always in integration tests, objects are built eagerly. A constructor with side effects can pass every test and still misbehave in production. Mark such classes `#[\Magento\Framework\ObjectManager\Attribute\NonLazy]`.
  - Kill switch: `'lazy_object_loading_disabled' => true` in `app/etc/env.php`.
- **Installer** (`bin/magento install`): see `setup/README.md`. Its test conventions are outdated; follow the existing tests. `setup:install` is the non-interactive command.
- **Composer bookkeeping.** A new module, theme or language pack goes into `replace` in the root `composer.json`. A component's `composer.json` has no `version` and requires `magento/framework`. Run `composer update --lock` after editing the root file.

## Code rules

- **Stay backward compatible.** Don't change or remove public or protected methods, signatures or `@api` interfaces. A new constructor dependency goes last, nullable and optional, with a fallback: `?Foo $foo = null` and `$this->foo = $foo ?? ObjectManager::getInstance()->get(Foo::class);`. Use the ObjectManager nowhere else.
- **PHP 8.3 must keep working.** Guard newer APIs with `PHP_VERSION_ID`, and avoid 8.4+ syntax such as property hooks, asymmetric visibility and `new Foo()->bar()` without parentheses.
- **New Composer dependencies** need agreement in an issue first.
- **New PHP files** declare `strict_types=1` and start with `Copyright © Mage-OS. All rights reserved.` and `See COPYING.txt for license details.` Keep the `Copyright <year> Adobe` header of upstream files.
- **`db_schema.xml` changes** need the matching `db_schema_whitelist.json`: `bin/magento setup:db-declaration:generate-whitelist --module-name=Magento_<Module>`.

## Tests

- **PHPUnit 12 uses attributes.** Write `#[DataProvider('provider')]` with a `public static` provider. Docblock annotations such as `@dataProvider` are ignored, and the test fails with `ArgumentCountError`. `addMethods()`, `withConsecutive()` and `getMockForAbstractClass()` no longer exist.
- **`MockCreationTrait`** (`Magento\Framework\TestFramework\Unit\Helper`) fills the gaps: `createPartialMockWithReflection($class, $methods)` for methods a class doesn't declare, and `createInvocationMatcher('once')` for matchers from a static data provider.
- **Locations:** unit tests in `<Module>/Test/Unit/…`, or `lib/internal/Magento/Framework/<Component>/Test/Unit/…`. Integration tests in `dev/tests/integration/testsuite/Magento/<Module>/…`.
- **Integration fixtures:** new tests use the attributes in `Magento\TestFramework\Fixture\` (`#[DataFixture]`, `#[AppArea]`, `#[DbIsolation]`, `#[AppIsolation]`, `#[Config]`). Legacy `@magentoDataFixture` scripts still work.
- **Abstract base classes** are named `…TestCase`, not `…Test`. PHPUnit 12 warns about abstract `*Test.php` classes, and the warning fails CI.

## Commits and pull requests

- One focused change per PR, opened against `main` from a fork. Complete every required section of `.github/PULL_REQUEST_TEMPLATE.md`.
- Titles are `Fix #<issue>: <summary>` or `Backport magento/magento2#<pr>: <summary>`, with a `[4.x]` prefix for a release branch. Branches are `fix/<issue>-<slug>`, `feature/<issue>-<slug>`, `chore/<slug>` or `backport/<upstream-pr>-<slug>`.
- Bug fixes and new logic come with tests. Commit subjects are plain imperative sentences, and the body explains the cause and the fix.

## About these instructions

- `AGENTS.md` is the only place for shared agent instructions. No tool-specific copies (`.cursorrules`, `.github/copilot-instructions.md`, …) and no nested agent files below `app/`, `lib/`, `setup/` or `dev/`, which ship in Composer packages.
- Personal instructions belong in your tool's user settings or a gitignored `CLAUDE.local.md` or `AGENTS.local.md`.
