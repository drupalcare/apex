<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper\Subtheme;

/**
 * Hands out the sub-theme handlers whose theme is in use.
 */
interface SubthemeHandlersInterface {

  /**
   * The service id prefix; the theme machine name follows it.
   */
  public const SERVICE_PREFIX = 'apex_subtheme_helper.subtheme.';

  /**
   * The handlers for the themes in use, base theme first.
   *
   * @return list<\Drupal\apex_subtheme_helper\Subtheme\SubthemeInterface>
   *   One handler per theme in use that has one.
   */
  public function forActiveTheme(): array;

}
