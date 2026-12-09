<?php

declare(strict_types=1);

namespace Drupal\apex_form\Editor;

/**
 * The one owner of the APEX content styles an author applies in CKEditor 5.
 *
 * Each style is `{label, element, classes}`: the label CKEditor 5's Style
 * dropdown shows, the one HTML element it applies to, and the classes it
 * adds. Where apex_theme already styles a pattern, the style applies the
 * theme's own class and adds nothing (rule 31): THEME_CLASSES names them.
 * Every other class starts with CLASS_PREFIX and is painted by
 * css/components/apex-form-content.css, from tokens only.
 * ContentStyleVocabularyDriftTest fails when a class has no rule, a rule has
 * no style, or a theme class no longer exists in apex_theme.
 *
 * Styles in a family share a base class (`apex-form-callout`, `button`) and
 * add one modifier. That toggles cleanly in CKEditor 5 (47.6.3, core's
 * vendored build): a style counts as active only when the element has ALL its
 * classes (StyleUtils::hasAllClasses()), and removing one keeps every class
 * another active style still uses (StyleCommand, the class filter applied
 * before removeModelHtmlClass()).
 *
 * A callout's status color is an extra cue only; the meaning is carried by a
 * leading bold label ("Warning:"), which the accessibility helper
 * (js/apex-form-ckeditor5-a11y.js) asks for when it is missing (WCAG 1.4.1).
 *
 * Core's Style plugin is the mechanism (rule 26); nothing here writes a text
 * format. The installer that offers these styles on a format is a separate
 * step and reads ckeditor5Styles().
 *
 * @see \Drupal\apex_form\Hook\ApexFormContentHooks
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexContentStyles {

  /**
   * Every class apex_form paints starts with this prefix.
   *
   * ApexFormContentHooks attaches the style sheet only to markup containing it.
   */
  public const CLASS_PREFIX = 'apex-form-';

  /**
   * The library that paints the apex_form classes.
   */
  public const LIBRARY = 'apex_form/content-styles';

  /**
   * The callout family's base class; the accessibility helper reads it.
   */
  public const CALLOUT_CLASS = 'apex-form-callout';

  /**
   * Classes apex_theme owns and styles; a style applies them as they are.
   *
   * Class => where apex_theme paints it, and why it is reused.
   *
   * @var array<string, string>
   */
  public const THEME_CLASSES = [
    'apex-text-lead' => 'apex_theme css/base/apex-base.css `.apex-page .apex-text-lead`: one type-scale step up, following the typography setting.',
    'apex-text-small' => 'apex_theme css/base/apex-base.css `.apex-page .apex-text-small`: the small text step in the full text color, so contrast stays the region text pair.',
    'button' => 'apex_theme css/base/apex-base.css `.apex-page .button`: the region button pair, padding, radius, hover, focus ring and forced-colors handling.',
  ];

  /**
   * The styles, keyed by a stable machine name, in dropdown order.
   *
   * Labels are English source strings: core stores them in the editor's
   * config, where config translation translates them.
   *
   * @var array<string, array{label: string, element: string, classes: list<string>}>
   */
  public const STYLES = [
    'lead' => [
      'label' => 'Lead paragraph',
      'element' => 'p',
      'classes' => ['apex-text-lead'],
    ],
    'callout_info' => [
      'label' => 'Callout: info',
      'element' => 'p',
      'classes' => ['apex-form-callout', 'apex-form-callout--info'],
    ],
    'callout_success' => [
      'label' => 'Callout: success',
      'element' => 'p',
      'classes' => ['apex-form-callout', 'apex-form-callout--success'],
    ],
    'callout_warning' => [
      'label' => 'Callout: warning',
      'element' => 'p',
      'classes' => ['apex-form-callout', 'apex-form-callout--warning'],
    ],
    'callout_danger' => [
      'label' => 'Callout: danger',
      'element' => 'p',
      'classes' => ['apex-form-callout', 'apex-form-callout--danger'],
    ],
    'button_link_primary' => [
      'label' => 'Button link: primary',
      'element' => 'a',
      'classes' => ['button'],
    ],
    'button_link_secondary' => [
      'label' => 'Button link: secondary',
      'element' => 'a',
      'classes' => ['button', 'apex-form-button-link--secondary'],
    ],
    'text_accent' => [
      'label' => 'Text: accent',
      'element' => 'p',
      'classes' => ['apex-form-text--accent'],
    ],
    'text_small' => [
      'label' => 'Text: small',
      'element' => 'p',
      'classes' => ['apex-text-small'],
    ],
  ];

  /**
   * Every class the styles add, once each, in first-use order.
   *
   * @return list<string>
   *   Class names.
   */
  public static function classes(): array {
    $classes = [];
    foreach (self::STYLES as $style) {
      foreach ($style['classes'] as $class) {
        $classes[$class] = $class;
      }
    }
    return array_values($classes);
  }

  /**
   * The styles in the shape core's ckeditor5_style plugin stores.
   *
   * @return list<array{label: string, element: string}>
   *   One entry per style: `element` is `<tag class="a b">`.
   */
  public static function ckeditor5Styles(): array {
    $styles = [];
    foreach (self::STYLES as $style) {
      $styles[] = [
        'label' => $style['label'],
        'element' => sprintf('<%s class="%s">', $style['element'], implode(' ', $style['classes'])),
      ];
    }
    return $styles;
  }

}
