<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Unit;

use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex_preloader\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_preloader\PreloaderDefaults;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormState;
use Drupal\Core\StringTranslation\TranslationInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Switching the preloader off DELETES its config, it does not rewrite defaults.
 *
 * ⭐ THE MAINTAINER'S RULE, 2026-09-09: *"if the user deactivate the preloader
 * and saved, we must set every config to the default and delete it from this
 * theme setting."* That is stronger than CLAUDE.md rule 27a, which only asks
 * for defaults to be restored, and it is the better answer: rule 34 clause 2
 * says unset must mean OMIT. A key holding a copy of the default is a second
 * home for that fact, free to drift the day the default changes, and it makes
 * a config export claim the site configured something nobody touched.
 *
 * 🚨 THE FIRST IMPLEMENTATION WALKED `SCHEMA_DEFAULTS` AND LEFT A KEY BEHIND.
 * Measured live on dd.local: 30 stored keys went to **1**. The roster holds
 * 29 keys; the site stores 30, and the one outside it is
 * `preloader__background_image_url` -- nullable, schema default `~`, a value
 * no form field can hold, so it is deliberately excluded.
 *
 * ⚠ AND THE FIRST FIX GUESSED THE WRONG ORPHAN. It hand-special-cased
 * `preloader__message_format`, which is IN the roster and was never at risk;
 * the real orphan went on surviving. That is the shape of the bug being
 * patched -- a second roster, corrected one wrong guess at a time. The sweep
 * is by PREFIX now, which per CLAUDE.md rule 8 is the module's namespace and
 * cannot drift when a setting is added. The control below asserts the orphan
 * is genuinely outside the roster, so this test cannot quietly stop proving
 * anything the day that changes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
final class PreloaderConfigPurgeTest extends TestCase {

  /**
   * Keys a site might hold, including two outside SCHEMA_DEFAULTS.
   */
  private const STORED = [
    'preloader__on' => TRUE,
    'preloader__style' => 'spinner',
    'preloader__visibility' => 'entire_site',
    // ⚠ ONLY THE FIRST IS OUTSIDE SCHEMA_DEFAULTS, and it is the one the
    // roster-driven version actually left behind. `preloader__message_format`
    // IS in the roster (PreloaderDefaults.php:214) and was never at risk --
    // it is here because the first fix hand-special-cased it, guessing the
    // wrong orphan while the real one kept surviving.
    'preloader__background_image_url' => 'https://example.test/x.png',
    'preloader__message_format' => 'basic_html',
    // Another module's key. It must survive untouched.
    'animation__page_load_on' => TRUE,
    'style__apex_page_classes' => 'x',
  ];

  /**
   * Runs the purge handler and returns which keys it cleared.
   *
   * @param bool $switchedOn
   *   The submitted `preloader__on` value.
   *
   * @return array{cleared: list<string>, saved: bool}
   *   The keys cleared, and whether the config was saved.
   */
  private function purge(bool $switchedOn): array {
    $cleared = [];
    $saved = FALSE;

    $config = $this->createMock(Config::class);
    $config->method('getRawData')->willReturn(self::STORED);
    $config->method('get')->willReturnCallback(
      static fn(string $key) => self::STORED[$key] ?? NULL,
    );
    $config->method('clear')->willReturnCallback(
      function (string $key) use (&$cleared, $config) {
        $cleared[] = $key;
        return $config;
      },
    );
    $config->method('save')->willReturnCallback(
      function () use (&$saved, $config) {
        $saved = TRUE;
        return $config;
      },
    );

    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('getEditable')->willReturn($config);

    $subscriber = new ThemeSettingsSubscriber(
      $this->createMock(TranslationInterface::class),
      $this->createMock(ThemeSettingsProvider::class),
      $factory,
      $this->createMock(ColorFieldBuilderInterface::class),
      $this->createMock(EntityTypeManagerInterface::class),
    );

    $formState = new FormState();
    $formState->setValue('preloader__on', $switchedOn);
    $formState->addBuildInfo('args', ['apex_theme']);

    $form = [];
    $subscriber->purgeDeactivatedPreloaderConfigSubmit($form, $formState);

    sort($cleared);

    return ['cleared' => $cleared, 'saved' => $saved];
  }

  /**
   * Switched off, every preloader key goes -- including the switch itself.
   */
  public function testItDeletesEveryPreloaderKeyWhenSwitchedOff(): void {
    $result = $this->purge(FALSE);

    $expected = [
      'preloader__background_image_url',
      'preloader__message_format',
      'preloader__on',
      'preloader__style',
      'preloader__visibility',
    ];
    sort($expected);

    $this->assertSame($expected, $result['cleared'],
      'The purge did not remove exactly this module\'s keys. Deleting '
      . '`preloader__on` is deliberate: the shipped default is FALSE, so an '
      . 'absent key already means off, and keeping an explicit FALSE would be '
      . 'the one copy of a default this handler exists to remove.');
    $this->assertTrue($result['saved'], 'Keys were cleared but never saved.');
  }

  /**
   * The key outside SCHEMA_DEFAULTS is swept like any other.
   *
   * The regression this file exists for. Kept as its own named test so a
   * failure says WHY rather than just showing a diff of two arrays.
   */
  public function testItSweepsKeysThatAreNotInTheDefaultsRoster(): void {
    $roster = array_keys(PreloaderDefaults::SCHEMA_DEFAULTS);

    foreach (['preloader__background_image_url'] as $orphan) {
      $this->assertNotContains($orphan, $roster, sprintf(
        'Control: %s is expected to be ABSENT from SCHEMA_DEFAULTS. If it was '
        . 'added, this test no longer proves the prefix sweep catches orphans.',
        $orphan,
      ));
      $this->assertContains($orphan, $this->purge(FALSE)['cleared'], sprintf(
        '%s survived deactivation. A roster-driven purge leaves exactly this '
        . 'kind of key behind -- measured live: 30 keys went to 1.',
        $orphan,
      ));
    }
  }

  /**
   * No other module's settings are touched.
   */
  public function testItLeavesOtherModulesKeysAlone(): void {
    $cleared = $this->purge(FALSE)['cleared'];

    foreach (['animation__page_load_on', 'style__apex_page_classes'] as $foreign) {
      $this->assertNotContains($foreign, $cleared, sprintf(
        'The purge deleted %s, which belongs to another module.',
        $foreign,
      ));
    }
  }

  /**
   * Switched ON, nothing is deleted and nothing is saved.
   *
   * The control. Every assertion above would pass just as well against a
   * handler that deleted the keys unconditionally, on every single save.
   */
  public function testItDeletesNothingWhileThePreloaderIsActive(): void {
    $result = $this->purge(TRUE);

    $this->assertSame([], $result['cleared'],
      'The purge ran with the preloader switched ON, so saving the form would '
      . 'wipe a working configuration.');
    $this->assertFalse($result['saved'],
      'The config was saved on a no-op run.');
  }

}
