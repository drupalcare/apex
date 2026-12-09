<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The message-color `AtLeastOneOf` constraints validate instead of crashing.
 *
 * `form__msg_{error,warning,status,info}` accept NULL or a `#rrggbb` hex
 * through `AtLeastOneOf`. Written as a bare list, the nested constraints were
 * never turned into objects, so validating the mapping threw
 * `ConstraintDefinitionException: The value "Array" is not an instance of
 * Constraint`. KernelTestBase validates schema constraints only for tests
 * under `core/`, so the other Kernel tests in this module never ran them;
 * this validates the typed config directly.
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class MessageColorConstraintValidationTest extends KernelTestBase {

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
   * The keys under test, all sharing the same `AtLeastOneOf` constraint.
   */
  private const KEYS = [
    'form__msg_error',
    'form__msg_warning',
    'form__msg_status',
    'form__msg_info',
  ];

  /**
   * NULL and a hex pass; anything else is a violation on that key.
   */
  public function testMessageColorsValidate(): void {
    $this->assertSame([], $this->violations(array_fill_keys(self::KEYS, NULL)));
    $this->assertSame([], $this->violations(array_fill_keys(self::KEYS, '#1a2B3c')));
    $this->assertSame(self::KEYS, $this->violations(array_fill_keys(self::KEYS, 'red')));
  }

  /**
   * Validates apex_form theme settings and returns the violating paths.
   *
   * @param array<string, string|null> $data
   *   The settings to validate.
   *
   * @return list<string>
   *   The property path of every violation, once each, in the order found.
   */
  private function violations(array $data): array {
    $paths = [];
    foreach ($this->container->get('config.typed')
      ->createFromNameAndData('apex_apex_form.theme_settings', $data)
      ->validate() as $violation) {
      $paths[] = $violation->getPropertyPath();
    }

    return array_values(array_unique($paths));
  }

}
