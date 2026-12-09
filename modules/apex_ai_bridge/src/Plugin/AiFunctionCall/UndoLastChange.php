<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_ai_bridge\Service\Snapshot\ChangeSnapshotInterface;
use Drupal\apex_ai_bridge\Tool\PermissionGateTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Takes back the last change these tools made — colors or settings.
 *
 * This is what makes "apply immediately" defensible. `ChangeSnapshot` keeps
 * one stack, so "the last change" means exactly that, whichever kind it was.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:undo_last_change',
  function_name: 'apex_undo_last_change',
  name: 'Undo the last APEX change',
  description: 'Reverts the most recent change made by these tools — a color change or a theme settings change, whichever happened last. Offer this whenever the user is unhappy with something you applied. It only undoes changes made through these tools, not edits made in the theme settings form.',
  group: 'apex_design',
  module_dependencies: ['apex_color'],
)]
final class UndoLastChange extends FunctionCallBase implements ExecutableFunctionCallInterface {

  use PermissionGateTrait;

  /**
   * The undo history.
   *
   * Not readonly: PluginBase carries DependencySerializationTrait.
   */
  protected ChangeSnapshotInterface $snapshot;

  /**
   * Which theme's history to pop.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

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
    $instance->snapshot = $container->get(ChangeSnapshotInterface::class);
    $instance->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    $instance->currentUser = $container->get('current_user');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    // Undo writes theme settings, so it needs what the writes needed.
    if ($this->refusedFor('administer themes')) {
      return;
    }

    if (!$this->themeDetection->isApexTheme()) {
      $this->setOutput('The active theme is not APEX-based.');

      return;
    }

    $themeName = $this->themeDetection->getActiveThemeName();
    $result = $this->snapshot->restoreLast($themeName);

    if ($result === NULL) {
      // "Nothing to undo" is a normal answer, not a failure.
      $this->setOutput(
        'There is nothing to undo — no change has been made through these '
        . 'tools on this theme.',
      );

      return;
    }

    $what = $result['kind'] === ChangeSnapshotInterface::KIND_COLORS
      ? 'color setting(s)'
      : 'theme setting(s)';

    $heading = sprintf(
      'Reverted %d %s on %s. %d further undo step(s) available.',
      $result['restored'],
      $what,
      $themeName,
      $this->snapshot->count($themeName),
    );
    $lines = [$heading];

    // A previously unset setting comes back as its declared default; the
    // notes tell the user which.
    foreach ($result['notes'] as $note) {
      $lines[] = '  ' . $note;
    }

    $this->setOutput(implode("\n", $lines));
  }

}
