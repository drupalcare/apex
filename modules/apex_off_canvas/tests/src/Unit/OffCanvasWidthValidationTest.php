<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_off_canvas\Unit;

use Drupal\apex_off_canvas\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\Tests\apex\Traits\FormStateErrorFlagResetTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * A minimum width larger than its maximum is refused.
 *
 * The CSS applies both as min-width and max-width, and when they cross the
 * browser lets min-width win, so the owner's maximum silently never applies.
 */
#[Group('apex_off_canvas')]
final class OffCanvasWidthValidationTest extends UnitTestCase {

  use FormStateErrorFlagResetTrait;

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    // A refused value sets core's static "any form has errors" flag; clear it
    // so later tests in this process do not inherit it.
    self::resetFormStateErrorFlag();
    parent::tearDown();
  }

  /**
   * Crossed bounds on either screen size set an error on its maximum.
   */
  public function testCrossedWidthsAreRefused(): void {
    $state = $this->validate(400, 300, 400, 500);

    $errors = $state->getErrors();
    self::assertArrayHasKey('off_canvas__width_sm_max', $errors);
    self::assertArrayNotHasKey('off_canvas__width_lg_max', $errors);
  }

  /**
   * The control: equal and ordered bounds pass.
   */
  public function testOrderedWidthsPass(): void {
    self::assertSame([], $this->validate(300, 300, 400, 500)->getErrors());
  }

  /**
   * Runs the validator over the four submitted widths.
   */
  private function validate(int $smMin, int $smMax, int $lgMin, int $lgMax): FormState {
    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);

    $state = new FormState();
    $state->setValues([
      'off_canvas__width_sm_min' => $smMin,
      'off_canvas__width_sm_max' => $smMax,
      'off_canvas__width_lg_min' => $lgMin,
      'off_canvas__width_lg_max' => $lgMax,
    ]);
    $form = [];
    ThemeSettingsSubscriber::validateWidths($form, $state);

    return $state;
  }

}
