<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit;

use Drupal\apex_font\Service\Font\FontDataProvider;
use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Only FontDataProviderInterface::SLOT_LISTS maps a font slot to a font list.
 *
 * Before 2026-12-14 FontTypographyBuilder and apex_performance's
 * FontMetricOverridesBuilder each kept a copy of the slot-to-category map
 * ("kept in step"), and FontAttacher held two more. A body font in the
 * heading slot needs every consumer to search the same lists, so a copy that
 * falls out of step silently drops that font's spacing or metric fallback.
 * This test scans every PHP class under the APEX project's src/ folders and
 * allows exactly one file to pair a slot with a CATEGORY_* constant: the
 * interface that owns SLOT_LISTS.
 *
 * The scanner is proved on planted snippets first, because an empty result
 * and a broken pattern look the same.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
#[CoversClass(FontDataProvider::class)]
final class FontSlotListDriftTest extends TestCase {

  use SourceTreeWalkerTrait;

  /**
   * A slot key mapped to a CATEGORY_* constant.
   *
   * The key is a quoted slot name, 'category', or a SLOT_* constant; the
   * constant is the value itself or the first item of an array value.
   */
  private const MAP_PATTERN = "/(?:'(?:global|heading|site[-_]name|title|page[-_]title|special|category)'"
    . '|(?:self|static|FontDataProviderInterface)::SLOT_[A-Z_]+)'
    . '\s*=>\s*\[?\s*(?:self|static|\\\\?(?:[A-Za-z_]+\\\\)*FontDataProviderInterface)::CATEGORY_[A-Z_]+/';

  /**
   * Fewer PHP files than this means the scan read the wrong directory.
   */
  private const MIN_SCANNED = 50;

  /**
   * The owner of the map, relative to the APEX project root.
   */
  private const OWNER = 'modules/apex_font/src/Service/Font/FontDataProviderInterface.php';

  /**
   * The scanner flags every planted map shape and passes the allowed ones.
   */
  public function testScannerFlagsPlantedMaps(): void {
    $flagged = [
      "'heading' => FontDataProviderInterface::CATEGORY_HEADING,",
      "'site_name' => FontDataProviderInterface::CATEGORY_SITE_NAME,",
      "'category' => FontDataProviderInterface::CATEGORY_GLOBAL,",
      "'title' => [\n      FontDataProviderInterface::CATEGORY_PAGE_TITLE,\n      'font__title_preload_on',",
      "self::SLOT_HEADING => [self::CATEGORY_HEADING, self::CATEGORY_GLOBAL],",
      "FontDataProviderInterface::SLOT_SPECIAL => \\Drupal\\apex_font\\Service\\Font\\FontDataProviderInterface::CATEGORY_SPECIAL,",
    ];
    foreach ($flagged as $snippet) {
      $this->assertMatchesRegularExpression(self::MAP_PATTERN, $snippet, 'The scanner missed a slot-to-category map: ' . $snippet);
    }

    $allowed = [
      // Category to library prefix: keyed by category, not by slot.
      "FontDataProviderInterface::CATEGORY_GLOBAL => 'global',",
      // Category to "load locally" setting.
      "FontDataProviderInterface::CATEGORY_HEADING => (bool) \$this->getThemeSetting('x'),",
      // A plain list of categories.
      "[FontDataProviderInterface::CATEGORY_GLOBAL, FontDataProviderInterface::CATEGORY_HEADING]",
      // The derived slot category, read from the one map.
      "'category' => FontDataProvider::slotCategory(FontDataProviderInterface::SLOT_HEADING),",
      // A slot keyed to something that is not a category.
      "FontDataProviderInterface::SLOT_GLOBAL => '--apex-font-body-spacing',",
    ];
    foreach ($allowed as $snippet) {
      $this->assertDoesNotMatchRegularExpression(self::MAP_PATTERN, $snippet, 'The scanner flagged an allowed shape: ' . $snippet);
    }
  }

  /**
   * No class except the owner holds a slot-to-category map.
   */
  public function testOnlyTheOwnerMapsSlotsToLists(): void {
    // tests/src/Unit -> apex_font -> modules -> the APEX project root.
    $root = dirname(__DIR__, 5);
    $scanned = 0;
    $holders = [];

    $iterator = self::sourceTreeWalker($root);
    foreach ($iterator as $file) {
      if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
        continue;
      }
      $relative = substr($file->getPathname(), strlen($root) + 1);
      if (!str_contains('/' . $relative, '/src/')
        || str_contains($relative, 'node_modules/')
        || str_contains($relative, 'vendor/')
        || str_contains($relative, '/tests/')) {
        continue;
      }
      $scanned++;
      if (preg_match(self::MAP_PATTERN, (string) file_get_contents($file->getPathname())) === 1) {
        $holders[] = $relative;
      }
    }

