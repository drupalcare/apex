<?php

declare(strict_types=1);

namespace Drupal\apex_table\Render;

use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Markup;
use Drupal\Core\Security\TrustedCallbackInterface;

/**
 * Gives tables inside formatted text the responsive scroll wrapper.
 *
 * `table__responsive_on` ("Responsive horizontal scroll") wraps every table
 * Drupal or Views renders, through the table templates. A table an editor
 * typed into a text field never reaches those templates, so on a phone it
 * pushed the whole page sideways (measured 2026-10-23 on 15 Guide pages).
 * This wraps each such table in the same markup the template prints, so the
 * same CSS applies and the table keeps its own full-width layout.
 */
final class ContentTableWrapper implements TrustedCallbackInterface {

  /**
   * The wrapper classes table.html.twig prints for a responsive table.
   */
  private const WRAPPER_CLASSES = 'apex-table__wrapper apex-table__wrapper--scroll apex-responsive';

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['postRender'];
  }

  /**
   * Post-render callback: wraps each table not already wrapped.
   *
   * @param string|\Stringable $markup
   *   The rendered text.
   * @param array<string, mixed> $element
   *   The render element (unused).
   *
   * @return string|\Stringable
   *   The text with its tables wrapped, or unchanged when it has none.
   */
  public static function postRender(string|\Stringable $markup, array $element): string|\Stringable {
    $html = (string) $markup;
    if (stripos($html, '<table') === FALSE) {
      return $markup;
    }

    $dom = Html::load($html);
    $changed = FALSE;
    foreach (iterator_to_array($dom->getElementsByTagName('table')) as $table) {
      $parent = $table->parentNode;
      if ($parent instanceof \DOMElement
        && str_contains(' ' . $parent->getAttribute('class') . ' ', ' apex-table__wrapper ')) {
        continue;
      }
      $wrapper = $dom->createElement('div');
      $wrapper->setAttribute('class', self::WRAPPER_CLASSES);
      $parent->replaceChild($wrapper, $table);
      $wrapper->appendChild($table);
      $changed = TRUE;
    }

    return $changed ? Markup::create(Html::serialize($dom)) : $markup;
  }

}
