<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Kernel;

use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Sample\SampleContentInterface;
use Drupal\apex_patterns\Service\Tree\InsertContentSource;
use Drupal\apex_patterns\Service\Tree\PatternBuildMode;
use Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface;
use Drupal\apex_patterns\Service\Tree\SampleContentSource;
use Drupal\apex_patterns\Service\Tree\SampleMediaProviderInterface;
use Drupal\Component\Uuid\Uuid;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\MediaType;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The one pattern walk, in Persist and Preview mode (plan PI1 section 3.1).
 *
 * Goes RED when: a Persist tree carries an id, is not new, or fails entity
 * validation; a banned display field (the global style fields, any
 * *_breakpoints field, BANNED_EXTRA_FIELDS) holds a value on a field PB does
 * not require; the registry classes are missing from the root; a Preview
 * tree loses its temporary negative ids; sample media is created more than
 * once per file and type, or without the fixed UUID; or an editor without
 * create access to the media type gets a picture instead of a message.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class PatternTreeBuilderKernelTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'file',
    'image',
    'breakpoint',
    'responsive_image',
    'link',
    'link_attributes',
    'options',
    'datetime',
    'path',
    'path_alias',
    'menu_ui',
    'views',
    'viewsreference',
    'media',
    'media_library',
    'node',
    'entity_reference_revisions',
    'paragraphs',
    'field_group',
    'paragraphs_bundles',
    'paragraph_bundle_3d_carousel',
    'paragraph_bundle_3d_flip_box',
    'paragraph_bundle_accordion',
    'paragraph_bundle_alert',
    'paragraph_bundle_card',
    'paragraph_bundle_carousel',
    'paragraph_bundle_grid',
    'paragraph_bundle_hero',
    'paragraph_bundle_icon',
    'paragraph_bundle_image',
    'paragraph_bundle_image_background',
    'paragraph_bundle_image_grid',
    'paragraph_bundle_image_overlay',
    'paragraph_bundle_layout',
    'paragraph_bundle_link',
    'paragraph_bundle_modal',
    'paragraph_bundle_node_reference',
    'paragraph_bundle_parallax',
    'paragraph_bundle_slideshow',
    'paragraph_bundle_tabs',
    'paragraph_bundle_views',
    'apex',
    'apex_patterns',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('path_alias');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'user', 'filter', 'image', 'media']);
    $this->container->get('config.installer')->installOptionalConfig();
    // Uid 1 is the super user; tests act as ordinary accounts.
    $this->createUser();

    $fileSystem = $this->container->get('file_system');
    $directory = SampleContentInterface::SAMPLE_DIRECTORY;
    $fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    foreach ($this->container->get(SampleContentInterface::class)->declaredImages() as $image) {
      $uri = $fileSystem->copy($this->root . '/core/tests/fixtures/files/image-test.jpg', $directory . '/' . $image['file'], FileExists::Replace);
      File::create(['uri' => $uri, 'status' => 1])->save();
    }
  }

  /**
   * Every available pattern builds a valid, saveable Persist tree.
   */
  public function testPersistTreesAreSaveableAndClean(): void {
    $this->setCurrentUser($this->createUser($this->mediaCreatePermissions()));
    $builder = $this->container->get(PatternTreeBuilderInterface::class);
    $source = $this->container->get(InsertContentSource::class);
    $built = 0;
    foreach ($this->container->get(PatternRegistryInterface::class)->patterns() as $id => $pattern) {
      try {
        $root = $builder->build($pattern, $source, PatternBuildMode::Persist);
      }
      catch (\InvalidArgumentException) {
        // A paragraph type this test site lacks; availability hides it.
        continue;
      }
      $built++;
      $this->assertSame($this->expectedClasses($pattern), (string) $root->get(PatternTreeBuilderInterface::CLASS_FIELD)->value, "$id: registry classes on the root.");
      $this->assertTree($root, (string) $id, $builder);
      $root->save();
      $this->assertGreaterThan(0, (int) $root->id(), "$id: saved with a real id.");
    }
    $this->assertGreaterThan(0, $built, 'At least one pattern was built.');
  }

  /**
   * Preview keeps the library's temporary negative ids.
   */
  public function testPreviewKeepsTemporaryIds(): void {
    $builder = $this->container->get(PatternTreeBuilderInterface::class);
    $source = $this->container->get(SampleContentSource::class);
    foreach ($this->container->get(PatternRegistryInterface::class)->patterns() as $pattern) {
      try {
        $root = $builder->build($pattern, $source, PatternBuildMode::Preview);
      }
      catch (\InvalidArgumentException) {
        continue;
      }
      $this->assertLessThan(0, (int) $root->id());
      $this->assertTrue($root->isNew());
      return;
    }
    $this->fail('No pattern could be built.');
  }

  /**
   * Sample media is created once per file and type, under a fixed UUID.
   */
  public function testSampleMediaIsReusedByFixedUuid(): void {
    $account = $this->createUser($this->mediaCreatePermissions());
    $provider = $this->container->get(SampleMediaProviderInterface::class);
    $image = $this->container->get(SampleContentInterface::class)->image('');
    $this->assertNotNull($image);
    $type = $this->imageMediaType();
    $field = $type->getSource()->getSourceFieldDefinition($type)->getName();
    $first = $provider->media($type->id(), $field, $image['file'], $image['alt'], $account);
    $second = $provider->media($type->id(), $field, $image['file'], $image['alt'], $account);
    $this->assertNotNull($first);
    $this->assertSame($first->id(), $second->id());
    $this->assertSame($provider->uuid($type->id(), basename($image['file']->getFileUri())), $first->uuid());
    $this->assertTrue(Uuid::isValid($first->uuid()));
    $this->assertCount(1, $this->container->get('entity_type.manager')->getStorage('media')->loadMultiple());
  }

  /**
   * A captioned sample picture is its own shared item.
   */
  public function testCaptionedSampleMediaIsItsOwnItem(): void {
    $account = $this->createUser($this->mediaCreatePermissions());
    $provider = $this->container->get(SampleMediaProviderInterface::class);
    $image = $this->container->get(SampleContentInterface::class)->image('');
    $this->assertNotNull($image);
    $type = $this->imageMediaType();
    $field = $type->getSource()->getSourceFieldDefinition($type)->getName();
    $plain = $provider->media($type->id(), $field, $image['file'], $image['alt'], $account);
    $captioned = $provider->media($type->id(), $field, $image['file'], $image['alt'], $account, 'key:en', 'A caption.');
    $again = $provider->media($type->id(), $field, $image['file'], $image['alt'], $account, 'key:en', 'A caption.');
    $other = $provider->media($type->id(), $field, $image['file'], $image['alt'], $account, 'key:fr', 'Une légende.');
    $this->assertNotSame($plain->id(), $captioned->id());
    $this->assertSame($captioned->id(), $again->id());
    $this->assertNotSame($captioned->id(), $other->id());
    if ($captioned->hasField('pb_image_caption')) {
      $this->assertSame('A caption.', $captioned->get('pb_image_caption')->value);
      $this->assertTrue($plain->get('pb_image_caption')->isEmpty());
    }
  }

  /**
   * Without create access: no media, an empty field and a message.
   */
  public function testNoMediaWithoutCreateAccess(): void {
    $this->setCurrentUser($this->createUser(['view media']));
    $type = $this->imageMediaType();
    $account = $this->container->get('current_user');
    $this->assertFalse($this->container->get('entity_type.manager')->getAccessControlHandler('media')->createAccess($type->id(), $account));
    $source = $this->container->get(InsertContentSource::class);
    $builder = $this->container->get(PatternTreeBuilderInterface::class);
    foreach ($this->container->get(PatternRegistryInterface::class)->patterns() as $pattern) {
      if (!str_contains((string) json_encode($pattern['tree'] ?? []), 'pb_content_image')) {
        continue;
      }
      try {
        $builder->build($pattern, $source, PatternBuildMode::Persist);
      }
      catch (\InvalidArgumentException) {
        continue;
      }
      if ($source->messages() !== []) {
        $this->assertCount(0, $this->container->get('entity_type.manager')->getStorage('media')->loadMultiple());
        return;
      }
    }
    $this->fail('No pattern with a media field produced the "picture left out" message.');
  }

  /**
   * Asserts one Persist tree node and everything below it.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   A tree node.
   * @param string $id
   *   The pattern id, for messages.
   * @param \Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface $builder
   *   The builder, for its field policy.
   */
  private function assertTree(ParagraphInterface $paragraph, string $id, PatternTreeBuilderInterface $builder): void {
    $this->assertNull($paragraph->id(), "$id: no id before save.");
    $this->assertTrue($paragraph->isNew(), "$id: new.");
    // A listing (a viewsreference) is left empty by design, never faked
    // (SampleContentSource::value(): the editor picks the view), so PB's
    // required-field violation on an empty listing is the one expected
    // violation; it is asserted below, and any other violation still fails.
    $listings = [];
    foreach ($paragraph->getFields() as $name => $items) {
      if ($items->getFieldDefinition()->getType() === 'viewsreference') {
        $this->assertTrue($items->isEmpty(), "$id: listing field $name on {$paragraph->bundle()} is left empty, never faked.");
        $listings[] = $name;
      }
    }
    $violations = array_filter(
      iterator_to_array($paragraph->validate()),
      static fn ($v): bool => !in_array(explode('.', $v->getPropertyPath())[0], $listings, TRUE),
    );
    $this->assertCount(0, $violations, "$id: {$paragraph->bundle()} validates. " . implode(' | ', array_map(static fn ($v): string => $v->getPropertyPath() . ': ' . strip_tags((string) $v->getMessage()), $violations)));
    foreach ($paragraph->getFields() as $name => $items) {
      $definition = $items->getFieldDefinition();
      if ($builder->isBanned($paragraph->bundle(), $name) && !$definition->isRequired()) {
        $this->assertTrue($items->isEmpty(), "$id: banned field $name on {$paragraph->bundle()} is empty.");
      }
      if ($definition->getType() === 'entity_reference_revisions') {
        foreach ($items as $item) {
          if ($item->entity instanceof ParagraphInterface) {
            $this->assertTree($item->entity, $id, $builder);
          }
        }
      }
    }
  }

  /**
   * The registry classes the root must carry.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return string
   *   Global, variant then stage classes, space separated.
   */
  private function expectedClasses(array $pattern): string {
    $classes = array_merge([(string) ($pattern['classes']['global'] ?? '')], array_map('strval', (array) ($pattern['classes']['variant'] ?? [])));
    // The stage's classes follow the pattern's own (rule 9): the builder adds
    // them from the one map, PatternTreeBuilderInterface::STAGE_CLASSES.
    $stage = is_array($pattern['stage'] ?? NULL) ? $pattern['stage'] : [];
    $stage_classes = PatternTreeBuilderInterface::STAGE_CLASSES[(string) ($stage['width'] ?? '')][(string) ($stage['ground'] ?? '')] ?? '';
    $classes = array_merge($classes, explode(' ', $stage_classes));
    return implode(' ', array_values(array_unique(array_filter($classes, static fn (string $c): bool => $c !== ''))));
  }

  /**
   * The first media type whose source is an image field.
   *
   * @return \Drupal\media\Entity\MediaType
   *   The media type.
   */
  private function imageMediaType(): MediaType {
    foreach (MediaType::loadMultiple() as $type) {
      $source = $type->getSource()->getSourceFieldDefinition($type);
      if ($source !== NULL && $source->getType() === 'image') {
        return $type;
      }
    }
    $this->fail('No image media type is installed.');
  }

  /**
   * Permissions to create every image media type.
   *
   * @return list<string>
   *   Permission names.
   */
  private function mediaCreatePermissions(): array {
    // 'access content' lets an editor view the public sample files a pattern
    // references directly (a background image is a file, not a media item).
    $permissions = ['access content', 'view media'];
    foreach (MediaType::loadMultiple() as $type) {
      $permissions[] = 'create ' . $type->id() . ' media';
    }
    return $permissions;
  }

}
