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
 * Rule 27a: progress display 'none' restores the progress position.
 *
 * The position radios are `#states`-hidden while the progress display is
 * 'none', but the browser still posts them, so without the reset a stale
 * value is stored and returns when a display is chosen again.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
#[CoversClass(ThemeSettingsSubscriber::class)]
final class PreloaderProgressPositionResetTest extends TestCase {

  /**
   * Runs the revert handler over the given submitted values.
   *
   * @param array<string, mixed> $values
   *   Submitted values; style and background type are always present.
   */
  private function revert(array $values): FormState {
    $subscriber = (new \ReflectionClass(ThemeSettingsSubscriber::class))
      ->newInstanceWithoutConstructor();
    $formState = new FormState();
    $formState->setValues($values + [
      'preloader__style' => 'logo',
      'preloader__background_type' => 'solid',
    ]);
    $form = [];
    $subscriber->revertUnusedPreloaderValuesSubmit($form, $formState);
    return $formState;
  }

  /**
   * With progress off, a non-default position comes back to the default.
   */
  public function testPositionIsResetWhenProgressIsNone(): void {
    $this->assertNotSame('above', PreloaderDefaults::PROGRESS_POSITION);
    $formState = $this->revert([
      'preloader__progress' => 'none',
      'preloader__progress_position' => 'above',
    ]);

    $this->assertSame(PreloaderDefaults::PROGRESS_POSITION, $formState->getValue('preloader__progress_position'));
  }

  /**
   * With a progress display on, the position is kept (negative control).
   */
  public function testPositionIsKeptWhenProgressIsOn(): void {
    foreach (['bar', 'percentage', 'both'] as $progress) {
      $formState = $this->revert([
        'preloader__progress' => $progress,
        'preloader__progress_position' => 'above',
      ]);
      $this->assertSame('above', $formState->getValue('preloader__progress_position'), $progress);
    }
  }

  /**
   * A form without the progress select is left alone.
   */
  public function testAbsentProgressSelectIsSkipped(): void {
    $formState = $this->revert(['preloader__progress_position' => 'above']);

    $this->assertSame('above', $formState->getValue('preloader__progress_position'));
  }

}
