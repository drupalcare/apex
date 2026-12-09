<?php

declare(strict_types=1);

namespace Drupal\apex_injector\Service\Injector;

use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;

/**
 * Attaches CSS and JavaScript to pages from file-based storage.
 *
 * Reads code from files in public://apex_injector/.
 * Checks enable flags from theme settings.
 *
 * @package Drupal\apex_injector\Service\Injector
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class InjectorAttacher implements InjectorAttacherInterface {

  /**
   * Constructs an InjectorAttacher service.
   *
   * @param \Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface $fileManager
   *   The file manager service.
   * @param \Drupal\apex_injector\Service\Injector\InjectorSanitizerInterface $sanitizer
   *   The CSS sanitizer service.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly InjectorFileManagerInterface $fileManager,
    private readonly InjectorSanitizerInterface $sanitizer,
    private readonly ApexInlineCssInjectorInterface $inlineCssInjector,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function attachInjections(array &$attachments, string $themeName): void {
    $this->attachInlineCss($attachments, $themeName);
    $this->attachDynamicCss($attachments, $themeName);
    $this->attachDynamicJs($attachments, $themeName);
  }

  /**
   * {@inheritdoc}
   */
  public function attachInlineCss(array &$attachments, string $themeName): void {
    // Check if enabled.
    if (!$this->isInlineCssEnabled($themeName)) {
      return;
    }

    // Check if file exists.
    if (!$this->fileManager->inlineCssFileExists($themeName)) {
      return;
    }

    // Read content from file.
    $cssContent = $this->fileManager->readInlineCssFile($themeName);
    if (empty($cssContent)) {
      return;
    }

    // Sanitize and compress the CSS.
    $processedCss = $this->sanitizer->processCss($cssContent);
    if (empty($processedCss)) {
      return;
    }

    // Inject as inline style tag.
    // Deliberately unlayered: pasted CSS should behave like sub-theme CSS, and
    // an @layer would demote it below every generated rule. See
    // docs/architecture/css-cascade-layers.md § Parse Order Contract.
    $this->inlineCssInjector->inject($attachments, $processedCss, 'apex_injector', 'inline');
  }

  /**
   * {@inheritdoc}
   */
  public function attachDynamicCss(array &$attachments, string $themeName): void {
    // Check if enabled.
    if (!$this->isDynamicCssEnabled($themeName)) {
      return;
    }

    // Check if file exists.
    if (!$this->fileManager->dynamicCssFileExists($themeName)) {
      return;
    }

    // Attach the library.
    $attachments['#attached']['library'][] = 'apex_injector/css-dynamic';
  }

  /**
   * {@inheritdoc}
   */
  public function attachDynamicJs(array &$attachments, string $themeName): void {
    // Check if enabled.
    if (!$this->isDynamicJsEnabled($themeName)) {
      return;
    }

    // Check if file exists.
    if (!$this->fileManager->dynamicJsFileExists($themeName)) {
      return;
    }

    // Attach the library.
    $attachments['#attached']['library'][] = 'apex_injector/js-dynamic';
  }

  /**
   * {@inheritdoc}
   */
  public function isInlineCssEnabled(string $themeName): bool {
    $value = $this->themeSettingsProvider->getSetting(
      InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON,
      $themeName
    );
    return (bool) $value;
  }

  /**
   * {@inheritdoc}
   */
  public function isDynamicCssEnabled(string $themeName): bool {
    $value = $this->themeSettingsProvider->getSetting(
      InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON,
      $themeName
    );
    return (bool) $value;
  }

  /**
   * {@inheritdoc}
   */
  public function isDynamicJsEnabled(string $themeName): bool {
    $value = $this->themeSettingsProvider->getSetting(
      InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON,
      $themeName
    );
    return (bool) $value;
  }

}
