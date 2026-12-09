<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_test_kit\Kernel;

use Drupal\apex_theme_test_kit\Service\Fixture\FixtureBuilderInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Proves the fixture actually builds, and builds the same way twice.
 *
 * The Unit tier grades the matrix as data; this grades behavior: the declared
 * fields can be created on a real entity type, the four label displays reach
 * the view display, and a second run is a no-op (`tk:build` must be safe
 * against a site that already has the fixture).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_theme_test_kit')]
#[RunTestsInSeparateProcesses]
final class FixtureBuilderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'text',
    'options',
    'link',
    'datetime',
    'image',
    'file',
    'taxonomy',
    'filter',
    'apex_theme_test_kit',
  ];

  /**
   * The builder under test.
   */
  private FixtureBuilderInterface $builder;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('file');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'node', 'filter']);

    $this->builder = $this->container
      ->get(FixtureBuilderInterface::class);
  }

  /**
   * The structure builds, and every declared field that can exist does.
   */
  public function testTheStructureBuilds(): void {
    $this->builder->buildTaxonomy();
    $this->builder->buildContentType();
    $result = $this->builder->buildFields();

    $nodeType = $this->container->get('entity_type.manager')
      ->getStorage('node_type')
      ->load(FixtureBuilderInterface::BUNDLE);
    $this->assertNotNull(
      $nodeType,
      'The content type was not created, so nothing downstream can be true.'
    );

    $vocabulary = $this->container->get('entity_type.manager')
      ->getStorage('taxonomy_vocabulary')
      ->load(FixtureBuilderInterface::VOCABULARY);
    $this->assertNotNull($vocabulary, 'The vocabulary was not created.');

    $this->assertGreaterThan(
      20,
      count($result['built']),
      'Far fewer fields were built than the matrix declares. A silent skip '
      . 'removes scenarios from every future sweep, so the count is graded '
      . 'rather than trusted.'
    );

    // A skip is legitimate but must be reported.
    foreach ($result['skipped'] as $name => $reason) {
      $this->assertNotEmpty($reason, sprintf(
        'Field "%s" was skipped with no reason given. An unexplained skip is '
        . 'indistinguishable from a bug.',
        $name
      ));
    }
  }

  /**
   * All four label displays reach the view display, not merely the constant.
   */
  public function testAllFourLabelDisplaysReachTheViewDisplay(): void {
    $this->builder->buildTaxonomy();
    $this->builder->buildContentType();
    $result = $this->builder->buildFields();
    $this->builder->buildDisplays($result['built']);

    $display = $this->container->get('entity_display.repository')
      ->getViewDisplay('node', FixtureBuilderInterface::BUNDLE, 'default');

    $seen = [];
    foreach ($result['built'] as $name) {
      $component = $display->getComponent($name);
      if ($component !== NULL && isset($component['label'])) {
        $seen[$component['label']] = TRUE;
      }
    }

    foreach (['above', 'inline', 'hidden', 'visually_hidden'] as $label) {
      $this->assertArrayHasKey($label, $seen, sprintf(
        'The "%s" label display never reached the saved view display.\n\n'
        . 'Declaring it in the matrix is not enough -- buildDisplays() has to '
        . 'write it, and this is the only tier that can tell the difference.',
        $label
      ));
    }
  }

  /**
   * Building twice changes nothing and throws nothing.
   */
  public function testBuildingTwiceChangesNothing(): void {
    $this->builder->buildTaxonomy();
    $this->builder->buildContentType();
    $first = $this->builder->buildFields();
    $this->builder->buildDisplays($first['built']);

    $termsBefore = $this->countTerms();

    $this->builder->buildTaxonomy();
    $this->builder->buildContentType();
    $second = $this->builder->buildFields();
    $this->builder->buildDisplays($second['built']);

    $this->assertSame(
      $first['built'],
      $second['built'],
      'A second build produced a different field set. `tk:build` is documented '
      . 'as safe to re-run, and the workflow depends on it.'
    );
    $this->assertSame(
      $termsBefore,
      $this->countTerms(),
      'A second build duplicated taxonomy terms. Idempotency has to hold for '
      . 'content as well as config, or repeated sweeps drift apart.'
    );
  }

  /**
   * Returns the number of terms in the kit's vocabulary.
   *
   * @return int
   *   The count.
   */
  private function countTerms(): int {
    return (int) $this->container->get('entity_type.manager')
      ->getStorage('taxonomy_term')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', FixtureBuilderInterface::VOCABULARY)
      ->count()
      ->execute();
  }

}
