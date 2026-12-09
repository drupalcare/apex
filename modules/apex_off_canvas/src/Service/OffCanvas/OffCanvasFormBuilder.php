<?php

declare(strict_types=1);

namespace Drupal\apex_off_canvas\Service\OffCanvas;

use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Provides off-canvas form builder service.
 *
 * Builds theme settings form elements for configuring the
 * off-canvas navigation menu appearance and behavior.
 *
 * @package Drupal\apex_off_canvas\Service\OffCanvas
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class OffCanvasFormBuilder implements OffCanvasFormBuilderInterface {

  /**
   * Constructs an OffCanvasFormBuilder service.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   */
  public function __construct(
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildPositionSelect(?string $defaultValue = NULL): array {
    return [
      '#type' => 'select',
      '#title' => $this->stringTranslation->translate('Off-Canvas Position'),
      '#description' => $this->stringTranslation->translate('Choose which side of the screen the off-canvas panel slides in from.'),
      '#options' => [
        'right' => $this->stringTranslation->translate('Right (Default)'),
        'left' => $this->stringTranslation->translate('Left'),
      ],
      '#default_value' => $defaultValue ?? OffCanvasConfigInterface::DEFAULT_POSITION,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildAnimationSpeedField(?int $defaultValue = NULL): array {
    return [
      '#type' => 'number',
      '#title' => $this->stringTranslation->translate('Animation Speed'),
      '#description' => $this->stringTranslation->translate('Duration of the off-canvas open/close animation in milliseconds.'),
      '#default_value' => $defaultValue ?? OffCanvasConfigInterface::DEFAULT_ANIMATION_SPEED,
      '#min' => 0,
      '#max' => 2000,
      '#step' => 50,
      '#field_suffix' => 'ms',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildZindexField(?int $defaultValue = NULL): array {
    return [
      '#type' => 'number',
      '#title' => $this->stringTranslation->translate('Z-Index'),
      '#description' => $this->stringTranslation->translate('The z-index value for the off-canvas panel. Higher values appear above other elements.'),
      '#default_value' => $defaultValue ?? OffCanvasConfigInterface::DEFAULT_ZINDEX,
      '#min' => 100,
      '#max' => 99999,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildWidthSmallFieldset(?int $minDefault = NULL, ?int $maxDefault = NULL): array {
    return [
      '#type' => 'fieldset',
      '#title' => $this->stringTranslation->translate('Width - Small Screen'),
      '#description' => $this->stringTranslation->translate('Off-canvas width for screens narrower than 768px.'),
      'off_canvas__width_sm_min' => [
        '#type' => 'number',
        '#title' => $this->stringTranslation->translate('Minimum Width'),
        '#description' => $this->stringTranslation->translate('Minimum width of the off-canvas panel in pixels.'),
        '#default_value' => $minDefault ?? OffCanvasConfigInterface::DEFAULT_WIDTH_SM_MIN,
        '#min' => 100,
        '#max' => 800,
        '#field_suffix' => 'px',
      ],
      'off_canvas__width_sm_max' => [
        '#type' => 'number',
        '#title' => $this->stringTranslation->translate('Maximum Width'),
        '#description' => $this->stringTranslation->translate('Maximum width of the off-canvas panel in pixels.'),
        '#default_value' => $maxDefault ?? OffCanvasConfigInterface::DEFAULT_WIDTH_SM_MAX,
        '#min' => 100,
        '#max' => 800,
        '#field_suffix' => 'px',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildWidthLargeFieldset(?int $minDefault = NULL, ?int $maxDefault = NULL): array {
    return [
      '#type' => 'fieldset',
      '#title' => $this->stringTranslation->translate('Width - Large Screen'),
      '#description' => $this->stringTranslation->translate('Off-canvas width for screens 768px and wider.'),
      'off_canvas__width_lg_min' => [
        '#type' => 'number',
        '#title' => $this->stringTranslation->translate('Minimum Width'),
        '#description' => $this->stringTranslation->translate('Minimum width of the off-canvas panel in pixels.'),
        '#default_value' => $minDefault ?? OffCanvasConfigInterface::DEFAULT_WIDTH_LG_MIN,
        '#min' => 100,
        '#max' => 1000,
        '#field_suffix' => 'px',
      ],
      'off_canvas__width_lg_max' => [
        '#type' => 'number',
        '#title' => $this->stringTranslation->translate('Maximum Width'),
        '#description' => $this->stringTranslation->translate('Maximum width of the off-canvas panel in pixels.'),
        '#default_value' => $maxDefault ?? OffCanvasConfigInterface::DEFAULT_WIDTH_LG_MAX,
        '#min' => 100,
        '#max' => 1000,
        '#field_suffix' => 'px',
      ],
    ];
  }

}
