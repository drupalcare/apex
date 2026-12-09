<?php

declare(strict_types=1);

namespace Drupal\apex_comment;

use Drupal\apex_comment\Service\Comment\CommentPreprocessorInterface;

/**
 * Canonical default values for apex_comment theme settings.
 *
 * Single source of truth for every apex_comment setting whose default is
 * declared in more than one place (config schema `default_value`, the theme
 * settings form `#default_value`, and the CommentPreprocessor service).
 * Consumers reference these constants; the config schema mirrors the same
 * literals. A drift unit test asserts schema and constants stay in sync.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexCommentDefaults {

  /**
   * Display author information before the subject/heading.
   */
  public const AUTHOR_FIRST_ON = FALSE;

  /**
   * Comment form position relative to the comment list.
   */
  public const FORM_POSITION = 'before';

  /**
   * Show the comment author name.
   */
  public const SHOW_AUTHOR_ON = TRUE;

  /**
   * Show the comment date.
   */
  public const SHOW_DATE_ON = TRUE;

  /**
   * Show the user picture.
   */
  public const SHOW_PICTURE_ON = TRUE;

  /**
   * Show the comment permalink.
   */
  public const SHOW_PERMALINK_ON = TRUE;

  /**
   * Show the new-comment indicator.
   */
  public const SHOW_NEW_INDICATOR_ON = TRUE;

  /**
   * Comment date format machine name.
   *
   * Core's 'medium' format (absolute date). Selecting the special
   * CommentPreprocessorInterface::DATE_FORMAT_RELATIVE value in the form
   * switches to relative rendering ("2 hours ago").
   */
  public const DATE_FORMAT = 'medium';

  /**
   * Comment subject heading tag.
   */
  public const TITLE_TAG = 'h3';

  /**
   * Date formats assumed when the date_format entities cannot be loaded.
   *
   * Core installs these three in every profile. The settings form and the
   * config-schema Choice callback share them, so both degrade to the same set
   * when entity storage is unavailable.
   *
   * @var list<string>
   */
  public const DATE_FORMAT_FALLBACKS = ['short', 'medium', 'long'];

  /**
   * Every value `comment__date_format` may legally hold.
   *
   * The config schema calls this as a `Choice` callback, so it is static and
   * reaches for the container directly (core does the same in
   * `image.schema.yml`). The set cannot be listed statically, as date formats
   * are config entities; otherwise an unknown value validates and
   * `DateFormatter::format()` silently falls back to `medium` at render.
   *
   * @return list<string>
   *   The installed date format ids plus the relative-rendering sentinel.
   */
  public static function dateFormatChoices(): array {
    // Exception to Apex.Objects.NoStaticServiceCall: a schema `Choice`
    // callback is invoked statically, so there is nothing to inject through.
    // Core does the same in Editor::getValidStreamWrappers()
    // (core/modules/editor/src/Entity/Editor.php:232) and
    // ContentLanguageSettings::getAllValidDefaultLangcodes()
    // (core/modules/language/src/Entity/ContentLanguageSettings.php:242).
    try {
      // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
      $storage = \Drupal::entityTypeManager()->getStorage('date_format');
      $ids = array_keys($storage->loadMultiple());
    }
    catch (\Throwable) {
      $ids = self::DATE_FORMAT_FALLBACKS;
    }
    if ($ids === []) {
      $ids = self::DATE_FORMAT_FALLBACKS;
    }
    $ids[] = CommentPreprocessorInterface::DATE_FORMAT_RELATIVE;

    return array_values(array_unique(array_map('strval', $ids)));
  }

  /**
   * The core module that decides whether the "new" badge can ever appear.
   *
   * `comment.html.twig` ships the badge with the `hidden` class, removed only
   * by core's `history/js/comment-new-indicator.js` (attached by
   * `HistoryHooks::commentView()`). Without the module it is permanently
   * invisible, so `CommentPreprocessor` and the settings form gate on it.
   */
  public const NEW_INDICATOR_MODULE = 'history';

  /**
   * Settings a toggle gates, with the default each returns to when it is off.
   *
   * Canonical owner of the toggle -> gated-settings relationship. Core writes
   * every posted value into THEME.settings and `#states` is client-side only,
   * so a hidden field still posts.
   * `ThemeSettingsSubscriber::resetGatedSettingsSubmit()` reads this map to
   * restore the gated values when their toggle is unchecked.
   *
   * @return array<string, array<string, scalar>>
   *   Toggle setting key => [gated setting key => its default value].
   */
  public static function gatedSettings(): array {
    return [
      'comment__show_date_on' => [
        'comment__date_format' => self::DATE_FORMAT,
      ],
    ];
  }

}
