<?php

declare(strict_types=1);

namespace Drupal\apex_style\Service\Style;

use Drupal\apex_style\ApexStyleDefaults;
use Drupal\Component\Utility\Html;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\user\UserInterface;

/**
 * Provides entity-aware body class builder service.
 *
 * Generates body CSS classes based on the current route entity
 * (node, taxonomy term, user, view) and per-class-type theme settings.
 *
 * @package Drupal\apex_style\Service\Style
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BodyClassBuilder implements BodyClassBuilderInterface {

  /**
   * Constructs a BodyClassBuilder service.
   *
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildClasses(string $themeName): array {
    $classes = [];

    $this->addNodeClasses($classes, $themeName);
    $this->addViewClasses($classes, $themeName);
    $this->addTaxonomyClasses($classes, $themeName);
    $this->addUserClasses($classes, $themeName);

    return $classes;
  }

  /**
   * Adds node-related body classes.
   *
   * @param string[] $classes
   *   The classes array, passed by reference.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addNodeClasses(array &$classes, string $themeName): void {
    $node = $this->routeMatch->getParameter('node');

    if (!$node instanceof NodeInterface) {
      return;
    }

    if ($this->isEnabled('style__body_class_node_id_on', $themeName)) {
      $classes[] = 'page-node-' . $node->id();
    }

    if ($this->isEnabled('style__body_class_node_type_on', $themeName)) {
      $classes[] = 'page-node-type-' . Html::getClass($node->bundle());
    }
  }

  /**
   * Adds view-related body classes.
   *
   * @param string[] $classes
   *   The classes array, passed by reference.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addViewClasses(array &$classes, string $themeName): void {
    if (!$this->isEnabled('style__body_class_view_id_on', $themeName)) {
      return;
    }

    $viewId = $this->routeMatch->getParameter('view_id');

    if ($viewId !== NULL && is_string($viewId)) {
      $classes[] = 'page-view-' . Html::getClass($viewId);
    }
  }

  /**
   * Adds taxonomy-related body classes.
   *
   * @param string[] $classes
   *   The classes array, passed by reference.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addTaxonomyClasses(array &$classes, string $themeName): void {
    $term = $this->routeMatch->getParameter('taxonomy_term');

    if (!$term instanceof TermInterface) {
      return;
    }

    if ($this->isEnabled('style__body_class_taxonomy_on', $themeName)) {
      $classes[] = 'page-taxonomy-term-' . $term->id();
    }

    if ($this->isEnabled('style__body_class_vocabulary_on', $themeName)) {
      $classes[] = 'page-vocabulary-' . Html::getClass($term->bundle());
    }
  }

  /**
   * Adds user-related body classes.
   *
   * @param string[] $classes
   *   The classes array, passed by reference.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addUserClasses(array &$classes, string $themeName): void {
    if (!$this->isEnabled('style__body_class_user_id_on', $themeName)) {
      return;
    }

    $user = $this->routeMatch->getParameter('user');

    if ($user instanceof UserInterface) {
      $classes[] = 'page-user-' . $user->id();
    }
  }

  /**
   * Checks whether a body-class theme setting is enabled.
   *
   * Falls back to ApexStyleDefaults::SCHEMA_DEFAULTS (the owner, pinned
   * against the schema by ApexStyleDefaultsDriftTest) when the key is not
   * stored, because core never applies a config-schema default_value and
   * ThemeSettingsProvider::getSetting() reads only what the theme seeded.
   *
   * @param string $key
   *   The theme-settings key.
   * @param string $themeName
   *   The theme machine name.
   *
   * @return bool
   *   TRUE when the setting is enabled.
   */
  private function isEnabled(string $key, string $themeName): bool {
    $value = $this->themeSettingsProvider->getSetting($key, $themeName);

    if ($value === NULL || $value === '') {
      return (bool) (ApexStyleDefaults::SCHEMA_DEFAULTS[$key] ?? FALSE);
    }

    return (bool) $value;
  }

}
