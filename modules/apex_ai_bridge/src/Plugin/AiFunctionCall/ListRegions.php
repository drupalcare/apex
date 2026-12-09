<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex\Service\RegionsProviderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Tells a model which regions this site actually has.
 *
 * Without it a model invents region names; every name a write tool accepts
 * has to come from here. It is thin by contract: one call to
 * `RegionsProviderInterface`, the owner of region ids, labels and UI groups.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:list_regions',
  function_name: 'apex_list_regions',
  name: 'List APEX regions',
  description: 'Lists every content region the current APEX theme defines, grouped as the site builder sees them. Call this before naming a region in any other APEX tool — region names cannot be guessed.',
  group: 'apex_design',
  module_dependencies: ['apex'],
)]
final class ListRegions extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;

  /**
   * The canonical region roster.
   *
   * Not `readonly`: `DependencySerializationTrait` (via PluginBase.php:21)
   * reassigns services on `__wakeup()`, which a readonly property forbids.
   */
  protected RegionsProviderInterface $regionsProvider;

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
    // The base arguments use the service ids FunctionCallBase uses
    // (FunctionCallBase.php:115-116); neither is aliased by class name.
    $instance = new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('ai.context_definition_normalizer'),
      $container->get('plugin.manager.ai_data_type_converter'),
    );
    // APEX aliases its interfaces (apex.services.yml:10).
    $instance->regionsProvider = $container->get(RegionsProviderInterface::class);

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

    $labels = $this->regionsProvider->getRegionLabels();
    $byGroup = $this->regionsProvider->getRegionsByUiGroupLabeled();

    $lines = [];

    // The is_string() guard stays: Apex.Arrays.RecursiveDomainGuard requires
    // it on a foreach binding a key, although PHPStan reports it as
    // always-true. That report is carried by modules/apex/phpstan-ignores.neon.
    foreach ($byGroup as $groupLabel => $regions) {
      if (!is_string($groupLabel)) {
        continue;
      }

      $lines[] = $groupLabel . ':';

      foreach ($regions as $region) {
        $lines[] = '  ' . $region . ' — ' . ($labels[$region] ?? $region);
      }
    }

    if ($lines === []) {
      $this->setOutput('No APEX regions are available. The active theme is probably not APEX-based.');

      return;
    }

    array_unshift(
      $lines,
      sprintf('%d regions, grouped as the site builder sees them:', count($labels)),
    );

    $this->setOutput(implode("\n", $lines));
  }

}
