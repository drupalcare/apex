<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Base\FunctionCallBase;
use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex_schemes\ColorSchemeRuleInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shared wiring for the color-scheme tools.
 *
 * The thirteen scheme tools share entity storage and the current user; the
 * permission gate itself lives in `PermissionGateTrait`. No scheme logic is
 * held here: each tool injects the apex_schemes service it needs.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * The constructor is inherited from FunctionCallBase and no subclass changes
 * it, which makes `new static()` in ::create() safe.
 *
 * @phpstan-consistent-constructor
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
abstract class SchemeToolBase extends FunctionCallBase {

  use PermissionGateTrait;

  /**
   * Config-entity storage for schemes and rules.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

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
    $instance->currentUser = $container->get('current_user');
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->injectSchemeServices($container);

    return $instance;
  }

  /**
   * Hook for a tool to take the apex_schemes services it needs.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   */
  protected function injectSchemeServices(ContainerInterface $container): void {}

  /**
   * Loads every color scheme rule, ordered the way the negotiator reads them.
   *
   * @return array<string, \Drupal\apex_schemes\ColorSchemeRuleInterface>
   *   Rules keyed by id, lightest weight first.
   */
  protected function loadRules(): array {
    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');
    $rules = [];

    // Storage is typed to EntityInterface; narrowing means an entity-type
    // change yields an empty list rather than a fatal.
    foreach ($storage->loadMultiple() as $id => $rule) {
      if ($rule instanceof ColorSchemeRuleInterface) {
        $rules[(string) $id] = $rule;
      }
    }

    uasort(
      $rules,
      static fn (ColorSchemeRuleInterface $a, ColorSchemeRuleInterface $b): int
        => $a->getWeight() <=> $b->getWeight(),
    );

    return $rules;
  }

  /**
   * Splits rules into those the account may view and a count of the rest.
   *
   * The one home of the per-rule view filter. Asks entity access for every
   * rule (`mayAccess()`), so the handler's permissions and any site's
   * hook_entity_access() decide; the names of hidden rules never leave here,
   * only their number.
   *
   * @param array<string, \Drupal\apex_schemes\ColorSchemeRuleInterface> $rules
   *   Rules keyed by id.
   *
   * @return array{visible: array<string, \Drupal\apex_schemes\ColorSchemeRuleInterface>, hidden: int}
   *   The viewable rules, keeping their keys and order, and how many were
   *   left out.
   */
  protected function viewableRules(array $rules): array {
    $visible = array_filter(
      $rules,
      fn (ColorSchemeRuleInterface $rule): bool => $this->mayAccess($rule, 'view'),
    );

    return ['visible' => $visible, 'hidden' => count($rules) - count($visible)];
  }

  /**
   * The sentence that says how many rules were left out, never which.
   *
   * @param int $hidden
   *   How many rules the account may not view; at least 1.
   *
   * @return string
   *   The translated sentence a model reads.
   */
  protected function hiddenRulesNote(int $hidden): string {
    return (string) $this->formatPlural(
      $hidden,
      '1 color scheme rule is hidden because you are not allowed to view it.',
      '@count color scheme rules are hidden because you are not allowed to view them.',
    );
  }

}
