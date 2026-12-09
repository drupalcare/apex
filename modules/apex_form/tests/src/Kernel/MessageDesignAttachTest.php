<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Kernel;

use Drupal\apex_form\ApexFormDefaults;
use Drupal\apex_form\Hook\ApexFormHooks;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The message design attach: one design library, Dark only when on.
 *
 * RED when a design attaches the wrong or an extra library, when an absent
 * setting is not the default design, or when the Dark add-on loads while
 * the checkbox is off.
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class MessageDesignAttachTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'apex',
    'apex_theme_settings',
    'apex_form',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installConfig(['system']);
    // The trait's installApexTheme() is for browser tests (rebuildAll()); a
    // Kernel test installs the dependencies and the theme directly.
    $this->container->get('module_installer')->install($this->apexThemeModuleDependencies());
    $this->container = \Drupal::getContainer();
    $this->container->get('theme_installer')->install(['apex_theme']);
    $this->config('system.theme')->set('default', 'apex_theme')->save();
    $this->container->get('theme.manager')->resetActiveTheme();
    $this->assertSame('apex_theme', $this->container->get('theme.manager')->getActiveTheme()->getName(), 'Control: apex_theme is the active theme.');
  }

  /**
   * Nothing stored: the default design (Product) and no Dark.
   */
  public function testDefaultIsProductLight(): void {
    $libraries = $this->preprocess();
    $this->assertSame([ApexFormDefaults::MSG_DESIGN_LIBRARIES[ApexFormDefaults::MSG_DESIGN]], $libraries);
    $this->assertSame('product', ApexFormDefaults::MSG_DESIGN, 'Control: the owner chose Product as the default.');
  }

  /**
   * Each stored design attaches exactly its own library.
   */
  public function testEachDesignAttachesOnlyItsLibrary(): void {
    foreach (ApexFormDefaults::MSG_DESIGN_LIBRARIES as $design => $library) {
      $this->setSettings(['form__msg_design_value' => $design]);
      $this->assertSame([$library], $this->preprocess(), $design);
    }
  }

  /**
   * An unknown stored value falls back to the default design.
   */
  public function testUnknownDesignFallsBackToDefault(): void {
    $this->setSettings(['form__msg_design_value' => 'nonsense']);
    $this->assertSame([ApexFormDefaults::MSG_DESIGN_LIBRARIES['product']], $this->preprocess());
  }

  /**
   * Dark adds the add-on after the design, only when on.
   */
  public function testDarkOnlyWhenOn(): void {
    $this->setSettings(['form__msg_design_value' => 'classic', 'form__msg_dark_on' => TRUE]);
    $this->assertSame(['apex_form/messages-classic', ApexFormDefaults::MSG_DARK_LIBRARY], $this->preprocess());

    $this->setSettings(['form__msg_design_value' => 'classic', 'form__msg_dark_on' => FALSE]);
    $this->assertSame(['apex_form/messages-classic'], $this->preprocess());
  }

  /**
   * No messages: no library variables, but the cacheability is still carried.
   */
  public function testNoMessagesSetsNoLibraryButKeepsCacheability(): void {
    $variables = ['message_list' => []];
    $this->container->get(ApexFormHooks::class)->preprocessStatusMessages($variables);
    $this->assertArrayNotHasKey('apex_msg_design_library', $variables);
    $this->assertArrayNotHasKey('apex_msg_dark_library', $variables);
    $this->assertContains('config:apex_theme.settings', $variables['#cache']['tags'] ?? []);
    $this->assertContains('theme', $variables['#cache']['contexts'] ?? []);
  }

  /**
   * Runs the hook with one status message; returns the library variables.
   *
   * The hook passes variables only (the template attaches), so the result is
   * [apex_msg_design_library, apex_msg_dark_library] with unset ones left out,
   * and the hook must attach nothing itself.
   *
   * @return list<string>
   *   The library names the template will attach, in order.
   */
  private function preprocess(): array {
    $variables = ['message_list' => ['status' => ['Saved.']]];
    $this->container->get(ApexFormHooks::class)->preprocessStatusMessages($variables);
    $this->assertContains('config:apex_theme.settings', $variables['#cache']['tags'] ?? []);
    $this->assertSame([], $variables['#attached']['library'] ?? [], 'Protocol: preprocess attaches nothing.');
    return array_values(array_filter([
      $variables['apex_msg_design_library'] ?? NULL,
      $variables['apex_msg_dark_library'] ?? NULL,
    ]));
  }

  /**
   * Writes the two settings into apex_theme.settings (absent when NULL).
   *
   * @param array<string, mixed> $values
   *   The settings to store.
   */
  private function setSettings(array $values): void {
    $config = $this->config('apex_theme.settings');
    foreach (['form__msg_design_value', 'form__msg_dark_on'] as $key) {
      $config->clear($key);
    }
    foreach ($values as $key => $value) {
      $config->set($key, $value);
    }
    // ThemeSettingsProvider's memory cache carries config:apex_theme.settings,
    // so this save invalidates it.
    $config->save();
  }

}
