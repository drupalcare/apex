<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The map of APEX: every module, what it is for, and what it owns.
 *
 * The first call for a new assistant: the Feature Registry holds each module's
 * machine name, label, description and owned settings keys. With
 * apex_describe_page_structure and apex_describe_settings it orients a model
 * on an unfamiliar site.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:describe_features',
  function_name: 'apex_describe_features',
  name: 'Describe the APEX modules on this site',
  description: 'Lists every APEX module installed here, what each is for, and how many settings it owns. Call this first when you do not know what this site can do, or when the user asks where a particular capability lives.',
  group: 'apex_design',
  // Never absent, but ToolRosterDriftTest requires every tool to name the
  // module whose service it calls.
  module_dependencies: ['apex'],
)]
final class DescribeFeatures extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;

  /**
   * Every installed module's own description of itself.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait.
   */
  protected ApexFeatureRegistryInterface $registry;

  /**
   * {@inheritdoc}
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
    $instance->registry = $container->get(ApexFeatureRegistryInterface::class);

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

    // Enabled only: a module that is not installed cannot be used.
    $features = $this->registry->getEnabledFeatures();

    if ($features === []) {
      $this->setOutput('No APEX feature modules are installed on this site.');

      return;
    }

    $ownership = $this->registry->getSettingsOwnership();
    $counts = array_count_values(array_values($ownership));
    $lines = [sprintf('%d APEX module(s) installed:', count($features))];

    foreach ($features as $moduleName => $provider) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($moduleName)) {
        continue;
      }

      $settings = $counts[$moduleName] ?? 0;
      $lines[] = sprintf(
        '- %s (%s)%s',
        $provider->getLabel(),
        $moduleName,
        $settings > 0 ? sprintf(' — %d setting(s)', $settings) : '',
      );
      $lines[] = '    ' . $provider->getDescription();
    }

    $lines[] = 'Call apex_describe_settings with a module name for the exact '
      . 'setting names and what each accepts.';

    $this->setOutput(implode("\n", $lines));
  }

}
