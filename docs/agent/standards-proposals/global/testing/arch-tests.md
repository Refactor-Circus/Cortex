---
key: testing/arch-tests
action: amend
kind: architectural
from_spec: 2026-12-11-0457-cortex-owned-virtual-agents
rationale: "The only failure that reached a human after approval was a source-scanning arch test that compared native paths and failed on Windows CI; the gate runs on macOS only, so nothing but a written rule catches this class of bug before the PR. The same test file also shipped a rule that could never pass because a message was passed as a second `toContain()` needle. Both pitfalls apply to any package that writes source-scanning arch rules, so the rule belongs in the shared arch-tests standard."
evidence:
  - "post-mortem root cause standards_gap: tests/Arch/PublicationCacheKeyTest.php passed the gate on macOS and failed on Windows CI (native path separators), fixed by hand after PR #31 opened (run wf_1f8ad37d note, human_review_delta)"
  - "/Users/jay/Projects/packages/Cortex--2026-12-11-0457-cortex-owned-virtual-agents-record/tests/Arch/PublicationCacheKeyTest.php line 43: the fix normalises DIRECTORY_SEPARATOR when keying sources"
  - "build.md 'Group 4 (retry)': the owner-key rule always failed because Pest's toContain() is variadic and the failure message was read as a second needle; fixed in 759a979 with toBeTrue($message)"
---

# Arch Tests

Architectural rules are executable: every package has a `tests/ArchTest.php` that enforces them, rather than leaving them to review.

## Baseline

Every package runs the PHP and security presets, the shared suite preset, and the global bans:

```php
arch()->preset()->php();
arch()->preset()->security();
arch()->preset()->{suitePreset}();

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect('{Vendor}\{Package}')
    ->toUseStrictTypes();
```

- Every PHP file declares `strict_types=1`. `env()` is read only in config; code reads `config()` ([[configuration]]).
- An exception to a preset is scoped to the one class that needs it (`->ignoring(Foo::class)`) with a comment saying why, never a blanket opt-out.
- The shared preset is registered from `tests/Pest.php`, never from an autoloaded file: Composer may load it before Pest's functions exist.

## Package rules

Each package adds the rules that enforce the standards it follows. Each rule collects violations and expects the list to be empty, so a failure names the offending class:

- Models extend Eloquent's `Model` and end in `Model` ([[models]], [[naming]]).
- Actions take Data objects, not arrays; every Data input declares its rules ([[data-objects]]).
- Every action dispatches its starting and finished event pair, and writes only inside a transaction ([[actions-events]]).
- Every model fires an event for every lifecycle hook ([[lifecycle-events]]).
- Tables are named through the package's table-name map, never as literals in `src` or migrations ([[migrations]]).
- Every model has a policy in the config ([[authorization]]).
- Requests validate with the Data rules and never call `Data::from()`; every request declares its own `persist()`, and controllers make no database calls ([[request-persist]]).

```php
arch('every action dispatches a starting and a finished event')
    ->expect(fn (): array => actionEventGaps($actionFiles))
    ->toBeEmpty();
```

A new architectural standard is not done until it has a rule here.

## Source scans

A rule that reads source files gives the same answer on every OS and names its offender when it fails.

- Key and compare files by their path relative to the package root with `/` separators: normalise `DIRECTORY_SEPARATOR` before comparing or printing. On Windows the iterator yields `src\Support\...`, which a literal `'src/Support/...'` never matches.
- Put the failure message in the expectation's message argument (`toBe($expected, $message)`, `toBeTrue($message)`, `toBeEmpty($message)`). Never pass it after the needle of `toContain()`: that matcher is variadic, so the message becomes a second needle and the rule always fails.

```php
$path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));

expect(str_contains($arguments, 'owner_key'))
    ->toBeTrue("{$path} builds a key without the owner key");
```

## Reference implementation (Refactor Circus)

`RefactorCircus\Standards\Pest\ArchPreset::register()` (in `tests/Pest.php`) adds `arch()->preset()->refactorCircus()`: strict types and no `env()` across the package's `RefactorCircus\` namespaces. `RefactorCircus\Keystone\Testing\Arch` supplies the violation finders: `domainClasses()`, `dataWithoutRules()`, `actionEventGaps()`, `writesOutsideTransactions()`, `modelEventGaps()`, `modelsWithoutPolicies()` and `literalTableNames()`.
