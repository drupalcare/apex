<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_ai_gateway's settings config object validates against config schema.
 *
 * The module list is `system`, `apex` and this module only, which asserts the
 * parent is the sole dependency. KernelTestBase enables strict config-schema
 * checking, so a missing or wrong schema entry throws a
 * SchemaIncompleteException when the install config is imported.
 */
#[Group('apex_ai_gateway')]
#[RunTestsInSeparateProcesses]
final class ApexAiConfigSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_ai_gateway',
  ];

  /**
   * The shipped apex_ai_gateway.settings config validates against schema on install.
   */
  public function testConfigKeysHaveSchema(): void {
    $this->installConfig(['apex_ai_gateway']);
    $config = $this->config('apex_ai_gateway.settings');
    $this->assertNotEmpty($config->getRawData());
  }

}
