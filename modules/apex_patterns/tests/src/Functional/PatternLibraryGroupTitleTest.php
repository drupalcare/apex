<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Each library group page is titled with its own group name.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class PatternLibraryGroupTitleTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_patterns', 'toolbar'];

  /**
   * Every group's page title is its own name, and the index keeps the generic one.
   */
  public function testGroupPagesAreTitledWithTheirGroupName(): void {
    $this->drupalLogin($this->drupalCreateUser(['view apex pattern library', 'view media']));
    $groups = \Drupal::service('Drupal\apex_patterns\Service\Library\PatternLibraryBuilderInterface')->groups();
    $this->assertNotEmpty($groups);
    $titles = [];
    foreach ($groups as $group) {
      $this->drupalGet('apex/patterns/library/' . $group['id']);
      $this->assertSession()->statusCodeEquals(200);
      $name = (string) $group['name'];
      $this->assertSession()->elementTextContains('css', 'title', $name);
      $this->assertSession()->elementTextNotContains('css', 'title', 'Apex pattern library');
      $titles[$name] = TRUE;
    }
    $this->assertCount(count($groups), $titles, 'Each group has a distinct title.');
    $this->drupalGet('apex/patterns/library');
    $this->assertSession()->elementTextContains('css', 'title', 'Apex pattern library');
  }

}
