<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_responsive_image\Functional;

use Drupal\file\Entity\File;
use Drupal\node\NodeInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\image\Kernel\ImageFieldCreationTrait;
use Drupal\Tests\TestFileCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The formatter's rendered output: the module's one user-visible product.
 *
 * The module produces three attributes on an img element, observable only in
 * rendered markup:
 *
 *   1. srcset: built from the mode's mappings. loadImageStyles() silently
 *      skips a style it cannot load, so counting candidates against mappings
 *      is the only place a missing style shows.
 *   2. sizes: the layout pipeline's only output, and the formatter its only
 *      caller. The Unit tests cover the arithmetic, not the attribute arriving
 *      on the element.
 *   3. fetchpriority / loading: the formatter does not pick an LCP candidate
 *      (see testNoImageIsPromotedToLcpCandidateByThisFormatter()).
 *
 * The sizes assertion checks shape, not value: the exact string depends on the
 * resolved site width, the grid and several width__* settings, and pinning it
 * would restate SlotWidthCalculatorTest. It asserts a valid sizes attribute
 * with rem media conditions and an unconditional default last.
 *
 * This runs on stark: the module reads width__* theme settings but stores
 * none, and the formatter is not gated on an APEX theme, so it must degrade to
 * a correct srcset/sizes with the settings absent.
 *
 * The formatter needs `field.formatter.settings.apex_responsive_image` in the
 * config schema; without it any view display selecting the formatter becomes
 * untyped config (SchemaIncompleteException).
 *
 * The LCP guess is deleted because the static flag's element went into the
 * render cache (contexts theme and route only), and render order is not
 * document order; apex_performance owns LCP promotion, per image style.
 *
 * `block` is a transitive dependency (apex_layout -> apex_theme_settings,
 * which declares drupal:block), so the module's info.yml need not name it.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_responsive_image')]
#[RunTestsInSeparateProcesses]
final class ResponsiveImageFormatterRenderTest extends BrowserTestBase {

  use ImageFieldCreationTrait;
  use TestFileCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['node', 'apex_responsive_image', 'block'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The shipped mode this test renders through.
   */
  private const MODE = 'apex_card';

  /**
   * The image field added to the test content type.
   */
  private const FIELD = 'field_apex_image';

  /**
   * The node carrying two images, so the LCP rule has something to order.
   *
   * @var \Drupal\node\NodeInterface|null
   */
  private ?NodeInterface $node = NULL;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);

    // Cardinality 2: one image cannot show that only the first is the LCP
    // candidate, and that is the point of the static flag.
    $this->createImageField(self::FIELD, 'node', 'page', ['cardinality' => 2]);

    $this->container->get('entity_display.repository')
      ->getViewDisplay('node', 'page')
      ->setComponent(self::FIELD, [
        'type' => 'apex_responsive_image',
        'settings' => [
          'apex_responsive_image_mode' => self::MODE,
          'image_link' => '',
        ],
      ])
      ->save();

    $this->node = $this->drupalCreateNode([
      'type' => 'page',
      self::FIELD => [
        ['target_id' => $this->saveTestImage(0)->id(), 'alt' => 'First'],
        ['target_id' => $this->saveTestImage(1)->id(), 'alt' => 'Second'],
      ],
    ]);

