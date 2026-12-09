<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Service\RegionBackground;

use Drupal\Core\Form\FormStateInterface;

/**
 * Builds the per-region "Backgrounds" tab form fields.
 *
 * @package Drupal\apex_region_backgrounds\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionBackgroundFormBuilderInterface {

  /**
   * Populates a Backgrounds tab container with form fields.
   *
   * @param array<string, mixed> $element
   *   The tab's details element (passed by reference).
   * @param string $regionId
   *   The region machine name.
   * @param string $themeName
   *   The active theme name (for default values).
   */
  public function buildFields(
    array &$element,
    string $regionId,
    string $themeName,
  ): void;

  /**
   * Processes file uploads and removals for all regions.
   *
   * Call from a validate or early submit handler. Saves uploaded
   * files to `public://apex-region-backgrounds/{region}/`, updates
   * the `region_backgrounds__{region}__image_file_uri` form value, and deletes
   * removed files from disk.
   *
   * @param array<string, mixed> $form
   *   The complete form array.
   * @param \Drupal\Core\Form\FormStateInterface $formState
   *   The form state.
   * @param string $themeName
   *   The theme being configured.
   */
  public function processImageUploads(
    array &$form,
    FormStateInterface $formState,
    string $themeName,
  ): void;

}
