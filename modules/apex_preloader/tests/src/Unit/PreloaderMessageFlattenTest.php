<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Unit;

use Drupal\apex_preloader\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_preloader\PreloaderDefaults;
use Drupal\Core\Form\FormState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Regression test for the preloader welcome-message flatten submit handler.
 *
 * The welcome message is a `text_format` field, which submits a
 * `{value, format}` array. Because the apex theme-settings containers are
 * NOT `#tree`, that value lands at the FLAT top-level key
 * `preloader__message` — the exact key core's theme_settings save writes to
 * config. The config schema types `preloader__message` as a string, so the
 * handler must flatten the array to a string (and split out
 * `preloader__message_format`) before save; otherwise `Config::save()` throws
 * `InvalidArgumentException: The configuration property
 * preloader__message.value doesn't exist`.
 *
 * The handler only touches `$form_state`, so the subscriber is built without
 * its constructor (no service deps needed).
 *
 * @group apex_preloader
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
#[CoversClass(ThemeSettingsSubscriber::class)]
final class PreloaderMessageFlattenTest extends TestCase {

  /**
   * Builds the subscriber without invoking its service constructor.
   *
   * @return \Drupal\apex_preloader\EventSubscriber\ThemeSettingsSubscriber
   *   A subscriber instance suitable for exercising the pure submit handler.
   */
  private function subscriber(): ThemeSettingsSubscriber {
    return (new \ReflectionClass(ThemeSettingsSubscriber::class))
      ->newInstanceWithoutConstructor();
  }

  /**
   * A full text_format array flattens to a flat string + explicit format.
   */
  public function testFlattensTextFormatArrayToStringAndFormat(): void {
    $form = [];
    $formState = new FormState();
    $formState->setValue('preloader__message', [
      'value' => '<p>Welcome</p>',
      'format' => 'full_html',
    ]);

    $this->subscriber()->flattenPreloaderMessageSubmit($form, $formState);

    $this->assertSame(
      '<p>Welcome</p>',
      $formState->getValue('preloader__message'),
    );
    $this->assertSame(
      'full_html',
      $formState->getValue('preloader__message_format'),
    );
  }

  /**
   * A missing format falls back to the module default, not a crash.
   */
  public function testFallsBackToDefaultFormatWhenMissing(): void {
    $form = [];
    $formState = new FormState();
    $formState->setValue('preloader__message', ['value' => 'hi']);

    $this->subscriber()->flattenPreloaderMessageSubmit($form, $formState);

    $this->assertSame('hi', $formState->getValue('preloader__message'));
    $this->assertSame(
      PreloaderDefaults::MESSAGE_FORMAT,
      $formState->getValue('preloader__message_format'),
    );
  }

  /**
   * An already-flat string value is left untouched (idempotent).
   */
  public function testLeavesPlainStringUntouched(): void {
    $form = [];
    $formState = new FormState();
    $formState->setValue('preloader__message', 'already flat');

    $this->subscriber()->flattenPreloaderMessageSubmit($form, $formState);

    $this->assertSame(
      'already flat',
      $formState->getValue('preloader__message'),
    );
  }

}
