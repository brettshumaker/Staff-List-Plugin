# Tests

PHPUnit integration tests that run Simple Staff List inside a real WordPress install with a real database. They're dev tooling only: the deploy copies `trunk/`, so nothing here ships.

## Set up (once)

You need PHP 7.4 or newer, [Composer](https://getcomposer.org/), and MySQL or MariaDB. On a Mac with Homebrew:

```sh
brew install php composer mariadb
brew services start mariadb

# A database user that can only touch the test databases.
mariadb -e "CREATE USER 'wp_tests'@'localhost' IDENTIFIED BY 'wp_tests';
            CREATE USER 'wp_tests'@'127.0.0.1' IDENTIFIED BY 'wp_tests';
            GRANT ALL ON \`wordpress\_test%\`.* TO 'wp_tests'@'localhost';
            GRANT ALL ON \`wordpress\_test%\`.* TO 'wp_tests'@'127.0.0.1';"
```

Then, from the repository root:

```sh
composer install
composer test:install          # downloads the latest WordPress into .wp-tests/ and creates the test database
```

The test database (`wordpress_test`) is emptied on every run. Never point the tests at a database you care about.

To use different database settings, set `WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASS` or `WP_TESTS_DB_HOST` when you run both `composer test:install` and `composer test`.

## Run

```sh
composer test                                  # everything
vendor/bin/phpunit --filter Shortcode          # one class or test, by name
vendor/bin/phpunit --group export              # one group
composer test:install -- 6.9.12                # switch to another WordPress version
```

## How the tests are written

**They pin down what the plugin does today.** The rule for the back-compat contract is that existing sites keep working the same way after an update, so most tests describe current behavior, oddities included. If a change makes one fail, either the change broke something, or it's an intended change and the test is updated in the same commit (with a changelog line, if the output changed).

**Tests never change plugin code to pass.** When a test finds something that looks like a real bug, the test describes the *correct* behavior and is tagged `@group known-bug`. Those tests are skipped by default (see `phpunit.xml.dist`) so the suite stays green. Run them with:

```sh
vendor/bin/phpunit --group known-bug
```

When the bug is fixed, remove the tag in the same commit as the fix, so the test guards it from then on.

Security problems are the exception: don't commit a test that exposes an unreleased security issue. Add it with the fix, following the disclosure rule.

### Shortcode snapshots

`test-shortcode-snapshots.php` renders `[simple-staff-list]` for every attribute, both CSS modes and two templates, and compares each result with a saved file in `tests/phpunit/snapshots/`. This is the automated form of `tools/snapshot.php`.

If you change the output on purpose, regenerate the files and review the diff before committing:

```sh
composer test:update-snapshots
git diff tests/phpunit/snapshots
```

Every difference should match a changelog line.

### Layout

- `bootstrap.php`: loads WordPress's test library, then the plugin, then runs its activation.
- `wp-tests-config.php`: database and path settings (read from the environment).
- `phpunit/includes/class-sslp-unit-test-case.php`: the base test cases (`SSLP_UnitTestCase`, and `SSLP_Ajax_UnitTestCase` for admin-ajax handlers) and shared helpers such as `create_staff_member()`, `render_shortcode()`, `render_admin_page()` and `use_pretty_permalinks()`.
- `phpunit/tests/test-*.php`: the tests, one file per area (shortcode, shortcode internals, saving, admin screens and pages, each Ajax handler, lifecycle, post type, templates, hook wiring, the autoloader and old class names, the field registry, settings, upgrades and the output switch, and slash handling).
- `phpunit/snapshots/`: saved shortcode output.
- `phpunit/fixtures/`: other expected values, such as the default CSS and the Staff Member Info meta box markup (`field-registry/`, captured from the code before the field registry), and the Options and Templates pages as they were before 3.0 (`settings/`). `shortcode-filters/` holds every filter call the shortcode made before 3.0's tag registry, with its exact arguments, and the matching output. Unlike the snapshots, these are never regenerated: if they differ, the filters' arguments changed. `slash-handling/` holds database states built by 2.2.8's own code (the activator and the Templates and Options pages, with quotes, apostrophes, backslashes and CSS escapes in every setting): what 2.2.8 stored, what it read back, and what it showed. They were recorded on 2.2.8 with `phpunit/recorders/test-record-2-2-8-slash-states.php` (its header says how) and are never regenerated either.
- `phpunit/recorders/`: code that recorded fixtures on an older release. Not part of the test suite.

## On GitHub

`.github/workflows/tests.yml` runs on every pull request, every push to `main` or `release/3.0`, and by hand from the Actions tab. It runs these checks:

- PHPUnit on the latest WordPress with PHP 7.4 to 8.5, plus the oldest supported WordPress (6.5) on PHP 7.4. The newest PHP also runs, but its failures don't fail the run.
- A coverage run (PHP 8.4 with PCOV). The summary is in the job log, and the HTML report is attached to the run as `coverage-report`. Locally, `composer test:coverage` does the same if PCOV or Xdebug is installed.
- "PHP 7.4+ compatibility", on PHP 7.4: PHPCompatibility (`composer lint:compat`), then `php -l` on every file in `trunk/`. PHPCompatibility 9.x has no sniffs for anything after PHP 7.4, so the `php -l` step is what catches newer syntax such as `match` or `?->`.
- PHPStan at level 0 on `trunk/` (`composer lint:phpstan`), with `phpVersion` set to 7.4. That's what catches PHP 8 functions, union types, named arguments and promoted properties. Findings that predate PHPStan are listed in `phpstan-baseline.neon`; new code must pass without adding to it. If a change fixes a listed finding, run `composer lint:phpstan-baseline` and commit the smaller baseline.
- Neither tool checks WordPress functions against "Requires at least" (6.5). PHPStan's WordPress stubs are for the latest WordPress and can't be pinned that old. Check the `@since` of any WordPress function you add (see `docs/testing-a-release.md`), and the "WP 6.5" PHPUnit job catches it if the tests reach that code.

Branch protection on `main` and `release/3.0` lists which of these must pass before merging.

The deploy workflow (`main.yml`) runs the same tests first and only deploys if they pass.
