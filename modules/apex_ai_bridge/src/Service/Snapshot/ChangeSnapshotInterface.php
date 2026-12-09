<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Service\Snapshot;

/**
 * One undo history for every change these tools make.
 *
 * One history, not one per kind, so "the last change" is unambiguous. Entries
 * are typed; ::restoreLast() pops the newest regardless of kind and routes it
 * to the service that owns that kind of write (`RegionColorStateWriter` for
 * colors, `ThemeSettingsWriter` for settings), so a revert is validated as the
 * change was.
 *
 * The stack lives in State, not config: it is per-site runtime data that must
 * not travel in a config export.
 *
 * Limit: a color unset before a change is restored to unset, but
 * `ThemeSettingsWriter` has no delete, so an unset *setting* is returned to
 * its schema default and ::restoreLast() reports each one. Clearing properly
 * needs a `clear()` in apex_theme_settings.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ChangeSnapshotInterface {

  /**
   * How many steps of history are kept per theme.
   *
   * Enough to walk back a short exchange; the oldest is dropped first.
   */
  public const HISTORY_LIMIT = 5;

  /**
   * A color change entry.
   */
  public const KIND_COLORS = 'colors';

  /**
   * A theme-settings change entry.
   */
  public const KIND_SETTINGS = 'settings';

  /**
   * Reads the current colors of the keys a change is about to touch.
   *
   * Call this before the write, then pass the result to ::commitColors()
   * after it. Capturing records nothing on its own.
   *
   * @param array<string, array<string, string>> $diff
   *   Region => attribute => color, the shape writeState() accepts. Only the
   *   keys matter here; the values are what is about to be written.
   * @param string $themeName
   *   The theme whose settings are about to change.
   *
   * @return array<string, array<string, string>>
   *   Region => attribute => the color as it is now, '' for unset.
   */
  public function captureColors(array $diff, string $themeName): array;

  /**
   * Reads the current values of the settings a change is about to touch.
   *
   * Call this before the write, then pass the result to ::commitSettings()
   * after it.
   *
   * @param list<string> $keys
   *   The setting keys about to be written.
   * @param string $themeName
   *   The theme whose settings are about to change.
   *
   * @return array<string, mixed>
   *   Key => the value as it is now. NULL means the key was not set.
   */
  public function captureSettings(array $keys, string $themeName): array;

  /**
   * Records a color change, if one actually happened.
   *
   * @param array<string, array<string, string>> $before
   *   Whatever ::captureColors() returned.
   * @param string $themeName
   *   The theme.
   *
   * @return bool
   *   TRUE when an undo step was recorded.
   */
  public function commitColors(array $before, string $themeName): bool;

  /**
   * Records a settings change, if one actually happened.
   *
   * Commit is separate from capture because until the write returns nobody
   * knows whether anything changed; a refused write must not consume an undo
   * step. It re-reads each key and keeps only those that differ from $before,
   * so a caller that commits unconditionally is still correct.
   *
   * @param array<string, mixed> $before
   *   Whatever ::captureSettings() returned.
   * @param string $themeName
   *   The theme.
   *
   * @return bool
   *   TRUE when an undo step was recorded.
   */
  public function commitSettings(array $before, string $themeName): bool;

  /**
   * Reverts the most recent change, whichever kind it was.
   *
   * @param string $themeName
   *   The theme to revert on.
   *
   * @return array{kind: string, restored: int, notes: list<string>}|null
   *   What was reverted and how many keys, plus any note the caller must pass
   *   on — a setting returned to its default rather than cleared, or a value
   *   the writer refused. NULL when there is nothing to undo.
   */
  public function restoreLast(string $themeName): ?array;

  /**
   * How many undo steps remain for a theme.
   *
   * @param string $themeName
   *   The theme.
   *
   * @return int
   *   The number of stored steps.
   */
  public function count(string $themeName): int;

  /**
   * Deletes the stored undo stack of each named theme.
   *
   * For hook_uninstall(): the stacks live in State, which survives the module,
   * so uninstalling must remove them. The key shape stays inside the service.
   *
   * @param list<string> $themeNames
   *   Every theme whose stack should go, installed or not.
   */
  public function purge(array $themeNames): void;

}
