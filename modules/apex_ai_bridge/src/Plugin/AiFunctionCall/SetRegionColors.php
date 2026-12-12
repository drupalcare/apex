<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_ai_bridge\Service\Snapshot\ChangeSnapshotInterface;
use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_color\ColorSettingKey;
use Drupal\apex_color\Service\Color\RegionColorStateWriterInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Sets region colors, and reports what actually landed.
 *
 * `RegionColorStateWriter::writeState()` validates every entry and silently
 * skips what fails, returning TRUE regardless
 * (`RegionColorStateWriter.php:50-88`). A model told "success" after a no-op
 * would misreport, so this reads every key back and says which changed and
 * which were rejected. Validation stays in `writeState()`; no sanitizer is
 * called here.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:set_region_colors',
  function_name: 'apex_set_region_colors',
  name: 'Set APEX region colors',
  description: 'Applies colors to regions of the active APEX theme immediately. Takes a JSON object of {"region": {"attribute": "#hex"}}, for example {"header": {"background": "#1a4b8c", "text": "#ffffff"}}. Call apex_list_regions for valid region names and apex_check_contrast before applying, and tell the user the change is live and can be undone with apex_undo_last_change.',
  group: 'apex_design',
  module_dependencies: ['apex_color'],
  context_definitions: [
    'changes' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Color changes'),
      description: new TranslatableMarkup('A JSON object mapping region machine names to attribute/color pairs, e.g. {"header":{"background":"#1a4b8c"}}.'),
      required: TRUE,
    ),
  ],
)]
final class SetRegionColors extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;
  use SafeContextTrait;

  /**
   * The one service that writes region colors.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait.
   */
  protected RegionColorStateWriterInterface $stateWriter;

  /**
   * Records what to undo, before the write happens.
   */
  protected ChangeSnapshotInterface $snapshot;

  /**
   * Which theme's settings are being changed.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Used to read values back after the write.
   */
  protected ConfigFactoryInterface $configFactory;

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
    $instance->stateWriter = $container->get(RegionColorStateWriterInterface::class);
    $instance->snapshot = $container->get(ChangeSnapshotInterface::class);
    $instance->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    $instance->configFactory = $container->get('config.factory');
    $instance->currentUser = $container->get('current_user');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    // The same permission the live editor gates on; the agent runs as whoever
    // is chatting. Theme settings are config, not an entity, so there is no
    // entity access to ask.
    if ($this->refusedFor('administer themes')) {
      return;
    }

    if (!$this->themeDetection->isApexTheme()) {
      $this->setOutput('The active theme is not APEX-based, so there are no APEX region colors to set.');

      return;
    }

    $diff = $this->parseChanges($this->contextValue('changes'));

    if ($diff === NULL) {
      $this->setOutput('The changes must be a JSON object of {"region": {"attribute": "#hex"}}.');

      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();

    // Capture before the write and commit after it: commitColors() re-reads,
    // so a fully rejected request leaves the undo history untouched.
    $before = $this->snapshot->captureColors($diff, $themeName);
    $this->stateWriter->writeState($diff, $themeName);
    $this->snapshot->commitColors($before, $themeName);

    $this->setOutput($this->report($diff, $themeName));
  }

  /**
   * Decodes the model's JSON argument into a writeState() diff.
   *
   * @param mixed $raw
   *   The raw context value.
   *
   * @return array<string, array<string, string>>|null
   *   The diff, or NULL when the argument is not a usable object.
   */
  private function parseChanges(mixed $raw): ?array {
    if (!is_string($raw) || $raw === '') {
      return NULL;
    }

    $decoded = json_decode($raw, TRUE);

    if (!is_array($decoded) || $decoded === []) {
      return NULL;
    }

    $diff = [];

    foreach ($decoded as $region => $attributes) {
      // Untrusted shape: this came from a language model.
      if (!is_string($region) || !is_array($attributes)) {
        continue;
      }

      foreach ($attributes as $attribute => $value) {
        if (!is_string($attribute) || !is_string($value)) {
          continue;
        }
        $diff[$region][$attribute] = $value;
      }
    }

    return $diff === [] ? NULL : $diff;
  }

  /**
   * Reads every requested key back and reports what actually changed.
   *
   * @param array<string, array<string, string>> $diff
   *   What was requested.
   * @param string $themeName
   *   The theme that was written to.
   *
   * @return string
   *   A per-key account, plus the undo hint.
   */
  private function report(array $diff, string $themeName): string {
    $config = $this->configFactory->get($themeName . '.settings');
    $applied = [];
    $rejected = [];

    foreach ($diff as $region => $attributes) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($region)) {
        continue;
      }

      foreach ($attributes as $attribute => $requested) {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!is_string($attribute)) {
          continue;
        }

        $stored = $config->get(ColorSettingKey::build($region, $attribute));

        if (is_string($stored) && strcasecmp($stored, $requested) === 0) {
          $applied[] = sprintf('%s.%s = %s', $region, $attribute, $stored);
          continue;
        }

        $rejected[] = sprintf('%s.%s (%s)', $region, $attribute, $requested);
      }
    }

    $lines = [];

    if ($applied !== []) {
      $lines[] = sprintf('Applied to %s:', $themeName);
      foreach ($applied as $line) {
        $lines[] = '  ' . $line;
      }
    }

    if ($rejected !== []) {
      // The writer skips silently, so name the likely causes.
      $lines[] = 'Not applied — the region or attribute name is unknown, or '
        . 'the color is not a valid CSS color:';
      foreach ($rejected as $line) {
        $lines[] = '  ' . $line;
      }
      $lines[] = 'Call apex_list_regions for valid region names.';
    }

    if ($applied !== []) {
      $lines[] = sprintf(
        'This is live on the site now. Undo with apex_undo_last_change (%d step(s) available).',
        $this->snapshot->count($themeName),
      );
    }

    return implode("\n", $lines);
  }

}
