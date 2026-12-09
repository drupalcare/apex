<?php

declare(strict_types=1);

namespace Drupal\apex\Event;

use Drupal\apex\Form\ApexFormLocation;
use Drupal\Component\EventDispatcher\Event;
use Drupal\Core\Form\FormStateInterface;

/**
 * Event dispatched during theme settings form building.
 *
 * This event allows APEX sub-modules to add their sections to the
 * theme settings form in a controlled, priority-based order.
 *
 * Priority guidelines for subscribers:
 * - 100: Blueprint/overview sections (runs first, adds to top)
 * - 75: Global settings sections
 * - 50: Region-specific sections (color, styling)
 * - 25: Advanced/developer sections
 * - 0: Default priority
 *
 * Recommended: Use ApexFormLocation enum for type-safe form paths:
 * @code
 * $location = ApexFormLocation::GLOBAL_LAYOUT_DIMENSIONS;
 * $event->addToLocation($location, 'my_field', $fieldDefinition);
 * @endcode
 *
 * @package Drupal\apex\Event
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsFormEvent extends Event {

  /**
   * Section order map: section_key => [module_name, sub_index].
   *
   * Populated by registerSection() so the form alter can apply weights
   * without hardcoding section keys.
   *
   * @var array<string, array{string, int}>
   */
  private array $sectionOrderMap = [];

  /**
   * Constructs a ThemeSettingsFormEvent.
   *
   * @param array<string, mixed> $form
   *   The form array (passed by reference via getter/setter).
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state.
   * @param string $themeName
   *   The machine name of the theme being configured.
   */
  public function __construct(
    private array $form,
    private readonly FormStateInterface $formState,
    private readonly string $themeName,
  ) {}

  /**
   * Registers a top-level apex_settings section for form order resolution.
   *
   * Call this when adding a top-level section so the coordinator can assign
   * #weight from the feature registry order without a central section map.
   *
   * @param string $sectionKey
   *   The key under $form['apex_settings'] (e.g. 'predefined_color_schemes').
   * @param string $moduleName
   *   The owning module (e.g. 'apex_schemes').
   * @param int $subIndex
   *   Sub-order within the same module (default 0).
   *
   * @return $this
   */
  public function registerSection(string $sectionKey, string $moduleName, int $subIndex = 0): self {
    $this->sectionOrderMap[$sectionKey] = [$moduleName, $subIndex];
    return $this;
  }

  /**
   * Gets the section order map for form weight assignment.
   *
   * @return array<string, array{string, int}>
   *   Map of section_key => [module_name, sub_index].
   */
  public function getSectionOrderMap(): array {
    return $this->sectionOrderMap;
  }

  /**
   * Gets the form array.
   *
   * @return array<string, mixed>
   *   The form array.
   */
  public function getForm(): array {
    return $this->form;
  }

  /**
   * Sets the form array.
   *
   * @param array<string, mixed> $form
   *   The modified form array.
   *
   * @return $this
   */
  public function setForm(array $form): self {
    $this->form = $form;
    return $this;
  }

  /**
   * Gets the form state.
   *
   * @return \Drupal\Core\Form\FormStateInterface
   *   The form state.
   */
  public function getFormState(): FormStateInterface {
    return $this->formState;
  }

  /**
   * Gets the theme name being configured.
   *
   * @return string
   *   The theme machine name.
   */
  public function getThemeName(): string {
    return $this->themeName;
  }

  /**
   * Checks if the apex_settings container exists in the form.
   *
   * @return bool
   *   TRUE if apex_settings exists.
   */
  public function hasApexSettings(): bool {
    return isset($this->form['apex_settings']);
  }

  /**
   * Gets a specific section from apex_settings.
   *
   * @param string $section
   *   The section key (e.g., 'blueprint', 'global', 'header').
   *
   * @return array<string, mixed>|null
   *   The section array or NULL if not found.
   */
  public function getSection(string $section): ?array {
    return $this->form['apex_settings'][$section] ?? NULL;
  }

  /**
   * Sets a specific section in apex_settings.
   *
   * @param string $section
   *   The section key.
   * @param array<string, mixed> $content
   *   The section content.
   *
   * @return $this
   */
  public function setSection(string $section, array $content): self {
    $this->form['apex_settings'][$section] = $content;
    return $this;
  }

  /**
   * Adds content to an existing section.
   *
   * @param string $section
   *   The section key.
   * @param string $key
   *   The key for the new content.
   * @param array<string, mixed> $content
   *   The content to add.
   *
   * @return $this
   */
  public function addToSection(string $section, string $key, array $content): self {
    if (isset($this->form['apex_settings'][$section])) {
      $this->form['apex_settings'][$section][$key] = $content;
    }
    return $this;
  }

  /**
   * Checks if a form location exists.
   *
   * @param \Drupal\apex\Form\ApexFormLocation $location
   *   The form location to check.
   *
   * @return bool
   *   TRUE if the location exists in the form.
   */
  public function locationExists(ApexFormLocation $location): bool {
    return $location->exists($this->form);
  }

  /**
   * Adds a field to a specific form location.
   *
   * This is the preferred way to add fields as it uses type-safe locations.
   *
   * @param \Drupal\apex\Form\ApexFormLocation $location
   *   The form location.
   * @param string $fieldName
   *   The field machine name.
   * @param array<string, mixed> $fieldDefinition
   *   The field definition array.
   *
   * @return bool
   *   TRUE if the field was added, FALSE if location doesn't exist.
   */
  public function addToLocation(ApexFormLocation $location, string $fieldName, array $fieldDefinition): bool {
    if (!$location->addField($this->form, $fieldName, $fieldDefinition)) {
      return FALSE;
    }
    return TRUE;
  }

  /**
   * Adds multiple fields to a specific form location.
   *
   * @param \Drupal\apex\Form\ApexFormLocation $location
   *   The form location.
   * @param array<string|int, array<string, mixed>> $fields
   *   Array of fields keyed by field name.
   *
   * @return bool
   *   TRUE if all fields were added.
   */
  public function addFieldsToLocation(ApexFormLocation $location, array $fields): bool {
    if (!$location->exists($this->form)) {
      return FALSE;
    }

    foreach ($fields as $fieldName => $fieldDefinition) {
      // Scalar gate: skip integer keys (indexed arrays from sequences).
      if (!is_string($fieldName)) {
        continue;
      }

      $location->addField($this->form, $fieldName, $fieldDefinition);
    }
    return TRUE;
  }

  /**
   * Gets a reference to the element at a specific location.
   *
   * @param \Drupal\apex\Form\ApexFormLocation $location
   *   The form location.
   *
   * @return array<string, mixed>|null
   *   The element array or NULL if not found.
   */
  public function getLocationElement(ApexFormLocation $location): ?array {
    return $location->getElement($this->form);
  }

  /**
   * Ensures a location exists, creating it if necessary.
   *
   * Useful for creating custom tabs or sections.
   *
   * @param \Drupal\apex\Form\ApexFormLocation $location
   *   The form location.
   * @param array<string, mixed> $defaults
   *   Default properties for created elements.
   *
   * @return bool
   *   TRUE if location exists or was created.
   */
  public function ensureLocationExists(ApexFormLocation $location, array $defaults = []): bool {
    return $location->ensureExists($this->form, $defaults);
  }

}