    $this->assertGreaterThanOrEqual(self::MIN_SCANNED, $scanned, sprintf(
      'Only %d PHP files were scanned under %s; the scan is reading the wrong '
      . 'place, so a clean result would mean nothing.',
      $scanned,
      $root,
    ));
    sort($holders);
    $this->assertSame([self::OWNER], $holders, 'Only '
      . 'FontDataProviderInterface::SLOT_LISTS may map a font slot to a font '
      . 'list. Read the slot through FontDataProviderInterface::resolveSlotFont(), '
      . 'getSlotFonts() or FontDataProvider::slotCategory() instead of copying '
      . 'the map. The owner must also be found, or the scanner is blind.');
  }

  /**
   * The map says what the owner asked for.
   *
   * Headings read the heading list, then the body list; the page title reads
   * the site-name list; every other slot reads its own list.
   */
  public function testSlotListsHoldTheAgreedOrder(): void {
    $this->assertSame([
      FontDataProviderInterface::SLOT_GLOBAL => [FontDataProviderInterface::CATEGORY_GLOBAL],
      FontDataProviderInterface::SLOT_HEADING => [
        FontDataProviderInterface::CATEGORY_HEADING,
        FontDataProviderInterface::CATEGORY_GLOBAL,
      ],
      FontDataProviderInterface::SLOT_SITE_NAME => [FontDataProviderInterface::CATEGORY_SITE_NAME],
      FontDataProviderInterface::SLOT_TITLE => [FontDataProviderInterface::CATEGORY_PAGE_TITLE],
      FontDataProviderInterface::SLOT_SPECIAL => [FontDataProviderInterface::CATEGORY_SPECIAL],
    ], FontDataProviderInterface::SLOT_LISTS);
  }

  /**
   * The lookup resolves shipped fonts through the slot's lists.
   */
  public function testResolveSlotFontReadsTheShippedLists(): void {
    $provider = new FontDataProvider(new NullLogger());

    // A heading font in the heading slot: its own list.
    $heading = $provider->resolveSlotFont('abril-fatface', FontDataProviderInterface::SLOT_HEADING);
    $this->assertSame(FontDataProviderInterface::CATEGORY_HEADING, $heading['category'] ?? NULL);

    // A body font in the heading slot: the body list.
    $body = $provider->resolveSlotFont('abel', FontDataProviderInterface::SLOT_HEADING);
    $this->assertSame(FontDataProviderInterface::CATEGORY_GLOBAL, $body['category'] ?? NULL);
    $this->assertSame(
      $provider->getFontDefinition('abel', FontDataProviderInterface::CATEGORY_GLOBAL),
      $body['definition'] ?? NULL,
    );

    // A site-name font in the title slot: the page-title category, which
    // reads the site-name definitions.
    $title = $provider->resolveSlotFont('acme', FontDataProviderInterface::SLOT_TITLE);
    $this->assertSame(FontDataProviderInterface::CATEGORY_PAGE_TITLE, $title['category'] ?? NULL);
    $this->assertSame(
      $provider->getFontDefinition('acme', FontDataProviderInterface::CATEGORY_SITE_NAME),
      $title['definition'] ?? NULL,
    );

    // A heading font is not a body font: the body slot never falls back.
    $this->assertNull($provider->resolveSlotFont('abril-fatface', FontDataProviderInterface::SLOT_GLOBAL));
    $this->assertNull($provider->resolveSlotFont('no-such-font', FontDataProviderInterface::SLOT_HEADING));

    $this->assertSame(
      [FontDataProviderInterface::CATEGORY_HEADING, FontDataProviderInterface::CATEGORY_GLOBAL],
      array_keys($provider->getSlotFonts(FontDataProviderInterface::SLOT_HEADING)),
    );
    $this->assertSame(
      FontDataProviderInterface::CATEGORY_PAGE_TITLE,
      FontDataProvider::slotCategory(FontDataProviderInterface::SLOT_TITLE),
    );
  }

  /**
   * An unknown slot is a programming error, not an empty result.
   */
  public function testUnknownSlotThrows(): void {
    $this->expectException(\InvalidArgumentException::class);
    FontDataProvider::slotCategory('site_name');
  }

}
