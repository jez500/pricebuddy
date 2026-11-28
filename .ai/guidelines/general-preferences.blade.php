## Approach to tasks

* Favour TDD when completing tasks, usually a test class exists for the task already, assume you have
  to make one if it doesn't exist.
* Use phpunit style OO formatting when creating new tests.
* After each major task, provide evidence of the test passing.
* If the playwright mcp is available, use it! the base url is `http://price-buddy.lndo.site/admin`, login
  email: `test@test.com`, password: `password`. If user doesn't exist, seed UserSeder. Important for:
  * Debugging
  * Task completion evidence
  * Base line testing
* If the laravel mcp is available, use it!
* If your test touches the database at all, use RefreshDatabase trait.

## Coding standards and static analysis

* This project uses [pun](https://punphp.com/docs) for formatting, linting and static analysis. Its config is `pun.toml`.
* Do not run Pint, Rector or PHPStan. Pun replaces them.
* After you edit PHP files, run `lando pun check --fix`. It formats the code and applies lint fixes.
* Before you commit, run `lando pun check`. It must pass without errors. CI runs the same check.
* `pun check --fix` does not fix static analysis errors. Fix them in the code.

## Post task completion

* Run `lando pun check --fix && lando pun check` and fix every error it reports.
* Run all tests in parallel `lando artisan test --parallel`

## Documentation

* Documentation files for this project are found in `ls docs/docs/*.md` (from project root)
* You should consult these docs if you require more context about the project and its functionality
* For development tasks, such as local setup, coding standards, tests, Docker image builds and releases, read `docs/docs/development.md` first
* You should check if the documentation needs creating or updating after completing major tasks
* All exposed API routes must be documented via scramble

## Environment preferences

* If a `guidelines.local.md` file exists, read it now! It may contain instructions for running
  commands in this environment.
