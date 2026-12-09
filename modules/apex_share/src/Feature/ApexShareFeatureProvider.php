<?php

declare(strict_types=1);

namespace Drupal\apex_share\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Declares apex_share to the APEX Feature Registry.
 *
 * Registers share button settings keys and libraries with the
 * APEX Feature Registry for runtime sub-module awareness.
 *
 * @package Drupal\apex_share\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ApexShareFeatureProvider implements ApexFeatureProviderInterface {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_share';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return (string) $this->t('Share Buttons');
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return (string) $this->t('Configure social media share buttons on content.');
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'share__platforms_list',
      'share__content_types_list',
      'share__style',
      'share__size',
      'share__color_mode',
      'share__custom_color',
      'share__heading',
      'share__new_window_on',
      'share__copy_link_on',
      'share__web_share_on',
      'share__position',
      'share__shape',
      'share__fill',
      'share__tooltip_on',
      'share__separator_on',
      'share__print_on',
      'share__qrcode_on',
      'share__entrance',
      'share__hover',
      'share__scroll_toggle_on',
      'share__float_visible_count',
      'share__float_breakpoint_value',
      'share__float_breakpoint_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    return [
      'apex_share/share',
      'apex_share/position-float-left',
      'apex_share/position-float-right',
      'apex_share/position-bottom-bar',
      'apex_share/shape-rounded',
      'apex_share/shape-square',
      'apex_share/shape-pill',
      'apex_share/fill-solid',
      'apex_share/fill-outline',
      'apex_share/tooltip',
      'apex_share/separator',
      'apex_share/hover-bounce',
      'apex_share/hover-lift',
      'apex_share/hover-glow',
      'apex_share/entrance-fade',
      'apex_share/entrance-slide',
      'apex_share/scroll-toggle',
      'apex_share/print',
      'apex_share/qrcode',
      'apex_share/more-toggle',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return ['apex_social'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormWeight(): int {
    return 55;
  }

}
