# Apex PHPCS Standard

This folder contains APEX's custom PHPCS sniffs: the Recursive Domain Guard
pattern, library naming, translatable-string safety, and dependency injection.

## Installation

1. Ensure `squizlabs/php_codesniffer` is installed (typically via Composer).
2. Point PHPCS at this standard:

```bash
# From project root
vendor/bin/phpcs --standard=modules/apex/phpcs.xml modules/apex/
```

Or reference it from your project's `phpcs.xml`:

```xml
<rule ref="./modules/apex/phpcs/Apex/ruleset.xml"/>
```

## Sniffs

### Arrays/RecursiveDomainGuardSniff (Error)

Requires `is_string($key)` guard for foreach loops using `$key => $value` where
the key is used semantically (passed to string functions or methods).

**Detected patterns:**

- Key passed to `str_starts_with()`, `strlen()`, `substr()`, etc.
- Key passed to method calls (`$this->method($key)`)

**Fix:** Add scalar gate at start of loop body:

```php
foreach ($data as $key => $value) {
  if (!is_string($key)) {
    continue;
  }
  // Safe to use $key as string
}
```

### Arrays/StructuralGateSniff (Warning)

Warns if a foreach loop iterating Form/Render API arrays likely needs a guard
for metadata keys beginning with `#`.

**Detected patterns:**

- Variables named `$form`, `$element`, `$build`, `$render`, `$variables`,
  `$attachments`
- Method calls like `getValues()`, `getUserInput()`, `getRenderArray()`

**Fix:** Add structural gate after scalar gate:

```php
foreach ($form as $key => $value) {
  if (!is_string($key)) {
    continue;
  }
  if ($key !== '' && $key[0] === '#') {
    continue;
  }
  // Safe semantic logic
}
```

### Objects/NoStaticServiceCallSniff (Error)

Errors on any `\Drupal::` static inside a class, trait or enum under a `src/`
directory. A static container fetch hides the dependency from the constructor,
so the class cannot be unit-tested without a container and `services.yml` no
longer records what it needs.

**Scoped to `modules/apex/**`** via an `include-pattern` in `ruleset.xml`.
Measured 2026-08-20 before scoping: tree-wide it reported 145 errors in 39
files: 115 in `modules/contrib` (FROZEN), 29 in `modules/apex_builder`
(separate lane) and 1 in `modules/v2`. `modules/apex` and `themes/` were
already at zero.

**Why it exists: the upstream near-miss does not cover us.**
`DrupalPractice.Objects.GlobalDrupal` fires only when the class extends one of
12 named base classes, is registered in the module's own `services.yml`, or
implements `ContainerInjectionInterface` (`GlobalDrupalSniff.php:99-104`). It
also returns early for every *static* method (`:83-87`), and it reports a
**warning** (`:105`), which `phpcs -n` in the pre-commit hook discards
outright. So it could never block a commit even where it applies.

**Exemptions:**

- `create()` / `createInstance()` bodies, where core hands a class the
  container by design.
- Procedural files: `*.module`, `*.theme`, `*.install`, `*.profile`, `*.inc`.
- Anything outside a `src/` directory, and anything under `tests/`.

**Not exempt, deliberately:** a static method that is not a factory, and a
config entity method. Those are real no-container contexts, so they take an
explicit annotation that names the reason:

```php
// A config entity is constructed by its storage handler, not by the
// container, so there is no constructor to inject into.
// phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
$this->changed = \Drupal::time()->getRequestTime();
```

Pinned by `modules/apex/tests/src/Unit/Phpcs/NoStaticServiceCallSniffTest.php`,
which pairs every exemption with a must-flag case so a sniff that has stopped
matching cannot pass by staying quiet. Mutation-probed 2026-08-20: disabling
the sniff turns 4 of its 6 tests red.

## Running Checks

```bash
# Check APEX codebase
vendor/bin/phpcs --standard=modules/apex/phpcs.xml modules/apex/

# Auto-fix where possible
vendor/bin/phpcbf --standard=modules/apex/phpcs.xml modules/apex/
```

## Documentation

These sniffs enforce the Recursive Domain Guard Pattern documented in:

- the [APEX documentation hub](https://apex.flashwebcenter.com), under
  *Architecture -> Recursive Domain Guard* (Core Rules C1-C3)

<!-- Previously `../../docs/architecture/recursive-domain-guard.md` and
     `../../ARCHITECTURE.md`. Both are `export-ignore`d, so both 404'd for
     anyone reading the released package. -->
