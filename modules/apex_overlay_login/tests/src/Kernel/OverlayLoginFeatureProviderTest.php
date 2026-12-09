<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_login\Kernel;

use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The feature provider is actually collected by the registry.
 *
 * THE QUESTION THIS ANSWERS, AND WHY IT WAS LEFT OPEN. Stage 2 recorded
 * `apex_overlay_login.feature_provider` as having "no test reference
 * anywhere" and filed it **[needs checking]** rather than as a finding —
 * correctly, because an absent test reference is not evidence that a service
 * is unused (rule 33). The walk even corrected its own positive control on the
 * way: `apex_off_canvas`'s equivalent is not referenced either, and the only
 * things that genuinely light up are `apex_menu`'s block-form test and
 * `SettingsSchemaRosterTrait`.
 *
 * A grep could never have settled it, because **nothing references this
 * service by name on purpose.** It is collected by the `apex.feature_provider`
 * tag, and a tagged service's only caller is the compiler pass that gathers
 * it. The question is therefore not "who calls it" but "does the registry end
 * up holding it", which needs a booted container and nothing less.
 *
 * WHAT WOULD BREAK WITHOUT THIS. Drop the tag from `services.yml` — a one-line
 * edit that looks like tidying — and the service still exists, still
 * instantiates, still passes every Unit test that constructs it directly. It
 * simply stops being in the registry, so `ApexFeatureRegistryInterface::has()`
 * answers FALSE and every sub-module that asks whether the overlay is
 * available is quietly told no. Nothing errors.
 *
 * THE CONTROL IS THE SECOND ASSERTION. `has()` returning TRUE for the one name
 * asked about proves little on a registry that might answer TRUE to anything;
 * a module that is definitely not installed here must come back FALSE.
 */
#[Group('apex_overlay_login')]
#[RunTestsInSeparateProcesses]
final class OverlayLoginFeatureProviderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'user',
    'apex',
    'apex_overlay_login',
  ];

  /**
   * The registry reports this module, because the tag put it there.
   */
  public function testTheRegistryCollectsTheTaggedProvider(): void {
    $registry = $this->registry();

    $this->assertTrue(
      $registry->has('apex_overlay_login'),
      'The registry must hold this module. A FALSE here means the '
      . '`apex.feature_provider` tag is gone from services.yml: the service '
      . 'still exists and still instantiates, it is just never collected, and '
      . 'every consumer asking whether the overlay is available is quietly '
      . 'told no without anything erroring.',
    );

    // CONTROL: a registry that answered TRUE to everything would satisfy the
    // assertion above while proving nothing at all.
    $this->assertFalse(
      $registry->has('apex_no_such_module'),
      'Control: the registry does not simply answer TRUE.',
    );
  }

  /**
   * The registry under test.
   *
   * @return \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface
   *   The feature registry.
   */
  private function registry(): ApexFeatureRegistryInterface {
    /** @var \Drupal\apex\Service\Feature\ApexFeatureRegistryInterface $registry */
    $registry = $this->container->get('apex.feature_registry');
    return $registry;
  }

}
