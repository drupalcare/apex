<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Css;

/**
 * Contract for injecting CSS strings as inline style tags.
 *
 * Standardizes injecting dynamic CSS into the page head via
 * hook_page_attachments(_alter).
 *
 * @package Drupal\apex\Service\Css
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ApexInlineCssInjectorInterface {

  /**
   * Injects a CSS string as an inline <style> tag in the page head.
   *
   * Produces a render element equivalent to:
   * @code
   * $attachments['#attached']['html_head'][] = [
   *   [
   *     '#type' => 'html_tag',
   *     '#tag' => 'style',
   *     '#value' => Markup::create($css),
   *     '#attributes' => ['data-apex-module' => 'feature'],
   *   ],
   *   'apex_module_feature',
   * ];
   * @endcode
   *
   * Empty CSS strings are silently ignored (no empty style tags).
   *
   * @param array<string, mixed> &$attachments
   *   The attachments array from hook_page_attachments(_alter).
   * @param string $css
   *   The CSS string to inject. Skipped if empty.
   * @param string $module
   *   The module name (e.g. 'apex_font'). Used in the data attribute.
   * @param string $feature
   *   The feature name (e.g. 'typography'). Used in the data attribute
   *   and combined with module for the unique head element key.
   * @param string|null $layer
   *   Optional cascade layer short name (e.g. 'layout', 'components').
   *   When provided the injected CSS is wrapped in
   *   `@layer apex.<layer> { … }` so it participates in the APEX
   *   cascade-layer system. Pass NULL for CSS that must sit outside
   *   all layers (e.g. escape-hatch user overrides).
   *
   * @throws \InvalidArgumentException
   *   When $css contains a `</style` sequence, which would close the
   *   element. The value is emitted verbatim -- core does not filter a
   *   Markup `#value` -- so a caller is responsible for sanitizing
   *   anything config-supplied or user-supplied BEFORE calling this.
   *   The check here is the choke point, not a substitute for that.
   */
  public function inject(
    array &$attachments,
    string $css,
    string $module,
    string $feature,
    ?string $layer = NULL,
  ): void;

}
