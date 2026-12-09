<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Css;

use Drupal\Core\Render\Markup;

/**
 * Injects CSS strings as inline style tags in the page head.
 *
 * Each injected style tag carries a data attribute for DevTools
 * identification.
 *
 * @package Drupal\apex\Service\Css
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexInlineCssInjector implements ApexInlineCssInjectorInterface {

  /**
   * Cascade layer ladder, emitted once per response in its own tag.
   *
   * Drupal renders html_head items before CSS <link> tags, so inline
   * `@layer apex.X { ... }` would be parsed before the ladder in
   * `apex-layers.css` and fix the wrong order. The ladder is therefore
   * declared inline, ahead of every inline layered block.
   *
   * Must stay in sync with modules/apex/css/base/apex-layers.css.
   *
   * @see self::ensureLadder()
   */
  private const LAYER_LADDER = '@layer apex.reset,apex.tokens,apex.base,'
    . 'apex.layout,apex.theme,apex.components,apex.settings,'
    . 'apex.schemes,apex.region-colors,apex.region-backgrounds,'
    . 'apex.utilities,apex.subtheme;';

  /**
   * The html_head key the ladder tag is stored under.
   *
   * Core's HtmlResponseAttachmentsProcessor::processHtmlHead() builds
   * `$head[$key] = $data`, so entries sharing this key collapse to one tag.
   */
  private const LADDER_KEY = 'apex_layer_ladder';

  /**
   * The only sequence that can escape an inline style element.
   *
   * End tag only, deliberately: an HTML parser treats `<style` inside a style
   * element as inert text, and only `</style` ends it. Generated CSS carries
   * comment banners, so banning the opening form would risk refusing valid
   * style sheets for no security gain.
   *
   * Borrowed from `CssClassValidator::DANGEROUS_PATTERNS`. Unlike that class,
   * a CSS string is one unit with nothing to salvage, so the refusal below is
   * loud.
   */
  private const STYLE_CLOSE_PATTERN = '/<\/\s*style/i';

  /**
   * {@inheritdoc}
   */
  public function inject(
    array &$attachments,
    string $css,
    string $module,
    string $feature,
    ?string $layer = NULL,
  ): void {
    if ($css === '') {
      return;
    }

    // Fail closed at the choke point. $css goes to Markup::create() below,
    // and core's HtmlTag::preRenderHtmlTag() assigns a MarkupInterface
    // #value to #markup unfiltered (only non-Markup reaches
    // Xss::filterAdmin()), so it is emitted verbatim inside <style>.
    //
    // Throws rather than drops: an unsanitized value is the caller's defect,
    // and a silent drop would look like a feature that quietly stopped.
    if (preg_match(self::STYLE_CLOSE_PATTERN, $css) === 1) {
      throw new \InvalidArgumentException(sprintf(
        'CSS from %s/%s contains a </style sequence, which would close the '
        . 'element. Sanitize the value where it enters, not here.',
        $module,
        $feature,
      ));
    }

    $key = $module . '_' . $feature;
    $dataAttr = 'data-' . str_replace('_', '-', $module);

    // Wrap in the caller's cascade layer (unlayered CSS would beat every
    // layered rule); the ladder is emitted once in its own tag ahead.
    if ($layer !== NULL && $layer !== '') {
      $this->ensureLadder($attachments);
      $css = '@layer apex.' . $layer . '{' . $css . '}';
    }

    $attachments['#attached']['html_head'][] = [
      [
        '#type' => 'html_tag',
        '#tag' => 'style',
        '#value' => Markup::create($css),
        '#attributes' => [
          $dataAttr => $feature,
        ],
      ],
      $key,
    ];
  }

  /**
   * Adds the layer ladder tag, ahead of every inline layered block.
   *
   * Safe to call on every injection:
   * - It cannot duplicate: `processHtmlHead()` keys its output as
   *   `$head[$key] = $data`, so one tag reaches the page.
   * - It cannot land late: `Renderer::doRender()` sorts children by weight
   *   (`Element::children($elements, TRUE)`), so a weight far below 0 puts
   *   it before every other html_head item. A late ladder would silently fix
   *   the wrong order.
   *
   * @param array<string, mixed> $attachments
   *   The render array to attach to.
   */
  private function ensureLadder(array &$attachments): void {
    $attachments['#attached']['html_head'][] = [
      [
        '#type' => 'html_tag',
        '#tag' => 'style',
        '#value' => Markup::create(self::LAYER_LADDER),
        '#weight' => -1000,
        '#attributes' => [
          'data-apex-layers' => 'ladder',
        ],
      ],
      self::LADDER_KEY,
    ];
  }

}
