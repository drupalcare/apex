<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * A `readonly` promoted service property survives serialize/unserialize.
 *
 * This is the justification kept next to a PHPStan suppression.
 * `mglaman/phpstan-drupal` 2.1.2 added
 * `dependencySerializationTraitProperty.unsupportedReadOnlyProperty` and
 * `...unsupportedPrivateProperty`, which flag 61 APEX classes on the grounds
 * that a `readonly` promoted property cannot survive
 * `DependencySerializationTrait` on PHP < 8.4 (floor: PHP 8.3, Drupal 11.3,
 * `Drupal.php:117`).
 *
 * The premise does not hold. `DependencySerializationTrait::__sleep()` walks
 * `get_object_vars($this)` and calls `unset($vars[$key])` for every property
 * the container instantiated (and every `EntityStorageInterface`), recording
 * only its service id. Those properties are absent from the serialized
 * payload, so after `unserialize` they are uninitialized, and assigning to an
 * uninitialized `readonly` property from inside class scope is legal PHP;
 * `__wakeup()` writes into a slot never written. Reassigning an initialized
 * readonly property does throw, but the trait never reaches that state. Core
 * ships the identical pattern in 10 places (`DblogFilterForm`,
 * `MenuLinksetSettingsForm`, `OverviewTerms`, `BlockController`) and does not
 * run this contrib rule.
 *
 * Not a Kernel test: with no container the trait catches
 * `ContainerNotInitializedException` and returns every property as
 * serializable, which is not the path under test. The fixture below
 * reproduces the trait's behavior (exclude on sleep, re-inject on wake), and
 * a control asserts an initialized readonly property still throws, so a green
 * cannot mean "readonly is unenforced on this PHP".
 */
#[Group('apex')]
final class ReadonlyServiceSerializationTest extends TestCase {

  /**
   * Re-injecting into an EXCLUDED readonly property works -- the real path.
   */
  public function testExcludedReadonlyPropertyCanBeReinjected(): void {
    $subject = new ApexReadonlyWakeupFixture(new ApexFakeService('live'), 'kept');

    // Round-trips a fixture this test built two lines above, so there is no
    // untrusted input for an allowed-classes list to restrict.
    // phpcs:ignore DrupalPractice.FunctionCalls.InsecureUnserialize
    $restored = unserialize(serialize($subject));

    $this->assertInstanceOf(ApexReadonlyWakeupFixture::class, $restored);
    $this->assertSame(
      'rehydrated',
      $restored->serviceTag(),
      'The readonly service property was not re-injected on wake. If this '
      . 'fails, phpstan-drupal is right after all and the 61 suppressions '
      . 'must be revisited -- do not simply silence this test.',
    );
    $this->assertSame(
      'kept',
      $restored->plain(),
      'Ordinary state did not survive serialization, so this test is no '
      . 'longer exercising what it claims to.',
    );
  }

  /**
   * The CONTROL: an INITIALIZED readonly property still refuses assignment.
   *
   * Asserts enforcement is live, so the first assertion can only be explained
   * by the property being excluded.
   */
  public function testInitializedReadonlyPropertyStillThrows(): void {
    $subject = new ApexReadonlyWakeupFixture(new ApexFakeService('live'), 'kept');

    $this->expectException(\Error::class);
    $this->expectExceptionMessageMatches('/readonly property/i');
    $subject->reassignWhileInitialized();
  }

  /**
   * The trait still excludes container-built properties on `__sleep()`.
   *
   * The behavior above is safe only because of core's `unset($vars[$key])`;
   * if core drops it, every suppression becomes wrong at once.
   */
  public function testCoreStillUnsetsServicePropertiesOnSleep(): void {
    $reflected = new \ReflectionMethod(
      DependencySerializationTrait::class,
      '__sleep',
    );
    $file = $reflected->getDeclaringClass()->getFileName();
    $this->assertIsString($file);

    $lines = array_slice(
      (array) file($file),
      $reflected->getStartLine() - 1,
      $reflected->getEndLine() - $reflected->getStartLine() + 1,
    );
    $body = implode('', $lines);

    $this->assertStringContainsString(
      'unset($vars[$key]);',
      $body,
      "DependencySerializationTrait::__sleep() no longer unsets "
      . "container-built properties. That single line is what leaves a "
      . "readonly property UNINITIALIZED on wake, which is the only reason "
      . "re-injection is legal. If it has gone, phpstan-drupal's "
      . "unsupportedReadOnlyProperty rule becomes correct and the "
      . "suppressions covering 61 classes must be revisited.",
    );
  }

}

/**
 * A service-like object, standing in for anything the container builds.
 */
final class ApexFakeService {

  /**
   * Constructs the fake service.
   *
   * @param string $tag
   *   A marker so the test can tell the original from the re-injected one.
   */
  public function __construct(public readonly string $tag) {}

}

/**
 * Reproduces the trait's behavior: exclude on sleep, re-inject on wake.
 *
 * The real trait is not used because its container lookup is irrelevant here
 * and unavailable in a unit test -- see the test class docblock.
 */
final class ApexReadonlyWakeupFixture {

  /**
   * Constructs the fixture.
   *
   * @param \Drupal\Tests\apex\Unit\ApexFakeService $service
   *   The "service", promoted readonly as the house style requires.
   * @param string $ordinary
   *   Ordinary state, which must survive the round trip untouched.
   */
  public function __construct(
    private readonly ApexFakeService $service,
    private string $ordinary,
  ) {}

  /**
   * Excludes the service property, as `__sleep()` does with `unset()`.
   *
   * @return list<string>
   *   The properties that are serialized.
   */
  public function __sleep(): array {
    return ['ordinary'];
  }

  /**
   * Re-injects the service, as `__wakeup()` does from the container.
   */
  public function __wakeup(): void {
    $this->service = new ApexFakeService('rehydrated');
  }

  /**
   * The service's marker.
   *
   * @return string
   *   The tag.
   */
  public function serviceTag(): string {
    return $this->service->tag;
  }

  /**
   * The ordinary state.
   *
   * @return string
   *   The value.
   */
  public function plain(): string {
    return $this->ordinary;
  }

  /**
   * Assigns to the readonly property while it IS initialized, for the control.
   */
  public function reassignWhileInitialized(): void {
    $this->service = new ApexFakeService('illegal');
  }

}
