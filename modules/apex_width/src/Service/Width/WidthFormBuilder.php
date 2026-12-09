<?php

declare(strict_types=1);

namespace Drupal\apex_width\Service\Width;

use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface;
use Drupal\apex\Service\Form\Dimension\DimensionValueValidator;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_width\ApexWidthDefaults;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\node\NodeInterface;

/**
 * Builds per-node width override fields on node edit forms.
 *
 * This service encapsulates the form building logic for the node width
 * override UI, keeping the hook class focused on hook dispatch.
 *
 * @package Drupal\apex_width\Service\Width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class WidthFormBuilder implements WidthFormBuilderInterface {

  /**
   * Constructs a WidthFormBuilder object.
   *
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_width\Service\Width\WidthCalculatorInterface $widthCalculator
   *   The width calculator service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface $dimensionFieldBuilder
   *   The shared px/rem dimension field builder.
   */
  public function __construct(
    private readonly ThemeDetectionServiceInterface $themeDetection,
    private readonly WidthCalculatorInterface $widthCalculator,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly TranslationInterface $stringTranslation,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly DimensionFieldBuilderInterface $dimensionFieldBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildWidthFields(array &$form, FormStateInterface $form_state): void {
    if (!$this->isPerNodeWidthEnabled()) {
      return;
    }

    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return;
    }
    $node = $formObject->getEntity();
    if (!$node instanceof NodeInterface) {
      return;
    }

    // The DEFAULT theme, not the rendered one: this form renders in the admin
    // theme, and the width it names is the one the front end shows.
    $themeName = $this->frontEndThemeName();
    if ($themeName === NULL) {
      return;
    }

    // Get current width settings for this node.
    $siteWidth = $this->widthCalculator->getSiteWidth($themeName);
    $currentValue = $siteWidth['value'];
    $currentUnit = $siteWidth['unit'];
    $hasCustomWidth = FALSE;
    $nodeId = $node->id();

    // "Default: @default" shows the width that applies without an override:
    // the bundle width when configured, else the site width.
    $bundleWidth = $this->widthCalculator->getBundleWidth($node->bundle(), $themeName);
    $defaultValue = $bundleWidth['value'] ?? $siteWidth['value'];
    $defaultUnit = $bundleWidth['unit'] ?? $siteWidth['unit'];

    if ($nodeId) {
      $nodeWidth = $this->widthCalculator->getNodeWidth((int) $nodeId, $themeName);
      if ($nodeWidth !== NULL) {
        $currentValue = $nodeWidth['value'];
        $currentUnit = $nodeWidth['unit'];
        $hasCustomWidth = TRUE;
      }
    }

    // Place the field in the advanced tab set, as core's PathWidget does.
    if (!isset($form['advanced'])) {
      return;
    }

    $t = $this->stringTranslation;
    $form['apex_node_width'] = [
      '#type' => 'details',
      '#title' => $t->translate('Node Width')->render(),
      '#open' => $hasCustomWidth,
      '#group' => 'advanced',
      '#weight' => 35,
      // Not '#tree': the shared validator pairs '*_value' with its '*_unit'
      // sibling at the same level, which needs flat names.
      '#attributes' => [
        'class' => ['apex-node-width-form'],
      ],
      // The px/rem field needs its behavior; admin-dimension is the subset
      // of admin-settings without the accordion / vertical-tab code.
      '#attached' => ['library' => ['apex/admin-dimension']],
    ];

    // Enable checkbox.
    $form['apex_node_width']['apex_node_width_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $t->translate('Override width for this node')->render(),
      '#default_value' => $hasCustomWidth,
      '#description' => $t->translate('Enable to set a custom width for this node. Default: @default', ['@default' => $defaultValue . $defaultUnit])->render(),
    ];

    // Shared dimension builder: bounds from PX_RANGES, enforced by the same
    // validator as the theme-settings form.
    $form['apex_node_width']['apex_node_width'] = $this->dimensionFieldBuilder
      ->build(
        'apex_node_width',
        $t->translate('Width')->render(),
        $t->translate('0 clears the override for this node.')->render(),
        $currentValue,
        $currentUnit,
        ApexWidthDefaults::dimensionRange('node_width'),
        // Declaring '#element_validate' replaces core's defaults
        // (FormBuilder::doBuildForm() merges with "+="), so both parent
        // callbacks are required to keep '#min'/'#max' enforced.
        [
          '#element_validate' => [
            [DimensionValueValidator::class, 'validateDimensionValue'],
            [DimensionValueValidator::class, 'preserveFloatValue'],
          ],
          // 0 clears the override.
          DimensionValueValidator::ALLOW_ZERO_PROPERTY => TRUE,
        ],
        ['data-apex-width-field' => 'apex_node_width'],
      );
    $form['apex_node_width']['apex_node_width']['#states'] = [
      'visible' => [
        ':input[name="apex_node_width_enabled"]' => ['checked' => TRUE],
      ],
    ];

    // Persist via the Form API after ::save() gives a new node its ID, never
    // from the raw request, so unrelated node saves cannot write a width.
    $form['actions']['submit']['#submit'][] = 'apex_width_node_form_submit';
  }

  /**
   * {@inheritdoc}
   */
  public function isPerNodeWidthEnabled(): bool {
    // The DEFAULT theme, not the active one: node forms render in the
    // admin theme, so the active theme answers for the wrong theme.
    $themeName = $this->frontEndThemeName();
    if ($themeName === NULL) {
      return FALSE;
    }

    if (!$this->themeDetection->isApexBasedTheme($themeName)) {
      return FALSE;
    }

    return (bool) $this->themeSettingsProvider
      ->getSetting('width__per_node_on', $themeName);
  }

  /**
   * Gets the site's default (front-end) theme.
   *
   * @return string|null
   *   The default theme's machine name, or NULL when none is configured.
   */
  private function frontEndThemeName(): ?string {
    $themeName = $this->configFactory->get('system.theme')->get('default');

    return is_string($themeName) && $themeName !== '' ? $themeName : NULL;
  }

}
