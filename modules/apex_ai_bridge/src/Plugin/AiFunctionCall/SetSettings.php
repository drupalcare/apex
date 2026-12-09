<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_ai_bridge\Service\Snapshot\ChangeSnapshotInterface;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_theme_settings\Service\Config\ThemeSettingsWriterInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Sets any APEX theme setting the site's installed modules own.
 *
 * `ThemeSettingsWriter` validates each key against the feature registry and
 * config schema; nothing is special-cased here. Pair it with
 * apex_describe_settings: an invented key gets a refusal whose text names the
 * allowed values.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:set_settings',
  function_name: 'apex_set_settings',
  name: 'Set APEX theme settings',
  description: 'Sets one or more APEX theme settings. Takes a JSON object of {"setting_key": value}. Call apex_describe_settings first to learn the exact key names and what each accepts — do not guess key names. The answer reports each key that was applied and each that was refused, with the reason.',
  group: 'apex_design',
  module_dependencies: ['apex_theme_settings'],
  context_definitions: [
    'settings' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Settings'),
      description: new TranslatableMarkup('JSON object of setting key to value, e.g. {"preloader__style":"spinner"}.'),
      required: TRUE,
    ),
  ],
)]
final class SetSettings extends SchemeToolBase implements ExecutableFunctionCallInterface {

  use SafeContextTrait;

  /**
   * The one service that sets an arbitrary theme setting.
   */
  protected ThemeSettingsWriterInterface $settingsWriter;

  /**
   * Which theme's settings are being changed.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Records the previous values, before the write happens.
   */
  protected ChangeSnapshotInterface $snapshot;

  /**
   * {@inheritdoc}
   */
  protected function injectSchemeServices(ContainerInterface $container): void {
    $this->settingsWriter = $container->get(ThemeSettingsWriterInterface::class);
    $this->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    $this->snapshot = $container->get(ChangeSnapshotInterface::class);
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    if ($this->refusedFor('administer themes')) {
      return;
    }

    if (!$this->themeDetection->isApexTheme()) {
      $this->setOutput('The active theme is not APEX-based, so it has no APEX settings to change.');

      return;
    }

    $raw = $this->contextValue('settings');
    $decoded = is_string($raw) ? json_decode($raw, TRUE) : NULL;

    if (!is_array($decoded) || $decoded === []) {
      $this->setOutput('The settings must be a JSON object of {"setting_key": value}.');

      return;
    }

    $values = [];

    foreach ($decoded as $key => $value) {
      // Untrusted shape: this came from a language model. Values stay as
      // they arrived; the writer owns type coercion.
      if (!is_string($key)) {
        continue;
      }
      $values[$key] = $value;
    }

    if ($values === []) {
      $this->setOutput('No usable setting names were given.');

      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // Snapshot before the write, but only the keys the writer will accept:
    // unowned keys in the undo history only add noise. `describe()` asks the
    // same ownership question as `write()`, of the same service.
    $ownedKeys = [];

    foreach (array_keys($values) as $key) {
      if ($this->settingsWriter->describe($key) !== NULL) {
        $ownedKeys[] = $key;
      }
    }

    // Read before, record after. commitSettings() re-reads and stores only
    // what actually moved, so a wholly refused write banks no undo step.
    $before = $this->snapshot->captureSettings($ownedKeys, $themeName);
    $result = $this->settingsWriter->write($values, $themeName);
    $this->snapshot->commitSettings($before, $themeName);
    $lines = [];

    if ($result['applied'] !== []) {
      $lines[] = sprintf('Applied to %s:', $themeName);
      foreach ($result['applied'] as $key => $value) {
        $lines[] = sprintf(
          '  %s = %s',
          $key,
          is_bool($value) ? ($value ? 'true' : 'false') : (is_scalar($value) ? (string) $value : '(complex)'),
        );
      }
    }

    if ($result['rejected'] !== []) {
      $lines[] = 'Not applied:';
      foreach ($result['rejected'] as $key => $why) {
        $lines[] = sprintf('  %s — %s', $key, $why);
      }
      $lines[] = 'Call apex_describe_settings for the exact names and allowed values.';
    }

    if ($result['applied'] !== []) {
      $lines[] = 'These are live now. Undo with apex_undo_last_change.';
    }

    $this->setOutput(implode("\n", $lines));
  }

}
