<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

use Drupal\Core\Form\FormState;

/**
 * Clears core's process-wide "a form has errors" flag after a test.
 *
 * FormState::setErrorByName() also sets the static FormState::$anyErrors,
 * which nothing resets inside one PHPUnit process. A unit test that records a
 * form error therefore leaks it into every later test that asks
 * FormState::hasAnyErrors(), and those tests pass or fail by run order. Call
 * resetFormStateErrorFlag() from tearDown() in any test that can set an error
 * on a real FormState.
 *
 * The setter is protected and core offers no public reset, so the property is
 * written through reflection. Only test code does this.
 */
trait FormStateErrorFlagResetTrait {

  /**
   * Sets FormState::$anyErrors back to its declared default, FALSE.
   */
  protected static function resetFormStateErrorFlag(): void {
    (new \ReflectionProperty(FormState::class, 'anyErrors'))->setValue(NULL, FALSE);
  }

}
