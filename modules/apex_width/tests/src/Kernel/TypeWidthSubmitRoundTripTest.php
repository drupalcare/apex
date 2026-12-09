<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Kernel;

use Drupal\apex_width\Entity\TypeWidthInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Round-trips the per-content-type width theme-settings submit handler.
 *
 * Apex_width_type_widths_submit() is the procedural #submit callback the
 * theme-settings form registers (via ThemeSettingsSubscriber) to persist
 * per-bundle widths into the apex_type_width config entity. It is referenced
 * by string name and drives real config-entity storage, so a Kernel test is
 * the right tier — the unit tests only assert against mocked storage. This
 * proves the submitted width__type_{bundle}_value/_unit form values upsert an
 * entity when the value is greater than zero and delete it on 0/blank (inherit
 * global). That written/deleted contract is what the legacy flat-key
 * retirement must preserve, so this locks it before the flat keys are removed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
#[RunTestsInSeparateProcesses]
final class TypeWidthSubmitRoundTripTest extends KernelTestBase {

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
    'apex',
    'apex_theme_settings',
    'apex_width',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Saving a NodeType fires ConfigEntityBundleBase::postSave(), which asks
    // EntityBundleListener for the 'node' storage. Without the entity schema
    // that lookup throws "The node entity type does not exist" before any of
    // this class's own assertions run, so the schema is a precondition of the
    // fixture rather than of anything under test.
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');

    // The submit handler loops the node bundles, so at least one must exist.
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Basic page'])->save();
  }

  /**
   * A positive submitted value creates the entity; a 0 value writes nothing.
   */
  public function testPositiveValueCreatesEntityZeroWritesNothing(): void {
    $this->submitTypeWidths([
      'width__type_article_value' => 1200,
      'width__type_article_unit' => 'px',
      'width__type_page_value' => 0,
      'width__type_page_unit' => 'px',
    ]);

    $article = $this->loadTypeWidth('article');
    $this->assertInstanceOf(TypeWidthInterface::class, $article);
    $this->assertSame(1200.0, $article->getWidthValue());
    $this->assertSame('px', $article->getWidthUnit());

    // A 0 value means "inherit global": no entity is written for that bundle.
    $this->assertNull($this->loadTypeWidth('page'));
  }

  /**
   * Re-submitting a bundle updates its existing entity in place.
   */
  public function testResubmitUpdatesExistingEntity(): void {
    $this->submitTypeWidths([
      'width__type_article_value' => 1200,
      'width__type_article_unit' => 'px',
    ]);
    $this->submitTypeWidths([
      'width__type_article_value' => 90,
      'width__type_article_unit' => 'rem',
    ]);

    $article = $this->loadTypeWidth('article');
    $this->assertInstanceOf(TypeWidthInterface::class, $article);
    $this->assertSame(90.0, $article->getWidthValue());
    $this->assertSame('rem', $article->getWidthUnit());

    // The upsert must not leave a duplicate behind.
    $this->assertCount(1, $this->storage()->loadMultiple());
  }

  /**
   * Submitting 0 (or blank) for a configured bundle deletes its entity.
   */
  public function testZeroOrBlankValueDeletesEntity(): void {
    $this->submitTypeWidths([
      'width__type_article_value' => 1200,
      'width__type_article_unit' => 'px',
    ]);
    $this->assertInstanceOf(
      TypeWidthInterface::class,
      $this->loadTypeWidth('article'),
    );

    // Back to inherit-global: the entity is removed.
    $this->submitTypeWidths([
      'width__type_article_value' => 0,
      'width__type_article_unit' => 'px',
    ]);
    $this->assertNull($this->loadTypeWidth('article'));

    // A blank value is treated the same as 0 (delete / no-op).
    $this->submitTypeWidths([
      'width__type_article_value' => '',
      'width__type_article_unit' => 'px',
    ]);
    $this->assertNull($this->loadTypeWidth('article'));
  }

  /**
   * A disallowed unit is normalized to the default on the stored entity.
   */
  public function testInvalidUnitIsNormalizedOnStore(): void {
    $this->submitTypeWidths([
      'width__type_article_value' => 800,
      'width__type_article_unit' => 'vw',
    ]);

    $article = $this->loadTypeWidth('article');
    $this->assertInstanceOf(TypeWidthInterface::class, $article);
    // WidthCalculator::DEFAULT_WIDTH_UNIT ('px') replaces the bad unit.
    $this->assertSame('px', $article->getWidthUnit());
  }

  /**
   * Invokes the procedural theme-settings submit handler with form values.
   *
   * The per-type toggle is submitted ON unless a caller says otherwise. The
   * handler opens with that check and, when it is off, deletes every entity
   * and returns without reading a single width__type_* value — the rule-27a
   * reset. So every case in this class, which is about the *write* path, has
   * to submit the toggle on; the off path is covered end to end by
   * WidthSettingsFormTest through a real POST.
   *
   * @param array<string, mixed> $values
   *   The submitted form values (flat width__type_{bundle}_value/_unit keys).
   */
  private function submitTypeWidths(array $values): void {
    $form = [];
    $formState = new FormState();
    $formState->setValues($values + ['width__per_type_on' => TRUE]);
    apex_width_type_widths_submit($form, $formState);
  }

  /**
   * Loads the apex_type_width entity for a bundle, if any.
   *
   * @param string $bundle
   *   The content-type machine name (the entity ID).
   *
   * @return \Drupal\apex_width\Entity\TypeWidthInterface|null
   *   The entity, or NULL when none is stored.
   */
  private function loadTypeWidth(string $bundle): ?TypeWidthInterface {
    $entity = $this->storage()->load($bundle);

    return $entity instanceof TypeWidthInterface ? $entity : NULL;
  }

  /**
   * Returns the apex_type_width config-entity storage.
   *
   * @return \Drupal\Core\Entity\EntityStorageInterface
   *   The storage handler.
   */
  private function storage(): EntityStorageInterface {
    return $this->container->get('entity_type.manager')
      ->getStorage('apex_type_width');
  }

}
