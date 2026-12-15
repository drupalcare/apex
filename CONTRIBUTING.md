# Contributing to APEX (module-specific patterns)

Thanks for contributing! APEX is a Drupal 11.3+ design system and runtime engine
powering the APEX theme and its sub-modules.

**Canonical project docs and architecture rules:**
the [APEX documentation hub](https://apex.flashwebcenter.com).

<!-- These three links used to be repo-relative (`../../../docs/...`). They
     resolved in the development checkout and 404'd in the released package,
     because `/docs` is `export-ignore`d by design (see `.gitattributes`). A
     link that only works for the maintainer is worse than no link: a reviewer
     cannot tell it was ever meant to point somewhere real. -->

This file documents **APEX-specific patterns** (e.g. recursive domain guard)
used in this module tree.

---

## Mandatory: Recursive Domain Guard Pattern

APEX uses deep recursive walkers across Drupal Form API, Render API, and Config
structures.

Drupal transport trees contain mixed domains:

- **Semantic keys** - String identifiers like `color__header_background`
- **Render metadata keys** - Prefixed with `#` (`#type`, `#attributes`)
- **Numeric structural indexes** - Integer keys from sequences/checkboxes

### Rule

> **No semantic logic may run until both scalar type and structural domain are
> validated.**

### Required Pattern

```php
foreach ($data as $key => $value) {

  // Scalar gate
  if (!is_string($key)) {
    if (is_array($value)) {
      $this->recurse($value, $context);
    }
    continue;
  }

  // Structural domain gate (for Form/Render arrays)
  if ($key !== '' && $key[0] === '#') {
    continue;
  }

  // Semantic logic here (SAFE)

  if (is_array($value)) {
    $this->recurse($value, $context);
  }
}
```

### Forbidden

- Casting keys to string (`(string) $key`)
- Weakening method type signatures (`string $key` → `mixed $key`)
- Applying semantic prefix logic to numeric keys or `#` keys

**Violations are treated as architecture defects.**

---

## Code Style

APEX follows Drupal coding standards with additional requirements:

### PHP Requirements

- `declare(strict_types=1);` in every file
- All service classes must be `final`
- Constructor property promotion with `readonly`
- Interface-first design (create interface before implementation)
- OOP hooks with `#[Hook]` attribute (Drupal 11.1+)

### Configuration Keys

All settings must follow the naming convention:

```
{module_suffix}__{feature}[_{type}]
```

Example: `color__header_background`, `style__reading_mode_list`

---

## Local Checks

### Run the pre-push check

`scripts/pre-push-check.sh` runs what drupal.org CI runs on the files you
changed: phpcs with `phpcs.xml`, PHPStan 2 with `phpstan.neon`, the Unit guard
tests, and `UntouchedSaveStoresNothingTest` when a config schema or settings
form changed. Run it before you commit, and link it as the `pre-push` hook so
a push that would fail CI stops on your machine.

```bash
git config apex.drupalRoot /path/to/drupal   # its web/modules/contrib/apex links to this clone
git config apex.phpstan /path/to/phpstan     # optional: PHPStan 2 (default ~/.composer/vendor/bin/phpstan)
git config apex.simpletestBaseUrl http://site.test
bash scripts/pre-push-check.sh --tree
```

### Run PHPCS

```bash
# From modules/apex directory
./vendor/bin/phpcs --standard=phpcs.xml .
```

### Fix Automatically

```bash
./vendor/bin/phpcbf --standard=phpcs.xml .
```

### Run PHPStan

```bash
./vendor/bin/phpstan analyse -l 8 .
```

---

## Pull Request Checklist

Before submitting a PR, ensure:

- [ ] All `foreach ($x as $key => $value)` loops have scalar gate
- [ ] Methods receiving `$key` have `string` type hint
- [ ] Structural gate present when walking Form/Render arrays
- [ ] Docblock documents the Recursive Domain Guard Pattern
- [ ] No type casting or coercion
- [ ] CSS values validated before output
- [ ] Cache metadata includes config tags
- [ ] `declare(strict_types=1);` present
- [ ] PHPCS passes with no errors
- [ ] `bash scripts/pre-push-check.sh --tree` passes
- [ ] A new theme setting has a schema default and is dropped while it equals
      that default (`apex.form.settings_default_dropper`), so an untouched save
      stores nothing

---

## Architecture Rules

See [ARCHITECTURE.md](ARCHITECTURE.md) for the complete rule hierarchy:

### Core Rules (C1-C5) - Apply Everywhere

- **C1:** Recursive Domain Guard
- **C2:** Scalar Validation
- **C3:** Structural Domain Gate
- **C4:** No Type Coercion
- **C5:** Domain Docblocks

### Theme Rules (T1-T7) - Inherit Core

- **T1:** Render Array Domain Gate
- **T2:** CSS Token Validation
- **T3:** Dynamic Asset Safety
- **T4:** Region Variable Integrity
- **T5:** Twig Semantic Isolation
- **T6:** Accessibility Contract
- **T7:** Performance Boundary

---

## Getting Help

- The architecture notes, implementation guidelines and the longer
  recursive-domain-guard guide (`docs/guides/recursive-domain-guard.md`) live
  in the `docs/` directory of the APEX git repository. They are not part of
  the release package.
