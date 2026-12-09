<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface;
use Drupal\apex_patterns\Service\Book\PatternBookBuilder;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface;
use Drupal\apex_patterns\Service\Wireframe\WireframeBuilderInterface;
use Drupal\Core\Render\Markup;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The book model joins the registry, the site and the drawing, and translates.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(PatternBookBuilder::class)]
#[Group('apex_patterns')]
final class PatternBookBuilderTest extends UnitTestCase {

  /**
   * The model keeps families, counts, translated words and cache tags.
   *
   * Families keep their patterns, counts split by availability, words go
   * through the translator, and the registry tag is on the model.
   */
  public function testTheModelJoinsEverything(): void {
    $builder = $this->builder();

    $model = $builder->build();

    self::assertSame(['hero', 'tabs'], array_keys($model['families']));
    self::assertSame(['pbp.hero.photo', 'pbp.hero.text'], array_keys($model['families']['hero']['patterns']));
    self::assertSame(
      ['patterns' => 3, 'families' => 2, 'available' => 2, 'missing' => 1],
      $model['counts']
    );
    $photo = $model['families']['hero']['patterns']['pbp.hero.photo'];
    self::assertSame('T:Photo hero', (string) $photo['name']);
    self::assertSame('T:Opens the page', (string) $photo['summary']);
    self::assertNull($photo['avoid_when']);
    self::assertSame('pattern-pbp-hero-photo', $photo['anchor']);
    self::assertSame('<div>wf</div>', (string) $photo['wireframe']);
    self::assertTrue($photo['availability']['available']);
    self::assertSame('pb-sl-hero', $photo['classes']['global']);
    self::assertSame('family-hero', $model['families']['hero']['anchor']);
    self::assertSame('T:Shape one', (string) $model['shapes'][0]['name']);

    $tabs = $model['families']['tabs']['patterns']['pbp.tabs.plain'];
    self::assertFalse($tabs['availability']['available']);
    self::assertSame('check', $tabs['readiness']);
    self::assertSame('Not verified', (string) $tabs['readiness_label']);
    self::assertSame('Showcase', (string) $tabs['tier_label']);
    self::assertSame('Basic', (string) $photo['tier_label']);

    self::assertContains('apex_patterns:registry', $builder->cacheTags());
    self::assertContains('config:core.extension', $builder->cacheTags());
  }

  /**
   * The builder over three fake patterns.
   */
  private function builder(): PatternBookBuilder {
    $pattern = static fn (string $id, string $family, string $name, string $tier, string $readiness): array => [
      'id' => $id,
      'family' => $family,
      'name' => $name,
      'tier' => $tier,
      'readiness' => $readiness,
      'summary' => 'Opens the page',
      'classes' => ['global' => 'pb-sl-' . $family],
      'tree' => ['bundle' => $family . '_bundle'],
    ];
    $patterns = [
      'pbp.hero.photo' => $pattern('pbp.hero.photo', 'hero', 'Photo hero', 'basic', 'ready'),
      'pbp.hero.text' => $pattern('pbp.hero.text', 'hero', 'Text hero', 'basic', 'ready'),
      'pbp.tabs.plain' => $pattern('pbp.tabs.plain', 'tabs', 'Plain tabs', 'showcase', 'check'),
    ];
    $registry = $this->createMock(PatternRegistryInterface::class);
    $registry->method('families')->willReturn([
      'hero' => ['id' => 'hero', 'name' => 'Hero', 'summary' => 'Opens', 'global_class' => 'pb-sl-hero'],
      'tabs' => ['id' => 'tabs', 'name' => 'Tabs', 'summary' => 'Switches', 'global_class' => 'pb-sl-tabs'],
    ]);
    $registry->method('patternsOfFamily')->willReturnCallback(
      static fn (string $family): array => array_filter($patterns, static fn (array $p): bool => $p['family'] === $family)
    );
    $registry->method('shapes')->willReturn([
      'pbs.one' => ['id' => 'pbs.one', 'name' => 'Shape one', 'why' => 'Because', 'class' => 'pb-sl-shape--one'],
    ]);
    $registry->method('meta')->willReturn(['name' => 'x', 'version' => '1.0.0']);

    $availability = $this->createMock(PatternAvailabilityInterface::class);
    $availability->method('check')->willReturnCallback(
      static fn (array $p): array => [
        'available' => $p['family'] !== 'tabs',
        'modules' => [],
        'missing_bundles' => [],
        'missing_modules' => [],
      ]
    );
    $availability->method('cacheTags')->willReturn(['config:core.extension']);

    $wireframes = $this->createMock(WireframeBuilderInterface::class);
    $wireframes->method('build')->willReturn(Markup::create('<div>wf</div>'));

    $translator = $this->createMock(PatternTranslatorInterface::class);
    $translator->method('translate')->willReturnCallback(
      fn (string $source) => $this->getStringTranslationStub()->translate('T:' . $source)
    );

    $builder = new PatternBookBuilder($registry, $availability, $wireframes, $translator);
    $builder->setStringTranslation($this->getStringTranslationStub());
    return $builder;
  }

}
