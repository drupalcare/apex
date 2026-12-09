<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Security;

/**
 * The one allowlist check for a CSS keyword taken from config.
 *
 * A select cannot post anything else, but it is not the only writer: config
 * import, `drush cset`, migrations and REST reach the same key, and the
 * schema's `Choice` constraints are not enforced on `$config->save()` (no
 * mapping in this tree is `FullyValidatable`). Stored values are concatenated
 * into a `<style>` block verbatim, where `solid}html{display:none` closes the
 * rule and opens a new one, so the guard belongs at render.
 *
 * The allowed set is a parameter because the suite's sets differ by design
 * (`apex_animation` offers four keywords, `apex_style` adds `none`,
 * `apex_form` offers all nine). This service owns the rule: an exact,
 * case-sensitive member of the caller's set, or the caller's known-safe
 * fallback. Callers pass the same list their form `#options` are built from.
 *
 * @see \Drupal\apex\Service\Security\CssColorSanitizerInterface
 * @see \Drupal\apex\Service\Security\CssDimensionSanitizerInterface
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface CssKeywordSanitizerInterface {

  /**
   * Returns the value when it is an allowed keyword, else the fallback.
   *
   * @param mixed $value
   *   The raw stored value. Anything that is not a string in $allowed —
   *   including NULL, an array, or a string carrying a CSS payload — yields
   *   the fallback.
   * @param list<string> $allowed
   *   The exact set of keywords this sink accepts, normally the keys of the
   *   form `#options` that write the setting.
   * @param string $fallback
   *   A known-safe keyword returned when $value is not allowed. It is not
   *   re-checked against $allowed: it is the module's own default, not
   *   untrusted input.
   *
   * @return string
   *   An allowed keyword, or $fallback.
   */
  public function sanitize(mixed $value, array $allowed, string $fallback): string;

}
