<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_ai_bridge\Service\Snapshot\ChangeSnapshotInterface;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\apex_theme_settings\Service\Config\ThemeSettingsWriterInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Makes a scheme the site-wide default.
 *
 * Writes `schemes__active` through `ThemeSettingsWriter`, which validates the
 * key against the feature registry and the value against config schema. It
 * warns about rules: an enabled rule can override the setting per request, so
 * setting the default can be a no-op with no error.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:apply_scheme',
  function_name: 'apex_apply_scheme',
  name: 'Make an APEX color scheme the site default',
  description: 'Sets the site-wide default color scheme, and optionally its page mode and ground set. Call apex_list_schemes first for valid ids. If any rule is enabled it may override this per page — the answer will say so.',
  group: 'apex_design',
  module_dependencies: ['apex_schemes', 'apex_theme_settings'],
  context_definitions: [
    'scheme_id' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Scheme id'),
      description: new TranslatableMarkup('The scheme to make default.'),
      required: TRUE,
    ),
    'mode' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Page mode'),
      description: new TranslatableMarkup('light, dark or mixed. Omit to leave unchanged.'),
      required: FALSE,
    ),
    'ground_set' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Ground set'),
      description: new TranslatableMarkup('neutral, tinted, saturated or random. Omit to leave unchanged.'),
      required: FALSE,
    ),
  ],
)]
final class ApplyScheme extends SchemeToolBase implements ExecutableFunctionCallInterface {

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
   * Knows every scheme id the site actually has, built-in and custom.
   */
  protected ColorSchemeRegistryInterface $registry;

  /**
   * Records the previous values so this can be undone.
   */
  protected ChangeSnapshotInterface $snapshot;

  /**
   * {@inheritdoc}
   */
  protected function injectSchemeServices(ContainerInterface $container): void {
    $this->settingsWriter = $container->get(ThemeSettingsWriterInterface::class);
    $this->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    $this->registry = $container->get(ColorSchemeRegistryInterface::class);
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
      $this->setOutput('The active theme is not APEX-based, so it has no APEX color scheme setting.');

      return;
    }

    $schemeId = $this->contextValue('scheme_id');
    $schemeId = is_string($schemeId) ? trim($schemeId) : '';

    if ($schemeId === '') {
      $this->setOutput('A scheme id is required. Call apex_list_schemes for the available ids.');

      return;
    }

    // `schemes__active` is a free string in the schema (ids come from YAML
    // providers and config entities), so `ThemeSettingsWriter` checks only
    // ownership and type, which an invented id passes. This is the only place
    // that can catch a hallucinated id; `schemeExists()` resolves built-in and
    // custom schemes in both the bare and `custom:` spellings.
    if (!$this->registry->schemeExists($schemeId)) {
      $this->setOutput(sprintf(
        'There is no color scheme with the id "%s", so nothing was changed. '
        . 'Call apex_list_schemes for the ids this site actually has.',
        $schemeId,
      ));

      return;
    }

    $values = ['schemes__active' => $schemeId];

    foreach (['mode' => 'schemes__mode', 'ground_set' => 'schemes__ground_set'] as $context => $key) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($context)) {
        continue;
      }

      $value = $this->contextValue($context);

      if (is_string($value) && trim($value) !== '') {
        $values[$key] = trim($value);
      }
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // A write like any other, so it belongs in the same undo history.
    $before = $this->snapshot->captureSettings(array_keys($values), $themeName);
    $result = $this->settingsWriter->write($values, $themeName);
    $this->snapshot->commitSettings($before, $themeName);

    $lines = [];

    if ($result['applied'] !== []) {
      $lines[] = sprintf('Applied to %s:', $themeName);
      foreach ($result['applied'] as $key => $value) {
        $lines[] = sprintf('  %s = %s', $key, is_scalar($value) ? (string) $value : '(complex)');
      }
    }

    if ($result['rejected'] !== []) {
      $lines[] = 'Not applied:';
      foreach ($result['rejected'] as $key => $why) {
        $lines[] = sprintf('  %s — %s', $key, $why);
      }
    }

    if ($result['applied'] === []) {
      $this->setOutput(implode("\n", $lines));

      return;
    }

    $lines[] = 'Call apex_explain_active_scheme to confirm what the site now '
      . 'resolves to — an enabled rule can override this per page.';

    $this->setOutput(implode("\n", $lines));
  }

}
