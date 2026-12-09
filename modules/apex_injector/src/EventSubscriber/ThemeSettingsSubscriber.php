<?php

declare(strict_types=1);

namespace Drupal\apex_injector\EventSubscriber;

use Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface;
use Drupal\apex_injector\Service\Injector\InjectorOptionsProviderInterface;
use Drupal\apex_injector\Service\Injector\InjectorSanitizerInterface;
use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\apex_theme_settings\Service\Settings\AccordionIconRegistry;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_injector theme settings form integration.
 *
 * Creates the Code Injection accordion with vertical tabs for custom code:
 * - CSS Injector: Inline CSS injected into page head
 * - CSS Dynamic: CSS loaded as external file
 * - JavaScript Dynamic: JS loaded as external file.
 *
 * File-based storage architecture:
 * - Code content stored in files (public://apex_injector/)
 * - Enable flags stored in theme settings
 * - Files written only on form submit
 *
 * Priority 65 ensures Code Injection appears after Blueprint but before Global.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;
  use ThemeSettingsAccessTrait;

  /**
   * The permission required to view or edit injected code.
   *
   * Injected JS/CSS runs on every page for every visitor, so it is gated by
   * a dedicated restrict-access permission rather than the broad
   * theme-settings permission.
   */
  private const PERMISSION = 'administer apex code injection';

  /**
   * The three code textareas: form transport, never theme settings.
   *
   * Each submits at the top level (`#parents`) and its content lives in a
   * file, so none of them may reach `{theme}.settings`.
   */
  private const CONTENT_FIELDS = [
    'css_inline_content',
    'css_dynamic_content',
    'js_dynamic_content',
  ];

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface $fileManager
   *   The file manager service.
   * @param \Drupal\apex_injector\Service\Injector\InjectorSanitizerInterface $sanitizer
   *   The CSS sanitizer service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user, for the code-injection permission check.
   */
  public function __construct(
    private readonly InjectorFileManagerInterface $fileManager,
    private readonly InjectorSanitizerInterface $sanitizer,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 65],
    ];
  }

  /**
   * Adds Code Injection section with CSS/JS injection settings.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    if (!$event->hasApexSettings()) {
      return;
    }

    $form = $event->getForm();
    $themeName = $event->getThemeName();

    $this->buildCodeFusionSection($form, $themeName);
    $event->registerSection('code_fusion', 'apex_injector', 0);

    // Unshifted, not appended: the handler must remove the code values from
    // the form state BEFORE core's save writes every value into config
    // (ThemeSettingsForm.php:533). Appended, it ran after that save.
    array_unshift($form['#submit'], [$this, 'submitForm']);

    $event->setForm($form);
  }

  /**
   * Builds the Code Injection accordion with vertical tabs.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildCodeFusionSection(array &$form, string $themeName): void {
    // Create the main Code Injection accordion. The whole section — and every
    // field under it — is gated by the dedicated code-injection permission;
    // #access on the container propagates to all children.
    $form['apex_settings']['code_fusion'] = [
      '#type' => 'details',
      '#title' => AccordionIconRegistry::buildTitle($this->t('Code Injection'), 'code_fusion'),
      '#description' => $this->t('Inject custom CSS and JavaScript code into your theme. Code is stored in files for better performance and clean config exports.'),
      '#collapsible' => TRUE,
      '#collapsed' => TRUE,
      '#weight' => -90,
      '#access' => $this->currentUser->hasPermission(self::PERMISSION),
    ];

    // Prominent risk notice: injected code is site-wide code execution.
    $form['apex_settings']['code_fusion']['security_warning'] = [
      '#type' => 'container',
      '#weight' => -100,
      '#attributes' => ['class' => ['messages', 'messages--warning']],
      'message' => [
        '#markup' => $this->t('Code entered here runs on every page for every visitor. It can read cookies, alter forms, and send data off-site — treat it as full control of the site. Only trusted administrators with the "Administer APEX code injection" permission can edit this section.'),
      ],
    ];

    $form['apex_settings']['code_fusion']['code_fusion_tabs'] = [
      '#type' => 'vertical_tabs',
      // Without '#tree' each pane's '#parents' is its own key alone, so the
      // rendered id is 'edit-css-injector' (FormBuilder.php:1117, :1043). An
      // unmatched '#default_tab' is ignored and core opens the first pane
      // (core/misc/vertical-tabs.js:104, 111-119); TabPaneIdCollisionDriftTest
      // guards it.
      '#default_tab' => 'edit-css-injector',
    ];

    // CSS Injector Tab.
    $this->buildCssInlineTab($form, $themeName);

    // CSS Dynamic Tab.
    $this->buildCssDynamicTab($form, $themeName);

    // JavaScript Dynamic Tab.
    $this->buildJsDynamicTab($form, $themeName);
  }

  /**
   * Builds the CSS Inline (Injector) tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildCssInlineTab(array &$form, string $themeName): void {
    $form['apex_settings']['code_fusion']['css_injector'] = [
      '#type' => 'details',
      '#title' => $this->t('CSS Injector'),
      '#group' => 'code_fusion_tabs',
      '#weight' => -10,
      '#id' => 'edit-css-injector',
    ];

    // Enable checkbox.
    $form['apex_settings']['code_fusion']['css_injector'][InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId(InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON),
      '#title' => $this->t('Enable CSS Injector'),
      '#description' => $this->t('When enabled, the CSS below will be injected inline into the page head. Unchecking this and saving permanently deletes the CSS below.'),
      '#default_value' => $this->getBoolSetting(
        InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON,
        $themeName
      ),
    ];

    // Content textarea - reads from file.
    // #parents submits this field at top level so it survives after
    // apex_theme_settings_normalize_values_submit() unsets apex_settings.
    $form['apex_settings']['code_fusion']['css_injector']['css_inline_content'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Inline CSS Code'),
      '#description' => $this->t('CSS code to inject directly into the page head. Best for small snippets that modify the look and feel globally. Content is stored in a file, not in the database.'),
      '#default_value' => $this->fileManager->readInlineCssFile($themeName),
      '#rows' => 12,
      '#parents' => ['css_inline_content'],
      '#attributes' => [
        'data-module' => 'apex_injector',
        'spellcheck' => 'false',
      ],
      '#states' => [
        'visible' => [
          ApexFormLocation::CODE_FUSION_CSS_INJECTOR->getCheckboxSelector(InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON) => ['checked' => TRUE],
        ],
      ],
    ];
  }

  /**
   * Builds the CSS Dynamic tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildCssDynamicTab(array &$form, string $themeName): void {
    $form['apex_settings']['code_fusion']['css_dynamic'] = [
      '#type' => 'details',
      '#title' => $this->t('CSS Dynamic'),
      '#group' => 'code_fusion_tabs',
      '#weight' => -8,
      '#id' => 'edit-css-dynamic',
    ];

    // Enable checkbox.
    $form['apex_settings']['code_fusion']['css_dynamic'][InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId(InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON),
      '#title' => $this->t('Enable Dynamic CSS'),
      '#description' => $this->t('When enabled, the CSS below will be loaded as an external file for better caching. Unchecking this and saving permanently deletes the CSS below.'),
      '#default_value' => $this->getBoolSetting(
        InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON,
        $themeName
      ),
    ];

    // Content textarea - reads from file.
    // #parents submits this field at top level so it survives after
    // apex_theme_settings_normalize_values_submit() unsets apex_settings.
    $form['apex_settings']['code_fusion']['css_dynamic']['css_dynamic_content'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Dynamic CSS Code'),
      '#description' => $this->t('CSS code saved to a dedicated file that loads across your site. Ideal for substantial CSS customizations that benefit from browser caching. Content is stored in a file, not in the database.'),
      '#default_value' => $this->fileManager->readDynamicCssFile($themeName),
      '#rows' => 12,
      '#parents' => ['css_dynamic_content'],
      '#attributes' => [
        'data-module' => 'apex_injector',
        'spellcheck' => 'false',
      ],
      '#states' => [
        'visible' => [
          ApexFormLocation::CODE_FUSION_CSS_DYNAMIC->getCheckboxSelector(InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON) => ['checked' => TRUE],
        ],
      ],
    ];
  }

  /**
   * Builds the JavaScript Dynamic tab.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function buildJsDynamicTab(array &$form, string $themeName): void {
    $form['apex_settings']['code_fusion']['js_dynamic'] = [
      '#type' => 'details',
      '#title' => $this->t('JavaScript Dynamic'),
      '#group' => 'code_fusion_tabs',
      '#weight' => -6,
      '#id' => 'edit-js-dynamic',
    ];

    // Enable checkbox.
    $form['apex_settings']['code_fusion']['js_dynamic'][InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId(InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON),
      '#title' => $this->t('Enable Dynamic JavaScript'),
      '#description' => $this->t('When enabled, the JavaScript below will be loaded as an external file. Unchecking this and saving permanently deletes the JavaScript below.'),
      '#default_value' => $this->getBoolSetting(
        InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON,
        $themeName
      ),
    ];

    // Content textarea - reads from file.
    // #parents submits this field at top level so it survives after
    // apex_theme_settings_normalize_values_submit() unsets apex_settings.
    $form['apex_settings']['code_fusion']['js_dynamic']['js_dynamic_content'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Dynamic JavaScript Code'),
      // The library declares core/drupal, core/drupalSettings and core/once,
      // not jQuery, which APEX does not load.
      '#description' => $this->t('JavaScript code saved to a dedicated file. Drupal behaviors, drupalSettings and once are available; jQuery is not loaded by APEX. Content is stored in a file, not in the database.'),
      '#default_value' => $this->fileManager->readDynamicJsFile($themeName),
      '#rows' => 12,
      '#parents' => ['js_dynamic_content'],
      '#attributes' => [
        'data-module' => 'apex_injector',
        'spellcheck' => 'false',
      ],
      '#states' => [
        'visible' => [
          ApexFormLocation::CODE_FUSION_JS_DYNAMIC->getCheckboxSelector(InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON) => ['checked' => TRUE],
        ],
      ],
    ];
  }

  /**
   * Form submit handler - keeps code out of config and writes it to files.
   *
   * Runs before core's save. For every account it takes the three code
   * values out of the form state, so core never stores them, and clears any
   * stale code copy from config. Only with the permission does it then write
   * the files: enabled with content writes the file; enabled without
   * content, or disabled, deletes it.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // SECURITY: for every account, before the permission check. For an
    // account without the permission the section is #access-hidden, so the
    // form builder fills these values from #default_value, which is the file
    // contents; left in the form state, core would copy injected code into
    // config and every config export.
    $contents = [];
    foreach (self::CONTENT_FIELDS as $field) {
      $contents[$field] = trim((string) $form_state->getValue($field, ''));
      $form_state->unsetValue($field);
    }

    // Get theme name from build info.
    $buildInfo = $form_state->getBuildInfo();
    $themeName = $buildInfo['args'][0] ?? '';

    if (empty($themeName)) {
      return;
    }

    // Get the config object.
    $config = $this->configFactory->getEditable($themeName . '.settings');

    // Also for every account: clearing stale copies writes no code, and a
    // copy left in config would ride every later config export.
    // Remove old config keys (legacy from before file-based storage).
    // These should never be in config - content is stored in files only.
    $config->clear('injector__css_inline');
    // A save timestamp nothing read; cache busting belongs to core's asset
    // query string (apex.css.file_manager resets it on write).
    $config->clear('injector__last_updated');
    $config->clear('injector__css_dynamic');
    $config->clear('injector__js_dynamic');

    // Remove textarea content an earlier save stored, before this handler
    // ran ahead of core's save.
    foreach (self::CONTENT_FIELDS as $field) {
      $config->clear($field);
    }

    // Defense in depth: never write injected code for a user who lacks the
    // dedicated permission, even if the gated form section were bypassed.
    if (!$this->currentUser->hasPermission(self::PERMISSION)) {
      return;
    }

    // Get enable flag values from form state.
    $cssInlineEnabled = (bool) $form_state->getValue(InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON);
    $cssDynamicEnabled = (bool) $form_state->getValue(InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON);
    $jsDynamicEnabled = (bool) $form_state->getValue(InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON);

    // Process CSS Inline.
    $this->processFileContent(
      $themeName,
      $cssInlineEnabled,
      $contents['css_inline_content'],
      'writeInlineCssFile',
      'deleteInlineCssFile',
      TRUE
    );

    // Process CSS Dynamic.
    $this->processFileContent(
      $themeName,
      $cssDynamicEnabled,
      $contents['css_dynamic_content'],
      'writeDynamicCssFile',
      'deleteDynamicCssFile',
      TRUE
    );

    // Process JS Dynamic.
    $this->processFileContent(
      $themeName,
      $jsDynamicEnabled,
      $contents['js_dynamic_content'],
      'writeDynamicJsFile',
      'deleteDynamicJsFile',
      FALSE
    );

    // No save() here: core's save at ThemeSettingsForm.php:533 writes this
    // same mutable object, clears included. The mechanism, with the core
    // lines that decide it, is documented in SettingsDefaultDropper::drop().
  }

  /**
   * Processes file content based on enable flag.
   *
   * Enabled with content writes the file; otherwise it is deleted. Deleting
   * is what makes the toggle reset what it gates: the file is the stored
   * value.
   *
   * @param string $themeName
   *   The theme machine name the form was submitted for.
   * @param bool $enabled
   *   Whether the injection is enabled (checkbox checked).
   * @param string $content
   *   The content to write.
   * @param string $writeMethod
   *   The file manager write method name.
   * @param string $deleteMethod
   *   The file manager delete method name.
   * @param bool $sanitize
   *   Whether to sanitize the content (CSS only).
   */
  private function processFileContent(
    string $themeName,
    bool $enabled,
    string $content,
    string $writeMethod,
    string $deleteMethod,
    bool $sanitize,
  ): void {
    // If disabled, always delete the file.
    if (!$enabled) {
      $this->fileManager->$deleteMethod($themeName);
      return;
    }

    // Enabled but no content - delete the file.
    if (empty($content)) {
      $this->fileManager->$deleteMethod($themeName);
      return;
    }

    // Sanitize CSS content (not JS).
    $processedContent = $sanitize
      ? $this->sanitizer->processCss($content)
      : $content;

    // If sanitization removed all content, delete file.
    if (empty($processedContent)) {
      $this->fileManager->$deleteMethod($themeName);
      return;
    }

    // Write content to file.
    $this->fileManager->$writeMethod($themeName, $processedContent);
  }

}
