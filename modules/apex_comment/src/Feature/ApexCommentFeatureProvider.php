<?php

declare(strict_types=1);

namespace Drupal\apex_comment\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_comment to the APEX Feature Registry.
 *
 * @package Drupal\apex_comment\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexCommentFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_comment';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Comment Settings';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Configure comment display, author, date, and form position.';
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'comment__author_first_on',
      'comment__form_position',
      'comment__show_author_on',
      'comment__show_date_on',
      'comment__show_picture_on',
      'comment__show_permalink_on',
      'comment__show_new_indicator_on',
      'comment__date_format',
      'comment__title_tag',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return ['apex_comment/comment'];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 30;
  }

}
