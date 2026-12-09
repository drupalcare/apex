<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Service\Snapshot;

use Drupal\apex_color\ColorSettingKey;
use Drupal\apex_color\Service\Color\RegionColorStateWriterInterface;
use Drupal\apex_theme_settings\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex_theme_settings\Service\Config\ThemeSettingsWriterInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\State\StateInterface;

/**
 * The undo history. Reasoning is on the interface.
 *
 * It writes nothing itself: every restore goes back through the service that
 * owns that kind of key. `ColorSettingKey::build()` owns the color key shape.
 *
 * @package Drupal\apex_ai_bridge\Service\Snapshot
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ChangeSnapshot implements ChangeSnapshotInterface {

  /**
   * The State key prefix. One stack per theme.
   *
   * The name still says `color_undo` so existing histories are not orphaned.
   * Public so tests and callers can name the keys; uninstall goes through
   * ::purge(), which owns the key shape.
   */
  public const STATE_PREFIX = 'apex_ai_bridge.color_undo.';

  /**
   * Constructs a ChangeSnapshot.
   *
   * Three writers are optional because their modules are not dependencies of
   * this one; the tools that need them declare `module_dependencies`, and the
   * guards below do not rely on that.
   *
   * @param \Drupal\Core\State\StateInterface $state
   *   Where the stacks live.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   Read-only here: used to capture current values before a write.
   * @param \Drupal\apex_color\Service\Color\RegionColorStateWriterInterface|null $colorWriter
   *   Writes region colors. NULL without apex_color.
   * @param \Drupal\apex_theme_settings\Service\Config\ThemeSettingsWriterInterface|null $settingsWriter
   *   Writes theme settings. NULL without apex_theme_settings.
   * @param \Drupal\apex_theme_settings\Service\Config\SchemaDefaultsResolverInterface|null $defaults
   *   Supplies a setting's declared default, used where a previously-unset
   *   key cannot be cleared. NULL without apex_theme_settings.
   */
  public function __construct(
    private readonly StateInterface $state,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ?RegionColorStateWriterInterface $colorWriter = NULL,
    private readonly ?ThemeSettingsWriterInterface $settingsWriter = NULL,
    private readonly ?SchemaDefaultsResolverInterface $defaults = NULL,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function captureColors(array $diff, string $themeName): array {
    $config = $this->configFactory->getEditable($themeName . '.settings');
    $before = [];

    foreach ($diff as $region => $attributes) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($region)) {
        continue;
      }
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_array($attributes)) {
        continue;
      }

      foreach ($attributes as $attribute => $unused) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($attribute)) {
          continue;
        }

        $current = $config->get(ColorSettingKey::build($region, $attribute));

        // An unset key is recorded as '' so the restore clears it (writeState()
        // treats '' as "clear"), falling back to the theme's own default.
        $before[$region][$attribute] = is_string($current) ? $current : '';
      }
    }

    return $before;
  }

  /**
   * {@inheritdoc}
   */
  public function commitColors(array $before, string $themeName): bool {
    $config = $this->configFactory->getEditable($themeName . '.settings');
    $changed = [];

    foreach ($before as $region => $attributes) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($region)) {
        continue;
      }
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_array($attributes)) {
        continue;
      }

      foreach ($attributes as $attribute => $was) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($attribute)) {
          continue;
        }

        $now = $config->get(ColorSettingKey::build($region, $attribute));

        if ((is_string($now) ? $now : '') !== $was) {
          $changed[$region][$attribute] = $was;
        }
      }
    }

    return $this->push(self::KIND_COLORS, $changed, $themeName);
  }

  /**
   * {@inheritdoc}
   */
  public function captureSettings(array $keys, string $themeName): array {
    $config = $this->configFactory->getEditable($themeName . '.settings');
    $before = [];

    foreach ($keys as $key) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }

      // NULL records "was not set"; restoring it yields the schema default.
      $before[$key] = $config->get($key);
    }

    return $before;
  }

  /**
   * {@inheritdoc}
   */
  public function commitSettings(array $before, string $themeName): bool {
    $config = $this->configFactory->getEditable($themeName . '.settings');
    $changed = [];

    foreach ($before as $key => $was) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }

      // Strict: loose comparison would treat 0, '' and FALSE as equal.
      if ($config->get($key) !== $was) {
        $changed[$key] = $was;
      }
    }

    return $this->push(self::KIND_SETTINGS, $changed, $themeName);
  }

  /**
   * {@inheritdoc}
   */
  public function restoreLast(string $themeName): ?array {
    $stack = $this->stack($themeName);
    $entry = array_pop($stack);

    if (!is_array($entry) || !isset($entry['kind'], $entry['before'])) {
      return NULL;
    }

    $before = is_array($entry['before']) ? $entry['before'] : [];
    $kind = is_string($entry['kind']) ? $entry['kind'] : '';

    if ($before === []) {
      return NULL;
    }

    $result = match ($kind) {
      self::KIND_COLORS => $this->restoreColors($before, $themeName),
      self::KIND_SETTINGS => $this->restoreSettings($before, $themeName),
      default => NULL,
    };

    if ($result === NULL) {
      // The owning module was uninstalled; the entry stays on the stack.
      return NULL;
    }

    $this->state->set(self::STATE_PREFIX . $themeName, $stack);

    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function count(string $themeName): int {
    return count($this->stack($themeName));
  }

  /**
   * {@inheritdoc}
   */
  public function purge(array $themeNames): void {
    foreach ($themeNames as $themeName) {
      $this->state->delete(self::STATE_PREFIX . $themeName);
    }
  }

  /**
   * Puts back region colors.
   *
   * @param array<string, array<string, string>> $before
   *   The recorded previous values.
   * @param string $themeName
   *   The theme.
   *
   * @return array{kind: string, restored: int, notes: list<string>}|null
   *   The outcome, or NULL when apex_color is not installed.
   */
  private function restoreColors(array $before, string $themeName): ?array {
    if ($this->colorWriter === NULL) {
      return NULL;
    }

    // Count how many values actually changed by comparing before-against-after
    // the restore. Comparing stored-against-wanted would count an invalid key
    // that was unset both times, and this needs no knowledge of which regions
    // the writer accepts.
    $config = $this->configFactory->get($themeName . '.settings');
    $wasSet = [];

    foreach ($before as $region => $attributes) {
      foreach ($attributes as $attribute => $unused) {
        $key = ColorSettingKey::build((string) $region, (string) $attribute);
        $wasSet[$key] = $config->get($key);
      }
    }

    $this->colorWriter->writeState($before, $themeName);

    $this->configFactory->reset($themeName . '.settings');
    $after = $this->configFactory->get($themeName . '.settings');
    $restored = 0;

    foreach ($wasSet as $key => $previous) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }

      if ($after->get($key) !== $previous) {
        $restored++;
      }
    }

    return ['kind' => self::KIND_COLORS, 'restored' => $restored, 'notes' => []];
  }

  /**
   * Puts back theme settings, and says where it could only approximate.
   *
   * @param array<string, mixed> $before
   *   The recorded previous values, NULL meaning "was not set".
   * @param string $themeName
   *   The theme.
   *
   * @return array{kind: string, restored: int, notes: list<string>}|null
   *   The outcome, or NULL when apex_theme_settings is not installed.
   */
  private function restoreSettings(array $before, string $themeName): ?array {
    if ($this->settingsWriter === NULL) {
      return NULL;
    }

    $values = [];
    $notes = [];

    foreach ($before as $key => $value) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }

      if ($value !== NULL) {
        $values[$key] = $value;
        continue;
      }

      // The limit the interface documents: the declared default is the
      // closest reachable state, and the note says so.
      $default = $this->defaults?->getDefault($key);

      if ($default === NULL) {
        $notes[] = sprintf(
          '%s was not set before and has no declared default, so it was left '
          . 'as it is — no service can clear a theme setting.',
          $key,
        );
        continue;
      }

      $values[$key] = $default;
      $notes[] = sprintf(
        '%s was not set before; it has been returned to its default rather '
        . 'than removed, because no service can clear a theme setting.',
        $key,
      );
    }

    if ($values === []) {
      return ['kind' => self::KIND_SETTINGS, 'restored' => 0, 'notes' => $notes];
    }

    $result = $this->settingsWriter->write($values, $themeName);

    foreach ($result['rejected'] as $key => $why) {
      $notes[] = sprintf('%s could not be restored: %s', $key, $why);
    }

    return [
      'kind' => self::KIND_SETTINGS,
      'restored' => count($result['applied']),
      'notes' => $notes,
    ];
  }

  /**
   * Pushes one entry, keeping the newest HISTORY_LIMIT.
   *
   * @param string $kind
   *   KIND_COLORS or KIND_SETTINGS.
   * @param array<string, mixed> $before
   *   The recorded previous values.
   * @param string $themeName
   *   The theme.
   *
   * @return bool
   *   TRUE when an entry was stored. FALSE means nothing changed, so a refused
   *   write consumes no undo step.
   */
  private function push(string $kind, array $before, string $themeName): bool {
    if ($before === []) {
      return FALSE;
    }

    $stack = $this->stack($themeName);
    $stack[] = ['kind' => $kind, 'before' => $before];

    // Oldest out first.
    $this->state->set(
      self::STATE_PREFIX . $themeName,
      array_slice($stack, -self::HISTORY_LIMIT),
    );

    return TRUE;
  }

  /**
   * The stored stack for a theme.
   *
   * @param string $themeName
   *   The theme.
   *
   * @return list<array<string, mixed>>
   *   Oldest first. Empty when nothing is stored.
   */
  private function stack(string $themeName): array {
    $stack = $this->state->get(self::STATE_PREFIX . $themeName, []);

    return is_array($stack) ? array_values($stack) : [];
  }

}
