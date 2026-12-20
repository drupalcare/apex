<?php

declare(strict_types=1);

namespace Drupal\apex_style\Service\Style;

/**
 * Decides whether the page needs the admin bar offset script.
 *
 * @package Drupal\apex_style\Service\Style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AdminBarOffsetInterface {

  /**
   * The library that measures the bar and writes --apex-offset-top.
   */
  public const LIBRARY = 'apex_style/admin-offset';

  /**
   * Attaches the library when the current user can have a top admin bar.
   *
   * Always adds the user.permissions cache context, because the answer
   * varies by permission for every user.
   *
   * @param array<mixed> $attachments
   *   The page attachments or render array.
   *
   * @param-out array<mixed> $attachments
   */
  public function attach(array &$attachments): void;

  /**
   * Whether a module that draws a top admin bar is on and the user may use it.
   *
   * @return bool
   *   TRUE when core Toolbar or core Navigation can show its bar to this user.
   */
  public function hasAdminBar(): bool;

}
