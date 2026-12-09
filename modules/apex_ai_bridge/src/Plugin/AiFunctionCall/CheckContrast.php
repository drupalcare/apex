<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeAccessibilityValidatorInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Measures the contrast ratio between two colors, and says what it passes.
 *
 * A model states contrast ratios with no arithmetic behind them; this returns
 * a number APEX computed. The maths is `apex_schemes`'
 * `calculateContrastRatio()`, not reimplemented here.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:check_contrast',
  function_name: 'apex_check_contrast',
  name: 'Check color contrast',
  description: 'Measures the WCAG contrast ratio between two colors and reports which levels it passes (AA 4.5:1, AA Large 3:1, AAA 7:1). Use this to verify any color suggestion before presenting it as accessible — never state a ratio without calling this.',
  group: 'apex_design',
  module_dependencies: ['apex_schemes'],
  context_definitions: [
    'foreground' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Foreground color'),
      description: new TranslatableMarkup('The text or foreground color, as a hex value such as #1a2b3c.'),
      required: TRUE,
    ),
    'background' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Background color'),
      description: new TranslatableMarkup('The background color it sits on, as a hex value such as #ffffff.'),
      required: TRUE,
    ),
  ],
)]
final class CheckContrast extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;

  use SafeContextTrait;

  /**
   * The suite's contrast maths.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait, which
   * reassigns service properties on __wakeup().
   */
  protected ColorSchemeAccessibilityValidatorInterface $accessibilityValidator;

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
    $instance->accessibilityValidator = $container->get(
      ColorSchemeAccessibilityValidatorInterface::class,
    );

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

    $foreground = $this->contextValue('foreground');
    $background = $this->contextValue('background');

    if (!is_string($foreground) || !is_string($background)) {
      $this->setOutput('Both colors must be given as hex strings.');

      return;
    }

    $ratio = $this->accessibilityValidator
      ->calculateContrastRatio($foreground, $background);

    $this->setOutput(sprintf(
      "%s on %s: %.2f:1\n%s",
      $foreground,
      $background,
      $ratio,
      $this->verdict($ratio),
    ));
  }

  /**
   * States every WCAG level a ratio clears, and the nearest one it misses.
   *
   * The misses are reported too, so the AAA gap is visible when the stricter
   * level was asked for.
   *
   * @param float $ratio
   *   The measured contrast ratio.
   *
   * @return string
   *   A plain-language verdict.
   */
  private function verdict(float $ratio): string {
    $levels = [
      'AAA (7:1)' => 7.0,
      'AA (4.5:1)' => 4.5,
      'AA Large (3:1)' => 3.0,
    ];

    $passed = [];
    $failed = [];

    foreach ($levels as $label => $threshold) {
      if ($ratio >= $threshold) {
        $passed[] = $label;
        continue;
      }
      $failed[] = $label;
    }

    return match (TRUE) {
      $passed === [] => 'Fails every level. The lowest bar is AA Large at 3:1.',
      $failed === [] => 'Passes ' . implode(', ', $passed) . '.',
      default => 'Passes ' . implode(', ', $passed)
        . '. Fails ' . implode(', ', $failed) . '.',
    };
  }

}
