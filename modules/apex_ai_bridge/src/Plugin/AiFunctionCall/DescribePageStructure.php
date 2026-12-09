<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex_blueprint\Service\Blueprint\BlueprintRendererInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The page as a structure: containers, their regions, and what each is for.
 *
 * Unlike `apex_list_regions` (a flat roster of names), this returns the
 * containers in page order, their regions, and each region's declared purpose
 * and examples. `apex_blueprint::getRegions()` supplies the data, so nothing is
 * re-derived. `module_dependencies` keeps the tool out of the registry when the
 * blueprint is absent.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:describe_page_structure',
  function_name: 'apex_describe_page_structure',
  name: 'Describe how an APEX page is laid out',
  description: 'Returns the page structure: each container in page order, the regions inside it, and what each region is for with examples of typical content. Call this when you need to understand the layout rather than just name a region — placing content, explaining the theme, or orienting yourself on an unfamiliar APEX site.',
  group: 'apex_design',
  module_dependencies: ['apex_blueprint'],
)]
final class DescribePageStructure extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;

  /**
   * Supplies the structure the settings-form diagram is drawn from.
   */
  protected BlueprintRendererInterface $blueprint;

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
    $instance->blueprint = $container->get(BlueprintRendererInterface::class);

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

    $groups = $this->blueprint->getRegions();

    if ($groups === []) {
      $this->setOutput('This site declares no page structure.');

      return;
    }

    $lines = [];

    foreach ($groups as $groupKey => $group) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($groupKey)) {
        continue;
      }

      if (!is_array($group)) {
        continue;
      }

      // A group is either a container (`id`, `label`, `regions`) or a plain
      // list of region entries, as the interface documents.
      if (isset($group['regions']) && is_array($group['regions'])) {
        $lines[] = sprintf(
          '%s (%s):',
          $this->readable($group['label'] ?? NULL) ?: $groupKey,
          $this->readable($group['id'] ?? NULL) ?: $groupKey,
        );
        $this->appendRegions($group['regions'], $lines);

        continue;
      }

      $lines[] = sprintf('%s:', $groupKey);
      $this->appendRegions($group, $lines);
    }

    $lines[] = 'Region ids are what apex_set_region_colors and the other '
      . 'region tools take.';

    $this->setOutput(implode("\n", $lines));
  }

  /**
   * Renders a blueprint value as text, whatever kind of value it is.
   *
   * `purpose` and `examples` are `TranslatableMarkup` objects, which an
   * `is_scalar()` guard would drop silently. Stringable covers them; a list
   * is joined.
   *
   * @param mixed $value
   *   A value from the blueprint.
   *
   * @return string
   *   Its text, or '' when there is none.
   */
  private function readable(mixed $value): string {
    if ($value instanceof \Stringable) {
      return trim((string) $value);
    }

    if (is_array($value)) {
      $parts = [];

      foreach ($value as $item) {
        $text = $this->readable($item);

        if ($text !== '') {
          $parts[] = $text;
        }
      }

      return implode(', ', $parts);
    }

    return is_scalar($value) ? trim((string) $value) : '';
  }

  /**
   * Appends one list of region entries.
   *
   * @param array<int|string, mixed> $regions
   *   Region entries from the blueprint.
   * @param list<string> $lines
   *   The output being built, appended in place.
   */
  private function appendRegions(array $regions, array &$lines): void {
    foreach ($regions as $region) {
      if (!is_array($region)) {
        continue;
      }

      $id = $this->readable($region['id'] ?? NULL);

      if ($id === '') {
        continue;
      }

      $label = $this->readable($region['label'] ?? NULL) ?: $id;
      $lines[] = sprintf('  %s (%s)', $label, $id);

      // Purpose and examples are how a model learns what a region is for.
      foreach (['purpose' => '    for: %s', 'examples' => '    e.g. %s'] as $key => $format) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($key)) {
          continue;
        }

        $value = $this->readable($region[$key] ?? NULL);

        if ($value !== '') {
          $lines[] = sprintf($format, $value);
        }
      }
    }
  }

}
