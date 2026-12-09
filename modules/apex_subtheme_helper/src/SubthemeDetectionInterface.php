<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper;

/**
 * Answers which APEX sub-themes are in use on this request.
 *
 * The one place this module asks about the active theme. Every answer is
 * built on apex.theme_detection; no other class of this module reads the
 * active theme or compares theme names.
 */
interface SubthemeDetectionInterface {

  /**
   * The dependency a theme declares to be served by this module.
   */
  public const DEPENDENCY = 'apex:apex_subtheme_helper';

  /**
   * Whether a theme is in use: in the active hierarchy and APEX-based.
   *
   * @param string $theme
   *   The theme machine name.
   *
   * @return bool
   *   TRUE when the theme is the active theme or one of its base themes, and
   *   APEX reports the active theme as APEX-based.
   */
  public function isInUse(string $theme): bool;

  /**
   * The themes in use, base first, active theme last.
   *
   * @return list<string>
   *   Theme machine names from the active hierarchy that pass isInUse().
   */
  public function inUse(): array;

  /**
   * Whether a theme this module serves is in use.
   *
   * A theme is served when its info.yml declares the dependency
   * self::DEPENDENCY. apex_theme itself is never counted.
   *
   * @return bool
   *   TRUE when some theme in inUse(), other than apex_theme, declares it.
   */
  public function isServedSubthemeInUse(): bool;

}
