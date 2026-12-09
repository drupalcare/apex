<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Tells a model what this site currently looks like.
 *
 * Reads through `ThemeSettingsProvider`, never the deprecated
 * `theme_get_setting()`. Core never applies a schema `default_value`, so every
 * read names its fallback; otherwise an unset key reads as "nothing
 * configured".
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:describe_theme',
  function_name: 'apex_describe_theme',
  name: 'Describe the current APEX theme',
  description: 'Reports the active APEX theme, its base theme, and the color scheme, page mode and ground set currently in force. Call this first when asked to change how the site looks — it is the only way to know the starting point.',
  group: 'apex_design',
  module_dependencies: ['apex'],
)]
final class DescribeTheme extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;

  /**
   * Which theme is active, and whether it is APEX-based.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Core's theme-settings reader.
   */
  protected ThemeSettingsProvider $themeSettings;

  /**
   * {@inheritdoc}
   *
   * Every parameter is documented: Drupal.Commenting rejects a partial list,
   * and PHPStan needs the shape on $configuration.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin id.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ): static {
    $instance = new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('ai.context_definition_normalizer'),
      $container->get('plugin.manager.ai_data_type_converter'),
    );
    $instance->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    $instance->themeSettings = $container->get(ThemeSettingsProvider::class);

    $instance->currentUser = $container->get('current_user');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    // A read gate; `administer themes` is also accepted because permissions
    // do not nest and the chat surface is gated on it alone.
    if ($this->refusedUnlessAnyOf(['view apex theme information', 'administer themes'])) {
      return;
    }

    if (!$this->themeDetection->isApexTheme()) {
      $this->setOutput(
        'The active theme is not APEX-based, so no APEX design settings apply. '
        . 'Active theme: ' . $this->themeDetection->getActiveThemeName() . '.'
      );

      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $baseTheme = $this->themeDetection->getApexBaseThemeName();

    $lines = [
      'Active theme: ' . $themeName,
      'APEX base theme: ' . ($baseTheme ?? $themeName . ' (it is the base)'),
      'Color scheme: ' . $this->setting('schemes__active', $themeName, 'none selected'),
      'Page mode: ' . $this->setting('schemes__mode', $themeName, 'light'),
      'Ground set: ' . $this->setting('schemes__ground_set', $themeName, 'neutral'),
    ];

    $this->setOutput(implode("\n", $lines));
  }

  /**
   * Reads one theme setting, naming the fallback at the point of use.
   *
   * @param string $name
   *   The setting key.
   * @param string $themeName
   *   The theme to read it from, passed explicitly.
   * @param string $fallback
   *   What to report when the key has never been saved.
   *
   * @return string
   *   The stored value, or the fallback.
   */
  private function setting(string $name, string $themeName, string $fallback): string {
    $value = $this->themeSettings->getSetting($name, $themeName);

    // Not `?:`: an empty string is a real stored answer for schemes__mode.
    if ($value === NULL || $value === '') {
      return $fallback;
    }

    return is_scalar($value) ? (string) $value : $fallback;
  }

}
