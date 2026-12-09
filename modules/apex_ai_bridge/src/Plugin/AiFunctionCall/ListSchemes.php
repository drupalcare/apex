<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists the color schemes this site can actually switch to.
 *
 * A model chooses from schemes that exist and have their contrast solved,
 * instead of inventing unchecked hex values.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:list_schemes',
  function_name: 'apex_list_schemes',
  name: 'List APEX color schemes',
  description: 'Lists the color schemes available on this site, grouped by category (enterprise, healthcare, government, creative and so on). Prefer choosing one of these over inventing colors: each has already been built and contrast-checked. Pass a category to narrow the list.',
  group: 'apex_design',
  module_dependencies: ['apex_schemes'],
  context_definitions: [
    'category' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Category'),
      description: new TranslatableMarkup('Optional. Restrict the list to one category, e.g. "enterprise". Omit to see every category.'),
      required: FALSE,
    ),
  ],
)]
final class ListSchemes extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;

  use SafeContextTrait;

  /**
   * The scheme registry.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait.
   */
  protected ColorSchemeRegistryInterface $registry;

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
    $instance->registry = $container->get(ColorSchemeRegistryInterface::class);

    $instance->currentUser = $container->get('current_user');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    // A read gate; `administer themes` is also accepted because permissions
    // do not nest and the chat surface is gated on it alone.
    if ($this->refusedUnlessAnyOf(['view color schemes', 'administer themes'])) {
      return;
    }

    $requested = $this->contextValue('category');
    $categories = $this->registry->getCategoryOptions();

    if (is_string($requested) && $requested !== '') {
      $this->setOutput($this->renderCategory($requested));

      return;
    }

    $lines = [];

    // Guard required by Apex.Arrays.RecursiveDomainGuard (see ListRegions).
    foreach ($categories as $category => $label) {
      if (!is_string($category)) {
        continue;
      }
      $lines[] = $this->renderCategory($category, (string) $label);
    }

    $this->setOutput(
      $lines === []
        ? 'No color schemes are available on this site.'
        : implode("\n\n", $lines),
    );
  }

  /**
   * Renders one category and the schemes in it.
   *
   * @param string $category
   *   The category id.
   * @param string|null $label
   *   The category's human label, when the caller already has it.
   *
   * @return string
   *   One block of text.
   */
  private function renderCategory(string $category, ?string $label = NULL): string {
    $schemes = $this->registry->getSchemesByCategory($category);

    if ($schemes === []) {
      return sprintf('%s: no schemes installed.', $label ?? $category);
    }

    $ids = [];

    foreach ($schemes as $id => $scheme) {
      if (!is_string($id)) {
        continue;
      }
      $name = is_array($scheme) && isset($scheme['label']) && is_scalar($scheme['label'])
        ? (string) $scheme['label']
        : $id;
      $ids[] = '  ' . $id . ' — ' . $name;
    }

    return sprintf("%s (%s):\n%s", $label ?? $category, $category, implode("\n", $ids));
  }

}
