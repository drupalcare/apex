<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Kernel;

use Drupal\apex_form\Hook\ApexFormHooks;
use Drupal\ckeditor5\Plugin\Editor\CKEditor5;
use Drupal\Component\Serialization\Yaml;
use Drupal\editor\Entity\Editor;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The accessibility helper is always on and changes no format.
 *
 * Pinned facts:
 * - The definition is valid, allows no elements (`elements: false`), and
 *   names exactly one CKEditor plugin in the `apexForm` build, from the
 *   apex_form library that ships the class.
 * - On core's standard `basic_html` editor it is enabled without any edit to
 *   the editor, the toolbar is untouched, and the editor and its format still
 *   validate as a pair, with the same allowed HTML as without the plugin.
 * - The script registers that class name on that build.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class CkeditorA11yHelperPluginTest extends KernelTestBase {

  /**
   * The plugin ID in apex_form.ckeditor5.yml.
   */
  private const PLUGIN_ID = 'apex_form_a11y_helper';

  /**
   * The CKEditor plugin it loads.
   */
  private const CKEDITOR_PLUGIN = ApexFormHooks::CKEDITOR5_BUILD . '.ApexA11yHelper';

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'filter',
    'editor',
    'ckeditor5',
    'apex',
    'apex_theme_settings',
    'apex_form',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $profile = $this->root . '/core/profiles/standard/config/install/';
    FilterFormat::create(Yaml::decode((string) file_get_contents($profile . 'filter.format.basic_html.yml')))->save();
    Editor::create(Yaml::decode((string) file_get_contents($profile . 'editor.editor.basic_html.yml')))->save();
  }

  /**
   * The definition is valid and allows nothing.
   */
  public function testTheDefinitionAllowsNoElements(): void {
    $manager = $this->container->get('plugin.manager.ckeditor5.plugin');
    $definition = $manager->getDefinition(self::PLUGIN_ID);

    $this->assertFalse($definition->hasElements(), 'The helper must allow no elements, or it would change what every format permits.');
    $this->assertFalse($definition->hasToolbarItems(), 'A toolbar item would make it opt-in per format.');
    $this->assertFalse($definition->hasConditions(), 'A condition would make it opt-in per format.');
    $this->assertSame([self::CKEDITOR_PLUGIN], $definition->getCKEditor5Plugins());
    $this->assertSame('apex_form/ckeditor5-a11y-helper', $definition->getLibrary());

    $library = $this->container->get('library.discovery')
      ->getLibraryByName('apex_form', 'ckeditor5-a11y-helper');
    $this->assertIsArray($library, 'The plugin names a library apex_form does not define.');
    $this->assertContains('core/drupal.announce', $library['dependencies']);
  }

  /**
   * It is enabled on basic_html with no change to the editor or format.
   */
  public function testItIsOnEveryFormatAndChangesNone(): void {
    $editor = Editor::load('basic_html');
    $this->assertInstanceOf(Editor::class, $editor);
    $format = FilterFormat::load('basic_html');
    $this->assertInstanceOf(FilterFormat::class, $format);
    $toolbar = $editor->getSettings()['toolbar']['items'];

    $manager = $this->container->get('plugin.manager.ckeditor5.plugin');
    $enabled = array_keys($manager->getEnabledDefinitions($editor));
    $this->assertContains(self::PLUGIN_ID, $enabled);
    // Control: a plugin that is opt-in per toolbar item is not enabled.
    $this->assertNotContains('ckeditor5_codeBlock', $enabled);

    $config = $manager->getCKEditor5PluginConfig($editor);
    $this->assertContains(self::CKEDITOR_PLUGIN, $config['plugins']);
    $this->assertSame($toolbar, Editor::load('basic_html')?->getSettings()['toolbar']['items']);

    // The pair still validates, and the elements the editor allows are the
    // same with and without the helper.
    $violations = CKEditor5::validatePair($editor, $format);
    $messages = [];
    foreach ($violations as $violation) {
      $messages[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
    }
    $this->assertSame([], $messages);

    $with = $manager->getProvidedElements($enabled, $editor);
    $without = $manager->getProvidedElements(array_values(array_diff($enabled, [self::PLUGIN_ID])), $editor);
    $this->assertSame($without, $with);
  }

  /**
   * The script registers the class the definition names.
   */
  public function testTheScriptRegistersThePlugin(): void {
    $module = $this->container->get('extension.list.module')->getPath('apex_form');
    $script = (string) file_get_contents($this->root . '/' . $module . '/js/apex-form-ckeditor5-a11y.js');
    [$build, $class] = explode('.', self::CKEDITOR_PLUGIN);

    $this->assertStringContainsString('globalThis.CKEditor5.' . $build . ' = { ' . $class . ' };', $script);
    $this->assertStringContainsString('class ' . $class . ' extends', $script);
    $this->assertStringContainsString("return '" . $class . "';", $script, 'pluginName must equal the class name.');
  }

}
