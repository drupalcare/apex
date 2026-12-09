<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_ai_bridge\Service\Snapshot\ChangeSnapshotInterface;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_theme_settings\Service\Config\SchemaDefaultsResolverInterface;
use Drupal\apex_theme_settings\Service\Config\ThemeSettingsWriterInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Puts one module's settings back to their schema defaults.
 *
 * This restores defaults, not the previous values, and is described as such
 * (the write is also recorded in the undo history). Defaults come from
 * `SchemaDefaultsResolver`, so the value is the one the module declares.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:reset_settings',
  function_name: 'apex_reset_settings',
  name: 'Reset one APEX module\'s settings to defaults',
  description: 'Puts every setting owned by one APEX module back to the default its schema declares. Use this to recover from changes that went wrong. It is not an undo — it restores defaults, not the previous values — so say that plainly before and after using it.',
  group: 'apex_design',
  module_dependencies: ['apex_theme_settings'],
  context_definitions: [
    'module' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Module'),
      description: new TranslatableMarkup('The APEX module whose settings to reset, e.g. apex_preloader.'),
      required: TRUE,
    ),
  ],
)]
final class ResetSettings extends SchemeToolBase implements ExecutableFunctionCallInterface {

  use SafeContextTrait;

  /**
   * Writes the defaults back.
   */
  protected ThemeSettingsWriterInterface $settingsWriter;

  /**
   * Supplies each key's declared default.
   */
  protected SchemaDefaultsResolverInterface $defaults;

  /**
   * Says which module owns each key.
   */
  protected ApexFeatureRegistryInterface $featureRegistry;

  /**
   * Which theme's settings are being reset.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Records the previous values so a reset can be undone.
   */
  protected ChangeSnapshotInterface $snapshot;

  /**
   * {@inheritdoc}
   */
  protected function injectSchemeServices(ContainerInterface $container): void {
    $this->settingsWriter = $container->get(ThemeSettingsWriterInterface::class);
    $this->defaults = $container->get(SchemaDefaultsResolverInterface::class);
    $this->featureRegistry = $container->get(ApexFeatureRegistryInterface::class);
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
      $this->setOutput('The active theme is not APEX-based.');

      return;
    }

    $module = $this->contextValue('module');
    $module = is_string($module) ? trim($module) : '';

    if ($module === '') {
      $this->setOutput('A module name is required, e.g. apex_preloader.');

      return;
    }

    $values = [];

    foreach ($this->featureRegistry->getSettingsOwnership() as $key => $owner) {
      if ($owner !== $module) {
        continue;
      }

      $default = $this->defaults->getDefault($key);

      // A key with no declared default is left alone: "no default" and
      // "default is empty" are different facts.
      if ($default !== NULL) {
        $values[$key] = $default;
      }
    }

    if ($values === []) {
      $this->setOutput(sprintf(
        'No installed module named "%s" owns settings with declared defaults.',
        $module,
      ));

      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // It rewrites every setting one module owns, so it must be undoable.
    $before = $this->snapshot->captureSettings(array_keys($values), $themeName);
    $result = $this->settingsWriter->write($values, $themeName);
    $this->snapshot->commitSettings($before, $themeName);

    $heading = sprintf(
      'Reset %d of the settings owned by %s to their declared defaults.',
      count($result['applied']),
      $module,
    );
    $lines = [$heading];

    if ($result['rejected'] !== []) {
      $lines[] = sprintf(
        '%d could not be written: %s',
        count($result['rejected']),
        implode(', ', array_keys($result['rejected'])),
      );
    }

    $lines[] = 'This restored defaults, not whatever the values were before.';

    $this->setOutput(implode("\n", $lines));
  }

}
