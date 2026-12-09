<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\apex_widgets\Service\Toc\PbSectionBundles;
use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs_bundles\Hook\PbPreprocessHook;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The copy of PB's managed-bundle rule equals PB's own answer.
 *
 * PbSectionBundles restates PbPreprocessHook::managedBundles(), which is
 * private (review m5). This pins the copy: on a real install with
 * paragraphs_bundles and two paragraph_bundle_* sub-modules, both lists
 * must be identical. If PB changes its rule, this goes red.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class PbSectionBundlesDriftTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'file',
    'entity_reference_revisions',
    'paragraphs',
    'paragraphs_bundles',
    'paragraph_bundle_hero',
    'paragraph_bundle_icon',
    'apex',
    'apex_widgets',
  ];

  /**
   * Both lists are identical and non-empty.
   */
  public function testCopyEqualsPbsOwnList(): void {
    $ours = $this->container->get('apex_widgets.section_bundles');
    $this->assertInstanceOf(PbSectionBundles::class, $ours);

    $hook = $this->container->get(PbPreprocessHook::class);
    $method = new \ReflectionMethod($hook, 'managedBundles');
    $theirs = $method->invoke($hook);

    $this->assertContains('hero_bundle', $theirs, 'Control: PB lists a sub-module bundle.');
    $this->assertContains('simple_bundle', $theirs, 'Control: PB lists a base bundle.');
    $this->assertSame($theirs, $ours->bundles());
  }

}
