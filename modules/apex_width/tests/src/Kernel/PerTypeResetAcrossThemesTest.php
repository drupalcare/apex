<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins that switching per-type widths off in one theme spares other themes.
 *
 * The per-type gate (`width__per_type_on`) is a per-theme setting, but the
 * widths it gates (`apex_type_width` config entities) are site-wide. Turning
 * the gate off in one theme's settings used to delete every entity, which
 * silently reset the per-type widths of another APEX theme that still had
 * the gate on and still rendered with them. The widths may only be reset
 * when no installed APEX theme other than the one being saved uses them.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
#[RunTestsInSeparateProcesses]
final class PerTypeResetAcrossThemesTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'apex',
    'apex_theme_settings',
    'apex_width',
  ];

  /**
   * The theme whose settings form is being saved.
   */
  private const EDITED = 'apex_theme';

  /**
   * Another installed APEX theme (a sub-theme).
   */
  private const OTHER = 'apex_corporate';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    // The second APEX theme is a sub-theme, a separate project the pipeline
    // does not install; without its schema the test cannot run.
    if (!$this->container->get('extension.list.theme')->exists(self::OTHER)) {
      $this->markTestSkipped(self::OTHER . ' is not available on this site.');
    }
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system']);
    $this->config('core.extension')
      ->set('theme.' . self::EDITED, 0)
      ->set('theme.' . self::OTHER, 0)
      ->save();
    $this->container->get('theme_handler')->reset();
    $this->container->get('config.typed')->clearCachedDefinitions();
    $this->config('system.theme')->set('default', self::EDITED)->save();

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    $this->container->get('entity_type.manager')
      ->getStorage('apex_type_width')
      ->create(['id' => 'article', 'value' => 900.0, 'unit' => 'px'])
      ->save();

    // The edited theme's STORED value is still on: the submit handler runs
    // before core saves the form, so it must judge the other themes only.
    $this->setPerType(self::EDITED, TRUE);
  }

  /**
   * Another APEX theme still has the gate on: the widths are kept.
   */
  public function testWidthsAreKeptWhileAnotherApexThemeUsesThem(): void {
    $this->setPerType(self::OTHER, TRUE);

    $this->submitOff();

    $this->assertNotNull($this->typeWidth());
    $messages = $this->container->get('messenger')->messagesByType('status');
    $this->assertNotEmpty($messages);
    $this->assertStringContainsString('kept', (string) end($messages));
  }

  /**
   * No other APEX theme has the gate on: the widths are reset.
   */
  public function testWidthsAreResetWhenNoOtherApexThemeUsesThem(): void {
    $this->setPerType(self::OTHER, FALSE);

    $this->submitOff();

    $this->assertNull($this->typeWidth());
  }

  /**
   * Submits the edited theme's settings with per-type widths switched off.
   */
  private function submitOff(): void {
    $form = [];
    $formState = new FormState();
    $formState->setValues([
      'config_key' => self::EDITED . '.settings',
      'width__per_type_on' => FALSE,
      'width__type_article_value' => 900,
      'width__type_article_unit' => 'px',
    ]);
    apex_width_type_widths_submit($form, $formState);

    // The flat keys never reach THEME.settings, kept or not.
    $this->assertNull($formState->getValue('width__type_article_value'));
  }

  /**
   * Stores a theme's per-type gate and drops the settings memory cache.
   *
   * @param string $theme
   *   The theme machine name.
   * @param bool $on
   *   The gate value.
   */
  private function setPerType(string $theme, bool $on): void {
    $this->config($theme . '.settings')->set('width__per_type_on', $on)->save();
    $this->container->get('cache.memory')->deleteAll();
  }

  /**
   * Loads the article's type width, if any.
   *
   * @return object|null
   *   The entity, or NULL when none is stored.
   */
  private function typeWidth(): ?object {
    return $this->container->get('entity_type.manager')
      ->getStorage('apex_type_width')
      ->load('article');
  }

}