    $this->drupalLogin($this->drupalCreateUser(['access content']));
  }

  /**
   * A picture narrower than the widest style lists each width once.
   *
   * The Screenshot styles do not upscale, so every style wider than the
   * source returns the source width. The test images are far narrower than
   * 480px, so all six styles answer the same width.
   */
  public function testANarrowPictureListsEachWidthOnce(): void {
    $this->container->get('entity_display.repository')
      ->getViewDisplay('node', 'page')
      ->setComponent(self::FIELD, [
        'type' => 'apex_responsive_image',
        'settings' => [
          'apex_responsive_image_mode' => 'apex_shot',
          'image_link' => '',
        ],
      ])
      ->save();

    $this->drupalGet($this->node->toUrl());
    $images = $this->xpath('//img[@srcset]');
    $this->assertNotEmpty($images, 'No image with a srcset rendered through the Screenshot mode.');

    $widths = [];
    foreach (explode(', ', (string) $images[0]->getAttribute('srcset')) as $candidate) {
      $widths[] = (int) preg_replace('/^.* (\d+)w$/', '$1', $candidate);
    }
    $this->assertSame(
      array_values(array_unique($widths)),
      $widths,
      'The srcset repeats a width, which the HTML standard does not allow.',
    );
  }

  /**
   * The rendered img carries a srcset built from the mode's mappings.
   *
   * The claim is the mapping-to-candidate correspondence, not the pixel
   * arithmetic: every style the mode names appears once and descriptors
   * ascend. This catches a mapping whose style did not install, which the
   * formatter drops silently. src is asserted separately because the fallback
   * style is a different setting.
   */
  public function testTheSrcsetHasOneCandidatePerMapping(): void {
    $this->drupalGet('node/' . $this->node->id());
    $this->assertSession()->statusCodeEquals(200);

    $images = $this->xpath('//img[@srcset]');
    $this->assertCount(2, $images, 'Both image field values did not render.');

    /** @var \Drupal\apex_responsive_image\Entity\ApexResponsiveImageModeInterface $mode */
    $mode = $this->container->get('entity_type.manager')
      ->getStorage('apex_responsive_image_mode')
      ->load(self::MODE);
    $mappings = $mode->getMappings();
    $this->assertNotEmpty($mappings);

    $srcset = (string) $images[0]->getAttribute('srcset');
    $candidates = explode(', ', $srcset);
    $this->assertCount(
      count($mappings),
      $candidates,
      'The srcset has a different number of sources than the mode has mappings.',
    );

    // Position is counted, not taken from the array key (no key for the
    // recursive domain guard sniff).
    $widths = [];
    $index = 0;
    foreach ($mappings as $mapping) {
      $candidate = $candidates[$index];
      $this->assertStringContainsString(
        '/' . $mapping['image_style'] . '/',
        $candidate,
        sprintf(
          'Source %d was not built from image style %s.',
          $index,
          $mapping['image_style'],
        ),
      );
      $this->assertMatchesRegularExpression(
        '/ (\d+)w$/',
        $candidate,
        'A srcset source has no width descriptor.',
      );
      $widths[] = (int) preg_replace('/^.* (\d+)w$/', '$1', $candidate);
      $index++;
    }

    $sorted = $widths;
    sort($sorted);
    $this->assertSame($sorted, $widths, 'The srcset widths do not ascend.');
    $this->assertSame(
      $widths,
      array_values(array_unique($widths)),
      'The srcset repeats a width, so a source can never be chosen.',
    );

    $this->assertStringContainsString(
      '/' . $mode->getFallbackImageStyle() . '/',
      (string) $images[0]->getAttribute('src'),
      'src is not the mode\'s fallback image style.',
    );
  }

  /**
   * The sizes attribute is present and well formed on every source-set image.
   *
   * Shape, not value (see the class docblock). The formatter sets srcset and
   * sizes together or neither.
   *
   * The regex accepts every form the builder produces: a bare width, a
   * calc(), or rem media conditions followed by an unconditional default. The
   * default must come last, or it silently wins over everything after it. The
   * leading "auto" entry is stripped here and asserted separately.
   */
  public function testEverySourceSetImageCarriesAWellFormedSizes(): void {
    $this->drupalGet('node/' . $this->node->id());

    $images = $this->xpath('//img[@srcset]');
    $this->assertCount(2, $images);

    foreach ($images as $image) {
      $sizes = (string) $image->getAttribute('sizes');
      $this->assertNotSame('', $sizes, 'An image with a srcset has no sizes.');
      $fallback = preg_replace('/^auto, /', '', $sizes, 1);
      $this->assertNotSame(
        $sizes,
        $fallback,
        sprintf('sizes does not lead with the auto entry: %s', $sizes),
      );
      $this->assertMatchesRegularExpression(
        '/^(\(min-width: [\d.]+rem\) [^,]+, )*(\d+px|100vw|calc\([^)]+\))$/',
        (string) $fallback,
        sprintf('sizes is not a valid source size list: %s', $sizes),
      );
    }
  }

  /**
   * The sizes attribute leads with auto, so the browser measures the slot.
   *
   * The formatter cannot know which region the image lands in, so the
   * computed value is written for the content region and is wrong elsewhere;
   * "auto" lets the browser measure the real slot.
   *
   * Asserted together: "auto" must come first (an entry after an
   * unconditional one is dead), and the computed value must remain as the
   * fallback for browsers without sizes="auto". loading="lazy" is asserted
   * here too because "auto" is only valid on a lazy image.
   */
  public function testTheSizesAttributeLeadsWithAutoOnALazyImage(): void {
    $this->drupalGet('node/' . $this->node->id());

    $images = $this->xpath('//img[@srcset]');
    $this->assertCount(2, $images);

    foreach ($images as $image) {
      $sizes = (string) $image->getAttribute('sizes');
      $this->assertStringStartsWith(
        'auto, ',
        $sizes,
        sprintf('The browser is not asked to measure the slot: %s', $sizes),
      );
      $this->assertNotSame(
        'auto, ',
        $sizes,
        'The computed fallback is missing, so old browsers get nothing.',
      );
      $this->assertSame(
        'lazy',
        $image->getAttribute('loading'),
        'sizes="auto" is invalid on an image that is not lazy-loaded.',
      );
    }
  }

  /**
   * This formatter never picks the LCP candidate — it has no way to know.
   *
   * Render order is not document order: core renders the main content before
   * the page's regions exist (HtmlRenderer::prepare() at :235-242, then :257),
   * so a first-rendered flag promotes the wrong image.
   *
   * Promotion is apex_performance's job, opt-in per image style
   * (ApexPerformanceHooks::preprocessImage() unsets this loading attribute).
   * Absent that, every image is lazy, as core does unaided
   * (core/lib/Drupal/Core/Theme/ImagePreprocess.php:85-86).
   *
   * Every image is asserted, not only the first, so an accidental promotion
   * of a later one is caught.
   */
  public function testNoImageIsPromotedToLcpCandidateByThisFormatter(): void {
    $this->drupalGet('node/' . $this->node->id());

    $images = $this->xpath('//img[@srcset]');
    $this->assertCount(2, $images);

    // Indexed rather than `$delta => $image`: the key is a list index, so the
    // recursive-domain-guard sniff's `is_string($key)` gate would skip every
    // iteration and assert nothing.
    $count = count($images);
    for ($delta = 0; $delta < $count; $delta++) {
      $image = $images[$delta];
      $this->assertNull(
        $image->getAttribute('fetchpriority'),
        sprintf('Image %d was guessed to be the LCP candidate.', $delta),
      );
      $this->assertSame(
        'lazy',
        $image->getAttribute('loading'),
        sprintf('Image %d is not lazy-loaded.', $delta),
      );
      $this->assertSame(
        'async',
        $image->getAttribute('decoding'),
        sprintf('Image %d is not decoded asynchronously.', $delta),
      );
    }
  }

  /**
   * A mode that is not selected renders nothing at all.
   *
   * Only a rendered page proves the field does not fall back to core's plain
   * image formatter and quietly serve the original file at full size.
   */
  public function testAFormatterWithNoModeRendersNoImage(): void {
    $this->container->get('entity_display.repository')
      ->getViewDisplay('node', 'page')
      ->setComponent(self::FIELD, [
        'type' => 'apex_responsive_image',
        'settings' => ['apex_responsive_image_mode' => '', 'image_link' => ''],
      ])
      ->save();

    $this->drupalGet('node/' . $this->node->id());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame([], $this->xpath('//img[@srcset]'));
    $this->assertSame([], $this->xpath('//img[@alt="First"]'));
  }

  /**
   * A populated sidebar changes the computed sizes; a DISABLED one does not.
   *
   * `getPopulatedRegions()` asks block storage which regions hold blocks, and
   * `ResponsiveSizesBuilder` narrows the content column accordingly. Losing
   * the `'status' => TRUE` clause would not error: a disabled sidebar block
   * would make browsers without `sizes: auto` fetch sources too small for the
   * space.
   *
   * Asserted as a difference, not a value (see the class docblock): region
   * population reaches the attribute, and a disabled block does not.
   */
  public function testOnlyEnabledSidebarBlocksNarrowTheComputedSizes(): void {
    $baseline = $this->firstSizesAttribute();
    $this->assertNotSame('', $baseline, 'No sizes attribute to compare.');

    // A DISABLED block in a sidebar must be invisible to the calculation.
    $disabled = $this->drupalPlaceBlock('system_powered_by_block', [
      'region' => 'sidebar_first',
      'id' => 'apex_ri_disabled',
    ]);
    $disabled->disable()->save();
    $this->resetAll();

    $this->assertSame(
      $baseline,
      $this->firstSizesAttribute(),
      'A DISABLED sidebar block changed the computed sizes, so '
      . "getPopulatedRegions() has lost its `'status' => TRUE` clause. The "
      . 'formatter now believes the content column is narrower than it '
      . 'renders and serves sources too small for the space -- silently.',
    );

    // Control: enabling the same block must change it, or the assertion above
    // passed only because region population never reaches the attribute.
    $disabled->enable()->save();
    $this->resetAll();

    $this->assertNotSame(
      $baseline,
      $this->firstSizesAttribute(),
      'Enabling a sidebar block did not change the computed sizes, so this '
      . 'test cannot tell populated regions apart and the assertion above '
      . 'proved nothing.',
    );
  }

  /**
   * The `sizes` of the first image carrying a srcset, `auto` stripped.
   *
   * @return string
   *   The sizes attribute, or the empty string when there is no such image.
   */
  private function firstSizesAttribute(): string {
    $this->drupalGet('node/' . $this->node->id());
    foreach ($this->getSession()->getPage()->findAll('css', 'img[srcset]') as $img) {
      $sizes = (string) $img->getAttribute('sizes');
      if ($sizes !== '') {
        return trim(preg_replace('/^auto\s*,?\s*/', '', $sizes) ?? $sizes);
      }
    }

    return '';
  }

  /**
   * Saves a numbered test image and returns its file entity.
   *
   * @param int $index
   *   Index into the core test image list.
   *
   * @return \Drupal\file\Entity\File
   *   The saved permanent file.
   */
  private function saveTestImage(int $index): File {
    $files = $this->getTestFiles('image');
    $file = File::create(['uri' => $files[$index]->uri, 'status' => 1]);
    $file->save();

    return $file;
  }

}
