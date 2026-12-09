<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_theme_settings\Service\Config\ThemeSettingsWriterInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Tells a model which settings exist, what they accept, and their current value.
 *
 * Setting names and constrained values are not guessable, so apex_set_settings
 * depends on this. It reads the Feature Registry for ownership and the config
 * schema for type, default and choices. It is filtered by module because
 * hundreds of keys in one reply would crowd out the conversation.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:describe_settings',
  function_name: 'apex_describe_settings',
  name: 'Describe APEX theme settings',
  description: 'Lists the settings one APEX module owns, with each setting\'s type, allowed values, default and current value. Call this before apex_set_settings. Pass a module name such as apex_preloader, or a settings prefix such as preloader.',
  group: 'apex_design',
  module_dependencies: ['apex_theme_settings'],
  context_definitions: [
    'module' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Module or prefix'),
      description: new TranslatableMarkup('A module machine name, or the settings prefix before the double underscore.'),
      required: TRUE,
    ),
  ],
)]
final class DescribeSettings extends SchemeToolBase implements ExecutableFunctionCallInterface {

  use SafeContextTrait;

  /**
   * Describes a key: owner, type, default, allowed values.
   */
  protected ThemeSettingsWriterInterface $settingsWriter;

  /**
   * Says which module owns each key.
   */
  protected ApexFeatureRegistryInterface $featureRegistry;

  /**
   * Which theme's current values to read.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Reads the current stored values.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * {@inheritdoc}
   */
  protected function injectSchemeServices(ContainerInterface $container): void {
    $this->settingsWriter = $container->get(ThemeSettingsWriterInterface::class);
    $this->featureRegistry = $container->get(ApexFeatureRegistryInterface::class);
    $this->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    $this->configFactory = $container->get('config.factory');
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    if ($this->refusedFor('administer themes')) {
      return;
    }

    $wanted = $this->contextValue('module');
    $wanted = is_string($wanted) ? trim($wanted) : '';

    if ($wanted === '') {
      $this->setOutput('A module name or settings prefix is required.');

      return;
    }

    $ownership = $this->featureRegistry->getSettingsOwnership();
    $prefix = str_starts_with($wanted, 'apex_') ? substr($wanted, 5) : $wanted;
    $keys = [];

    foreach ($ownership as $key => $module) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }

      if ($module === $wanted || str_starts_with($key, $prefix . '__')) {
        $keys[] = $key;
      }
    }

    if ($keys === []) {
      $this->setOutput(sprintf(
        'No installed module matches "%s". Modules with settings: %s.',
        $wanted,
        implode(', ', array_values(array_unique(array_values($ownership)))),
      ));

      return;
    }

    sort($keys);
    $config = $this->currentValues();
    $lines = [sprintf('%d setting(s) matching "%s":', count($keys), $wanted)];

    foreach ($keys as $key) {
      $description = $this->settingsWriter->describe($key);

      if ($description === NULL) {
        continue;
      }

      $current = $config[$key] ?? NULL;
      $lines[] = sprintf(
        '- %s (%s, owned by %s)',
        $key,
        $description['type'],
        $description['module'],
      );
      $lines[] = sprintf(
        '    current: %s | default: %s',
        $this->readable($current),
        $this->readable($description['default']),
      );

      if ($description['choices'] !== []) {
        $lines[] = '    allowed: ' . implode(', ', $description['choices']);
      }
    }

    $this->setOutput(implode("\n", $lines));
  }

  /**
   * The active theme's stored settings, read through the injected factory.
   *
   * @return array<string, mixed>
   *   Raw settings values.
   */
  private function currentValues(): array {
    $name = $this->themeDetection->getActiveThemeName() . '.settings';
    return $this->configFactory->get($name)->getRawData();
  }

  /**
   * A value in a form a person can read.
   *
   * @param mixed $value
   *   The value.
   *
   * @return string
   *   Its readable form.
   */
  private function readable(mixed $value): string {
    return match (TRUE) {
      $value === NULL => '(unset)',
      is_bool($value) => $value ? 'true' : 'false',
      is_scalar($value) => (string) $value,
      default => '(complex)',
    };
  }

}
