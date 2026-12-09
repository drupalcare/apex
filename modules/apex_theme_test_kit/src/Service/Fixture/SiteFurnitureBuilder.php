<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Service\Fixture;

use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Builds the site furniture a theme renders around the content.
 *
 * Menus and comments sit here rather than in the content fixture because they
 * fail independently of the nodes.
 *
 * Everything is idempotent.
 *
 * @see docs/SCENARIO-MAP.md
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SiteFurnitureBuilder implements SiteFurnitureBuilderInterface {

  /**
   * The menu tree, as title => children.
   *
   * The long title is deliberate: menus are where a long label first wraps
   * or overflows.
   *
   * @var array<string, array<string, list<string>>>
   */
  private const array MENU_TREE = [
    'Level one' => [
      'Level two A' => ['Level three A1', 'Level three A2'],
      'Level two B' => [],
    ],
    'Level one, with a deliberately long label that will wrap' => [
      'Level two C' => ['Level three C1'],
    ],
  ];

  /**
   * Lines collected during a run.
   *
   * @var list<string>
   */
  private array $log = [];

  /**
   * Constructs the builder.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler, used to detect the comment module.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user, used as the comment author.
   * @param \Drupal\Core\Entity\EntityDisplayRepositoryInterface $displayRepository
   *   The entity display repository.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly AccountInterface $currentUser,
    private readonly EntityDisplayRepositoryInterface $displayRepository,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function takeLog(): array {
    $log = $this->log;
    $this->log = [];
    return $log;
  }

  /**
   * Records a line for the caller to print.
   *
   * @param string $line
   *   The line.
   */
  private function say(string $line): void {
    $this->log[] = $line;
  }

  /**
   * {@inheritdoc}
   */
  public function buildMenu(): int {
    $menuStorage = $this->entityTypeManager->getStorage('menu');
    if ($menuStorage->load(self::MENU) === NULL) {
      $menuStorage->create([
        'id' => self::MENU,
        'label' => 'TK Sweep menu',
        'description' => 'Three-level menu for the theme sweep.',
      ])->save();
      $this->say('created menu ' . self::MENU);
    }

    $linkStorage = $this->entityTypeManager->getStorage('menu_link_content');
    $create = function (string $title, string $parent): string {
      $linkStorage = $this->entityTypeManager->getStorage('menu_link_content');
      $existing = $linkStorage->loadByProperties([
        'menu_name' => self::MENU,
        'title' => $title,
      ]);
      if ($existing !== []) {
        $link = reset($existing);
      }
      else {
        $link = $linkStorage->create([
          'menu_name' => self::MENU,
          'title' => $title,
          'link' => ['uri' => 'internal:/tk/messages'],
          'parent' => $parent,
          'expanded' => TRUE,
        ]);
        $link->save();
      }

      return 'menu_link_content:' . $link->uuid();
    };

    foreach (self::MENU_TREE as $one => $children) {
      $oneId = $create($one, '');
      foreach ($children as $two => $threes) {
        $twoId = $create($two, $oneId);
        foreach ($threes as $three) {
          $create($three, $twoId);
        }
      }
    }

    $count = (int) $linkStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('menu_name', self::MENU)
      ->count()
      ->execute();
    $this->say(sprintf('menu: %d links across 3 levels', $count));

    return $count;
  }

  /**
   * {@inheritdoc}
   */
  public function buildComments(): array {
    if (!$this->moduleHandler->moduleExists('comment')) {
      $this->say('comments: SKIPPED, the comment module is not enabled');
      return ['field' => FALSE, 'comments' => 0];
    }

    $fieldStorage = $this->entityTypeManager
      ->getStorage('field_storage_config');
    $fieldConfig = $this->entityTypeManager->getStorage('field_config');

    if ($fieldStorage->load('node.tk_comments') === NULL) {
      $fieldStorage->create([
        'field_name' => 'tk_comments',
        'entity_type' => 'node',
        'type' => 'comment',
        'settings' => ['comment_type' => 'comment'],
      ])->save();
    }
    $instanceId = 'node.' . FixtureBuilderInterface::BUNDLE . '.tk_comments';
    if ($fieldConfig->load($instanceId) === NULL) {
      $fieldConfig->create([
        'field_storage' => $fieldStorage->load('node.tk_comments'),
        'bundle' => FixtureBuilderInterface::BUNDLE,
        'label' => 'Comments',
        'required' => FALSE,
        // 2 is CommentItemInterface::OPEN. The constant is not used so the
        // comment module stays a soft dependency of this class.
        'default_value' => [['status' => 2]],
      ])->save();
      $this->say('created comment field on ' . FixtureBuilderInterface::BUNDLE);
    }

    // The field is not enough: one absent from the view display does not
    // render, with no error (buildDisplays() ran before this field existed).
    // Setting the component makes the comments visible.
    $viewDisplay = $this->displayRepository
      ->getViewDisplay('node', FixtureBuilderInterface::BUNDLE, 'default');
    if ($viewDisplay->getComponent('tk_comments') === NULL) {
      $viewDisplay->setComponent('tk_comments', [
        'label' => 'above',
        'type' => 'comment_default',
        'weight' => 100,
      ])->save();
      $this->say('added tk_comments to the default view display');
    }
    $formDisplay = $this->displayRepository
      ->getFormDisplay('node', FixtureBuilderInterface::BUNDLE, 'default');
    if ($formDisplay->getComponent('tk_comments') === NULL) {
      $formDisplay->setComponent('tk_comments', ['weight' => 100])->save();
    }

    $this->grantCommentAccess();

    $host = $this->firstFixtureNode();
    if ($host === NULL) {
      $this->say('comments: no fixture node to attach them to');
      return ['field' => TRUE, 'comments' => 0];
    }

    $commentStorage = $this->entityTypeManager->getStorage('comment');
    $existing = (int) $commentStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('entity_id', $host->id())
      ->count()
      ->execute();
    if ($existing > 0) {
      $this->say(sprintf('comments: %d already present', $existing));
      return ['field' => TRUE, 'comments' => $existing];
    }

    // A thread three deep (reveals whether indent rules were written
    // recursively), plus one unpublished (a visual state most themes skip).
    $root = $this->comment($host->id(), 'A root comment.', NULL, TRUE);
    $child = $this->comment($host->id(), 'A reply to the root.', $root, TRUE);
    $this->comment($host->id(), 'A reply to the reply, three deep.', $child, TRUE);
    $this->comment($host->id(), 'A second root comment.', NULL, TRUE);
    $this->comment($host->id(), 'An UNPUBLISHED comment.', NULL, FALSE);

    $count = (int) $commentStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('entity_id', $host->id())
      ->count()
      ->execute();
    $this->say(sprintf(
      'comments: %d on node %s, threaded 3 deep, 1 unpublished',
      $count,
      $host->id()
    ));

    return ['field' => TRUE, 'comments' => $count];
  }

  /**
   * Creates one comment.
   *
   * @param int|string|null $nodeId
   *   The host node id.
   * @param string $body
   *   The comment body.
   * @param int|null $parent
   *   The parent comment id, or NULL for a root comment.
   * @param bool $published
   *   Whether the comment is published.
   *
   * @return int
   *   The new comment id.
   */
  private function comment(
    int|string|null $nodeId,
    string $body,
    ?int $parent,
    bool $published,
  ): int {
    $values = [
      'entity_type' => 'node',
      'entity_id' => $nodeId,
      'field_name' => 'tk_comments',
      'comment_type' => 'comment',
      'subject' => mb_substr($body, 0, 40),
      'uid' => $this->currentUser->id(),
      'status' => $published ? 1 : 0,
      'comment_body' => ['value' => $body, 'format' => 'plain_text'],
    ];
    if ($parent !== NULL) {
      $values['pid'] = $parent;
    }
    $comment = $this->entityTypeManager->getStorage('comment')
      ->create($values);
    $comment->save();

    return (int) $comment->id();
  }

  /**
   * Returns the first fixture node, or NULL when none exists.
   *
   * @return \Drupal\node\NodeInterface|null
   *   The node.
   */
  private function firstFixtureNode() {
    $storage = $this->entityTypeManager->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', FixtureBuilderInterface::BUNDLE)
      ->sort('nid')
      ->range(0, 1)
      ->execute();

    return $ids === [] ? NULL : $storage->load(reset($ids));
  }

  /**
   * Grants 'access comments' so the comment scenario is actually visible.
   *
   * This changes a site permission, so the grant is logged on every run
   * rather than done quietly. Without it Drupal hides the comment thread from
   * anonymous visitors while the page still returns HTTP 200. This module is a
   * development fixture never installed on a site serving real visitors.
   */
  private function grantCommentAccess(): void {
    $roles = $this->entityTypeManager->getStorage('user_role')
      ->loadMultiple(['anonymous', 'authenticated']);
    foreach ($roles as $role) {
      if ($role->hasPermission('access comments')) {
        continue;
      }
      $role->grantPermission('access comments');
      $role->save();
      $this->say(sprintf(
        'PERMISSION CHANGED: granted "access comments" to %s, or the comment '
        . 'scenario renders nothing at all',
        $role->id()
      ));
    }
  }

}
