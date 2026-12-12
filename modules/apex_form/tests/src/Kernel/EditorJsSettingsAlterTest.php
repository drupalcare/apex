<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Kernel;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex_form\Hook\ApexFormHooks;
use Drupal\apex_form\Service\Form\FieldDisplayClassBuilderInterface;
use Drupal\apex_form\Service\Form\FormClassBuilderInterface;
use Drupal\apex_form\Service\Form\FormElementsFormBuilderInterface;
use Drupal\apex_form\Service\Form\MessageColorAnalyzerInterface;
use Drupal\apex_form\Service\Form\RegionFilterBuilderInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * ApexFormHooks::editorJsSettingsAlter() keeps the helper on APEX pages only.
 *
 * Under a non-APEX theme every `apexForm.*` plugin leaves every CKEditor 5
 * format's plugin list, and nothing else changes: other plugins keep their
 * order, and a format with another editor is untouched. Under an APEX theme
 * the settings are not touched at all.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class EditorJsSettingsAlterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_form',
  ];

  /**
   * Under a non-APEX theme the apexForm plugins are removed, nothing else.
   */
  public function testNonApexThemeLosesOnlyTheApexPlugins(): void {
    $settings = $this->settings();
    $this->hooks(FALSE)->editorJsSettingsAlter($settings);

    $this->assertSame(
      ['essentials.Essentials', 'drupalHtmlEngine.DrupalHtmlEngine', 'heading.Heading'],
      $settings['editor']['formats']['basic_html']['editorSettings']['plugins'],
    );
    $this->assertSame(['essentials.Essentials'], $settings['editor']['formats']['full_html']['editorSettings']['plugins']);
    // A format whose editor is not CKEditor 5 is left as it was.
    $this->assertSame($this->settings()['editor']['formats']['other'], $settings['editor']['formats']['other']);
  }

  /**
   * Under a non-APEX theme the icon plugin stays; the a11y helper goes.
   *
   * The icon plugin is the build `apexFormIcons`, not `apexForm`, on purpose:
   * without it the admin editor (Gin) would drop every `<apex-icon>` on load
   * and save. Only the a11y helper is a front-end-only behavior.
   */
  public function testTheIconPluginSurvivesUnderNonApexTheme(): void {
    $settings = $this->settings();
    $plugins = &$settings['editor']['formats']['basic_html']['editorSettings']['plugins'];
    $plugins[] = 'apexFormIcons.ApexIcon';
    unset($plugins);
    $this->hooks(FALSE)->editorJsSettingsAlter($settings);

    $plugins = $settings['editor']['formats']['basic_html']['editorSettings']['plugins'];
    $this->assertContains('apexFormIcons.ApexIcon', $plugins);
    $this->assertNotContains(ApexFormHooks::CKEDITOR5_BUILD . '.ApexA11yHelper', $plugins, 'Control: the helper was removed.');
  }

  /**
   * Under an APEX theme the settings are not touched.
   */
  public function testAnApexThemeKeepsEverything(): void {
    $settings = $this->settings();
    $this->hooks(TRUE)->editorJsSettingsAlter($settings);
    $this->assertSame($this->settings(), $settings);
  }

  /**
   * Settings with no editor key pass through unchanged.
   */
  public function testSettingsWithoutEditorsPassThrough(): void {
    $settings = ['other' => ['x' => 1]];
    $this->hooks(FALSE)->editorJsSettingsAlter($settings);
    $this->assertSame(['other' => ['x' => 1]], $settings);
  }

  /**
   * Builds the hooks with a theme detection that answers as told.
   *
   * @param bool $apex
   *   What isApexTheme() returns.
   *
   * @return \Drupal\apex_form\Hook\ApexFormHooks
   *   The hooks object.
   */
  private function hooks(bool $apex): ApexFormHooks {
    $detection = $this->createStub(ThemeDetectionServiceInterface::class);
    $detection->method('isApexTheme')->willReturn($apex);

    return new ApexFormHooks(
      $detection,
      $this->createStub(FormClassBuilderInterface::class),
      $this->createStub(FieldDisplayClassBuilderInterface::class),
      $this->createStub(FormElementsFormBuilderInterface::class),
      $this->createStub(MessageColorAnalyzerInterface::class),
      $this->createStub(ApexInlineCssInjectorInterface::class),
      $this->container->get('string_translation'),
      $this->container->get(ThemeSettingsProvider::class),
      $this->createStub(RegionFilterBuilderInterface::class),
    );
  }

  /**
   * The drupalSettings core builds for three formats.
   *
   * @return array<string, mixed>
   *   Settings shaped as EditorManager::getAttachments() builds them.
   */
  private function settings(): array {
    return [
      'editor' => [
        'formats' => [
          'basic_html' => [
            'format' => 'basic_html',
            'editor' => 'ckeditor5',
            'editorSettings' => [
              'plugins' => [
                'essentials.Essentials',
                ApexFormHooks::CKEDITOR5_BUILD . '.ApexA11yHelper',
                'drupalHtmlEngine.DrupalHtmlEngine',
                'heading.Heading',
              ],
            ],
          ],
          'full_html' => [
            'format' => 'full_html',
            'editor' => 'ckeditor5',
            'editorSettings' => [
              'plugins' => [
                ApexFormHooks::CKEDITOR5_BUILD . '.ApexA11yHelper',
                'essentials.Essentials',
              ],
            ],
          ],
          'other' => [
            'format' => 'other',
            'editor' => 'some_other_editor',
            'editorSettings' => [
              'plugins' => [ApexFormHooks::CKEDITOR5_BUILD . '.ApexA11yHelper'],
            ],
          ],
        ],
      ],
    ];
  }

}
