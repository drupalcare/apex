<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Editor;

/**
 * Adds or removes the APEX content styles and icons on one CKEditor 5 format.
 *
 * APEX never writes a text format by itself: this runs only from the
 * explicit, per-format "Add APEX styles" / "Remove APEX styles" action. Both
 * operations either save a pair that CKEditor 5 validates, or save nothing.
 *
 * @see \Drupal\apex_form\Editor\ApexContentStyles::ckeditor5Styles()
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ApexStyleInstallerInterface {

  /**
   * The only formats the action is offered on (owner, 2026-10-07).
   */
  public const FORMATS = ['basic_html', 'full_html'];

  /**
   * Whether the format may take the action at all.
   *
   * @param string $formatId
   *   The text format ID.
   *
   * @return bool
   *   TRUE when the format is one of FORMATS, exists, and is edited with
   *   CKEditor 5.
   */
  public function isSupported(string $formatId): bool;

  /**
   * Whether Add has nothing left to add.
   *
   * @param string $formatId
   *   The text format ID.
   *
   * @return bool
   *   TRUE when every APEX style is present (or its label or element is
   *   already taken by one of the site's own styles), the icon filter is on
   *   and the Icon button is on the toolbar.
   */
  public function isInstalled(string $formatId): bool;

  /**
   * Whether Remove has something to remove.
   *
   * @param string $formatId
   *   The text format ID.
   *
   * @return bool
   *   TRUE when the editor carries a record of what Add appended.
   */
  public function hasAny(string $formatId): bool;

  /**
   * Appends the missing APEX styles and saves the validated pair.
   *
   * @param string $formatId
   *   The text format ID.
   *
   * @return list<string|\Stringable>
   *   Why nothing was saved; empty when saved or when nothing was missing.
   */
  public function add(string $formatId): array;

  /**
   * Removes exactly what Add recorded and saves the validated pair.
   *
   * @param string $formatId
   *   The text format ID.
   *
   * @return list<string|\Stringable>
   *   Why nothing was saved; empty when saved or when nothing was present.
   */
  public function remove(string $formatId): array;

}
