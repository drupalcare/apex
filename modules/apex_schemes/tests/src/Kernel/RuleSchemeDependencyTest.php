<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins that a rule pointing at a custom scheme depends on it.
 *
 * A custom scheme is stored on the rule as `custom:<id>` and is a config
 * entity. Without a declared dependency, deleting the scheme left a rule that
 * named nothing. Predefined and signature schemes are files, not config, so
 * they add no dependency.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class RuleSchemeDependencyTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
  }

  /**
   * A custom-scheme rule depends on the scheme; deleting it deletes the rule.
   */
  public function testCustomSchemeRuleDependsOnAndFollowsTheScheme(): void {
    ColorScheme::create(['id' => 'harbor', 'label' => 'Harbor'])->save();
    ColorSchemeRule::create([
      'id' => 'uses_custom',
      'label' => 'Uses custom',
      'scheme_id' => 'custom:harbor',
    ])->save();
    ColorSchemeRule::create([
      'id' => 'uses_predefined',
      'label' => 'Uses predefined',
      'scheme_id' => 'ocean',
    ])->save();

    $rule = ColorSchemeRule::load('uses_custom');
    self::assertInstanceOf(ColorSchemeRule::class, $rule);
    self::assertContains('apex_schemes.scheme.harbor', $rule->getDependencies()['config'] ?? []);

    $predefined = ColorSchemeRule::load('uses_predefined');
    self::assertInstanceOf(ColorSchemeRule::class, $predefined);
    self::assertSame([], $predefined->getDependencies()['config'] ?? [], 'Control: a file scheme adds no config dependency.');

    ColorScheme::load('harbor')?->delete();

    self::assertNull(ColorSchemeRule::load('uses_custom'), 'The rule goes with its scheme.');
    self::assertNotNull(ColorSchemeRule::load('uses_predefined'), 'Control: the unrelated rule survives.');
  }

}
