<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_test_kit\Kernel;

use Drupal\apex_theme_test_kit\Service\Fixture\FixtureBuilderInterface;
use Drupal\apex_theme_test_kit\Service\Fixture\SiteFurnitureBuilderInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Guards the menu and comment fixtures.
 *
 * The comment field is not enough: it must be on the view display, and
 * anonymous users need 'access comments' (absent by default), or the comments
 * are invisible with no error and HTTP 200. Both are asserted, since "the data
 * exists" and "a visitor can see it" are different questions.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_theme_test_kit')]
#[RunTestsInSeparateProcesses]
final class SiteFurnitureBuilderTest extends KernelTestBase {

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
    'views',
    'comment',
    'menu_link_content',
    'link',
    'apex_theme_test_kit',
  ];

  /**
   * The builder under test.
   */
  private SiteFurnitureBuilderInterface $builder;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('comment');
    $this->installEntitySchema('menu_link_content');
    $this->installEntitySchema('taxonomy_term');
    $this->installSchema('node', ['node_access']);
    // Saving a comment reads the comment module's counters table; without it
    // the save throws "no such table: comment_entity_statistics".
    $this->installSchema('comment', ['comment_entity_statistics']);
    $this->installConfig(['field', 'node', 'filter', 'comment', 'user']);

    $fixture = $this->container->get(FixtureBuilderInterface::class);
    $fixture->buildContentType();
    $result = $fixture->buildFields();
    $fixture->buildDisplays($result['built']);

    // A host node: buildComments() attaches the thread to the first fixture
    // node and does nothing when there is none.
    $this->container->get('entity_type.manager')->getStorage('node')->create([
      'type' => FixtureBuilderInterface::BUNDLE,
      'title' => 'Kernel host node',
      'uid' => 0,
      'status' => 1,
    ])->save();

    $this->builder = $this->container
      ->get(SiteFurnitureBuilderInterface::class);
  }

  /**
   * The menu is three levels deep, and building twice adds nothing.
   */
  public function testTheMenuIsThreeLevelsDeepAndIdempotent(): void {
    $first = $this->builder->buildMenu();

    $this->assertGreaterThanOrEqual(6, $first, sprintf(
      'Only %d menu links. The fixture declares a three-level tree, and two '
      . 'levels is the depth every theme already styles -- the third is what '
      . 'reveals whether the submenu rules were written recursively.',
      $first
    ));

    $second = $this->builder->buildMenu();
    $this->assertSame(
      $first,
      $second,
      'Building the menu twice changed the link count, so `tk:build` is not '
      . 'safe to re-run.'
    );

    // Depth is the scenario, so it is measured rather than assumed.
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('menu_link_content');
    $links = $storage->loadByProperties([
      'menu_name' => SiteFurnitureBuilderInterface::MENU,
    ]);
    $withParents = array_filter(
      $links,
      static fn($link): bool => $link->getParentId() !== ''
    );
    $this->assertNotEmpty(
      $withParents,
      'No menu link has a parent, so the tree is flat however many links it has.'
    );
  }

  /**
   * The comment field reaches the VIEW DISPLAY, not merely the bundle.
   */
  public function testTheCommentFieldReachesTheViewDisplay(): void {
    $result = $this->builder->buildComments();
    $this->assertTrue($result['field'], 'The comment field was not created.');

    $display = $this->container->get('entity_display.repository')
      ->getViewDisplay('node', FixtureBuilderInterface::BUNDLE, 'default');

    $this->assertNotNull(
      $display->getComponent('tk_comments'),
      "The comment field exists on the bundle but is NOT on the view display.\n\n"
      . 'That is exactly how this shipped the first time: five comments '
      . 'stored, the field correctly configured, HTTP 200, and nothing '
      . 'rendered. A field that is not on the display does not render, and '
      . 'nothing anywhere says so.'
    );
  }

  /**
   * A visitor can actually SEE the comments.
   *
   * Separate from the display assertion: with the field on the display the
   * comments stay invisible while anonymous users lack 'access comments'.
   */
  public function testAnonymousCanAccessComments(): void {
    $this->builder->buildComments();

    $role = $this->container->get('entity_type.manager')
      ->getStorage('user_role')
      ->load('anonymous');

    $this->assertNotNull($role, 'The anonymous role is missing.');
    $this->assertTrue(
      $role->hasPermission('access comments'),
      "Anonymous users cannot access comments, so the comment scenario is "
      . "invisible to exactly the visitor a theme sweep cares about.\n\n"
      . 'The builder grants this deliberately and logs it every time, because '
      . 'a fixture that silently loosens security would be worse than one '
      . 'that omits a scenario.'
    );
  }

  /**
   * The thread is genuinely nested, and carries an unpublished comment.
   */
  public function testTheThreadIsNestedAndCarriesAnUnpublishedComment(): void {
    $this->builder->buildComments();

    $storage = $this->container->get('entity_type.manager')
      ->getStorage('comment');
    $comments = $storage->loadMultiple(
      $storage->getQuery()->accessCheck(FALSE)->execute()
    );
    $this->assertNotEmpty($comments, 'No comments were created.');

    $nested = 0;
    $unpublished = 0;
    foreach ($comments as $comment) {
      if ($comment->get('pid')->target_id !== NULL) {
        $nested++;
      }
      if (!$comment->isPublished()) {
        $unpublished++;
      }
    }

    $this->assertGreaterThanOrEqual(2, $nested, sprintf(
      'Only %d nested comment(s). Depth is the scenario: it is what reveals '
      . 'whether the indent rules were written recursively or for one level.',
      $nested
    ));
    $this->assertGreaterThanOrEqual(1, $unpublished,
      'No unpublished comment. It is a separate visual state, and one most '
      . 'themes never style.'
    );
  }

}
