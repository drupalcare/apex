<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs_bundles_ai\SectionSource\SectionSources;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The patterns reach the Paragraphs Bundles AI bar only when apex_patterns is on.
 *
 * Owner, 2026-10-25: "if you disable patterns, you should not see the list".
 * The source is registered by ApexPatternsServiceProvider, not by a services
 * file, so it exists exactly when both modules are installed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class PatternSectionSourceKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'node',
    'text',
    'filter',
    'key',
    'ai',
    'entity_reference_revisions',
    'paragraphs',
    'paragraphs_bundles',
    'paragraphs_bundles_ai',
    'apex',
    'apex_blueprint',
    'apex_patterns',
  ];

  /**
   * With both modules installed, the patterns are a source.
   */
  public function testPatternsAreASourceWhenBothModulesAreInstalled(): void {
    $sources = $this->container->get('paragraphs_bundles_ai.section_sources');
    self::assertInstanceOf(SectionSources::class, $sources);
    self::assertArrayHasKey('apex_patterns', $sources->all());
  }

  /**
   * Without apex_patterns, the bar has no source and so no Patterns group.
   */
  public function testNoSourceWhenApexPatternsIsNotInstalled(): void {
    $this->disableModules(['apex_patterns']);
    $sources = $this->container->get('paragraphs_bundles_ai.section_sources');
    self::assertSame([], $sources->all());
  }

  /**
   * A source item's value round-trips; a bundle name and an unknown id do not.
   */
  public function testResolveRoundTripsAndRefusesWhatIsNotASourceItem(): void {
    $sources = $this->container->get('paragraphs_bundles_ai.section_sources');

    $value = SectionSources::value('apex_patterns', 'pbp.hero.centered');
    self::assertSame('source:apex_patterns:pbp.hero.centered', $value);
    $resolved = $sources->resolve($value);
    self::assertNotNull($resolved);
    self::assertSame('apex_patterns', $resolved[0]->id());
    self::assertSame('pbp.hero.centered', $resolved[1]);

    self::assertNull($sources->resolve('hero_bundle'), 'A bundle name is not a source item.');
    self::assertNull($sources->resolve(SectionSources::value('nope', 'x')), 'An unknown source resolves to nothing.');
    self::assertNull($sources->resolve('source:apex_patterns:'), 'An empty key resolves to nothing.');
  }

}
