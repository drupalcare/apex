<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\SchemeEngine;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex_color\Service\Color\ColorUtilityInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeStyleRulesValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests SchemeStyleRulesValidator — the APEX style rule invariants.
 *
 * The validator enforces one unified distinctness rule and rule 3:
 *
 *   - Every region on the page must have a distinct background color.
 *     The only allowed exception is `sidebar_first == sidebar_second`
 *     (rule 3 of the canonical rule set).
 *   - `content` (middle main slot) must differ from the sidebars.
 *   - Per-region internal invariants: text ≠ bg, heading ≠ bg,
 *     menu_link_bg inherits region bg or is transparent, form_bg
 *     inherits region bg or is transparent, every region declares
 *     hover colors, and link / link_hover ≠ bg.
 *
 * Mono/Duo painting is a theme-wide user toggle handled in
 * `apex-variables-regions.css`; the validator only looks at the
 * single `background` field per region.
 *
 * @group apex_schemes
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SchemeStyleRulesValidator::class)]
#[Group('apex_schemes')]
class SchemeStyleRulesValidatorTest extends TestCase {

  /**
   * The validator under test.
   */
  private SchemeStyleRulesValidator $validator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // A lenient mock reporting every pair as 21:1; contrast cases live in
    // their own tests.
    $colorUtility = $this->createMock(ColorUtilityInterface::class);
    $colorUtility->method('calculateContrastRatio')->willReturn(21.0);
    $this->validator = new SchemeStyleRulesValidator($colorUtility);
  }

  /**
   * Builds a minimum-valid region record for the validator.
   *
   * @param string $bg
   *   Background color.
   * @param string|null $menuBg
   *   Menu link background; NULL defaults to $bg.
   *
   * @return array<string, string>
   *   A field map sufficient for the rules checked here.
   */
  private function makeRegion(
    string $bg,
    ?string $menuBg = NULL,
  ): array {
    return [
      'background' => $bg,
      'text' => $bg === '#ffffff' ? '#111111' : '#f5f5f5',
      'heading' => $bg === '#ffffff' ? '#000000' : '#fcfcfc',
      'link' => '#0000ee',
      'link_hover' => '#551a8b',
      'border' => '#cccccc',
      'form_background' => $bg,
      'menu_link_text' => '#111111',
      'menu_link_text_hover' => '#000000',
      'menu_link_bg' => $menuBg ?? $bg,
      'menu_link_bg_hover' => '#dddddd',
      'button_text' => '#ffffff',
      'button_text_hover' => '#eeeeee',
      'button_bg' => '#0066cc',
      'button_bg_hover' => '#004499',
    ];
  }

  /**
   * Rule 15: a gradient hover ground warns.
   *
   * Plants a gradient where a solid belongs; the warning must name the field.
   */
  public function testGradientHoverGroundWarns(): void {
    $region = $this->makeRegion('#ffffff');
    $region['menu_link_bg_hover'] = 'linear-gradient(45deg, #fff, #ebe9e9)';

    $warnings = $this->validator->validate(['header' => $region]);

    $matched = array_filter(
      $warnings,
      static fn (string $w): bool => str_contains($w, 'menu_link_bg_hover')
        && str_contains($w, 'one solid color'),
    );
    self::assertNotSame(
      [],
      $matched,
      'A gradient hover ground must be reported.',
    );
  }

  /**
   * Rule 15 control: a solid hover ground is left alone.
   */
  public function testSolidHoverGroundDoesNotWarn(): void {
    $warnings = $this->validator->validate([
      'header' => $this->makeRegion('#ffffff'),
    ]);

    $matched = array_filter(
      $warnings,
      static fn (string $w): bool => str_contains($w, 'one solid color'),
    );
    self::assertSame(
      [],
      $matched,
      'A plain hex hover ground must not be reported.',
    );
  }

  /**
   * Rule 1+11 unified: any two regions sharing a background warns.
   */
  public function testDuplicateBackgroundWarns(): void {
    $scheme = [
      'header' => $this->makeRegion('#112e51'),
      'nav_primary' => $this->makeRegion('#112e51'),
    ];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool =>
          str_contains($w, 'share background #112e51')
          && str_contains($w, 'header')
          && str_contains($w, 'nav_primary'),
      ),
    );
  }

  /**
   * Rule 1+11 unified: cross-category collision warns.
   *
   * A `bottom_first` slot sharing the `header` shell's background is a
   * violation even though it differs from its own parent.
   */
  public function testSlotMatchingUnrelatedShellWarns(): void {
    $scheme = [
      'header' => $this->makeRegion('#112e51'),
      'bottom_container' => $this->makeRegion('#2e3843'),
      'bottom_first' => $this->makeRegion('#112e51'),
    ];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool =>
          str_contains($w, 'share background #112e51')
          && str_contains($w, 'header')
          && str_contains($w, 'bottom_first'),
      ),
    );
  }

  /**
   * Rule 1+11 unified: sibling slots sharing backgrounds warns.
   *
   * Sibling slots inside one multi-region shell must be distinct, except
   * the main sidebar pair.
   */
  public function testSiblingSlotsSharingBackgroundWarns(): void {
    $scheme = [
      'top_container' => $this->makeRegion('#222222'),
      'top_first' => $this->makeRegion('#fafafa'),
      'top_second' => $this->makeRegion('#fafafa'),
      'top_third' => $this->makeRegion('#f0f0f0'),
    ];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool =>
          str_contains($w, 'share background #fafafa')
          && str_contains($w, 'top_first')
          && str_contains($w, 'top_second'),
      ),
    );
  }

  /**
   * Rule 3 exception: sidebar_first == sidebar_second must NOT warn.
   */
  public function testSidebarPairSharingBackgroundIsAllowed(): void {
    $scheme = [
      'main_container' => $this->makeRegion('#ffffff'),
      'sidebar_first' => $this->makeRegion('#f0f0f0'),
      'sidebar_second' => $this->makeRegion('#f0f0f0'),
      'content' => $this->makeRegion('#fafafa'),
    ];

    $warnings = $this->validator->validate($scheme);

    // None of the warnings should mention sidebar_first / sidebar_second
    // sharing their background — that's the rule 3 exception.
    $shareWarnings = array_filter(
      $warnings,
      static fn (string $w): bool =>
        str_contains($w, 'share background')
        && str_contains($w, 'sidebar_first')
        && str_contains($w, 'sidebar_second'),
    );
    self::assertEmpty($shareWarnings);
  }

  /**
   * Rule 3: main shell middle must differ from L/R; L must equal R.
   */
  public function testMainColumnBalance(): void {
    // Valid layout: L == R, M differs.
    $scheme = [
      'sidebar_first' => $this->makeRegion('#f0f0f0'),
      'content' => $this->makeRegion('#ffffff'),
      'sidebar_second' => $this->makeRegion('#f0f0f0'),
    ];
    $warnings = $this->validator->validate($scheme);
    $mainWarnings = array_filter(
      $warnings,
      static fn (string $w): bool => str_contains($w, 'main shell'),
    );
    self::assertEmpty($mainWarnings, 'Valid main layout should pass.');

    // Violation 1: middle equals L/R.
    $scheme['content'] = $this->makeRegion('#f0f0f0');
    $warnings = $this->validator->validate($scheme);
    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool => str_contains($w, 'main shell middle'),
      ),
    );

    // Violation 2: left differs from right.
    $scheme['content'] = $this->makeRegion('#ffffff');
    $scheme['sidebar_second'] = $this->makeRegion('#e0e0e0');
    $warnings = $this->validator->validate($scheme);
    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool => str_contains($w, 'main shell left'),
      ),
    );
  }

  /**
   * Rule 3: main shell missing slots surface as a warning.
   */
  public function testMainColumnMissingSlotsWarn(): void {
    $scheme = [
      // Only content; sidebars absent.
      'content' => $this->makeRegion('#ffffff'),
    ];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool =>
          str_contains($w, 'missing slot')
          && str_contains($w, 'sidebar_first')
          && str_contains($w, 'sidebar_second'),
      ),
    );
  }

  /**
   * Rule 7: text must differ from background.
   */
  public function testTextEqualsBackgroundWarns(): void {
    $region = $this->makeRegion('#ffffff');
    $region['text'] = '#ffffff';
    $scheme = ['content' => $region];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool => str_contains($w, 'matching text and background'),
      ),
    );
  }

  /**
   * Rule 12: heading must differ from background.
   */
  public function testHeadingEqualsBackgroundWarns(): void {
    $region = $this->makeRegion('#ffffff');
    $region['heading'] = '#ffffff';
    $scheme = ['content' => $region];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool => str_contains($w, 'heading color'),
      ),
    );
  }

  /**
   * Rule 10: form_background must inherit region bg or be transparent.
   */
  public function testFormBackgroundMustInheritRegion(): void {
    $region = $this->makeRegion('#ffffff');
    $region['form_background'] = '#2563eb';
    $scheme = ['content' => $region];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool => str_contains($w, 'form_background'),
      ),
    );

    $region = $this->makeRegion('#ffffff');
    $region['form_background'] = 'transparent';
    $scheme = ['content' => $region];
    $warnings = $this->validator->validate($scheme);
    self::assertEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool => str_contains($w, 'form_background'),
      ),
    );
  }

  /**
   * Rule 7 (links): link color equal to background must warn.
   */
  public function testLinkEqualsBackgroundWarns(): void {
    $region = $this->makeRegion('#ffffff');
    $region['link'] = '#ffffff';
    $scheme = ['content' => $region];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool =>
          str_contains($w, 'link')
          && str_contains($w, 'matches background'),
      ),
    );
  }

  /**
   * Rule 7 (link hover): link_hover equal to background must warn.
   */
  public function testLinkHoverEqualsBackgroundWarns(): void {
    $region = $this->makeRegion('#ffffff');
    $region['link_hover'] = '#ffffff';
    $scheme = ['content' => $region];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool =>
          str_contains($w, 'link_hover')
          && str_contains($w, 'matches background'),
      ),
    );
  }

  /**
   * Rule 4: menu_link_bg must inherit region bg or be transparent.
   */
  public function testMenuLinkBgMustMatchRegionOrTransparent(): void {
    $region = $this->makeRegion('#ffffff', '#ff0000');
    $scheme = ['content' => $region];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool => str_contains($w, 'menu_link_bg'),
      ),
    );

    $region = $this->makeRegion('#ffffff', 'transparent');
    $scheme = ['content' => $region];
    $warnings = $this->validator->validate($scheme);
    self::assertEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool => str_contains($w, 'menu_link_bg'),
      ),
    );
  }

  /**
   * Rules 5, 6: missing hover colors produce warnings.
   */
  public function testMissingHoverFieldsWarn(): void {
    $region = $this->makeRegion('#ffffff');
    unset($region['link_hover']);
    $scheme = ['content' => $region];

    $warnings = $this->validator->validate($scheme);

    self::assertNotEmpty(
      array_filter(
        $warnings,
        static fn (string $w): bool => str_contains($w, 'hover color "link_hover"'),
      ),
    );
  }

  /**
   * Happy path: 32 regions, 31 distinct backgrounds, and no warnings.
   */
  public function testValidSchemeProducesNoWarnings(): void {
    // Every region gets a unique hex. sidebar_first and sidebar_second
    // share the rule 3 exception. content is distinct from both.
    $hexes = [
      'apex_page' => '#fafafa',
      'overlay_search' => '#f8f8f8',
      'overlay_login' => '#f6f6f6',
      'highlight' => '#f4f4f4',
      'header' => '#f2f2f2',
      'nav_primary' => '#f0f0f0',
      'nav_offcanvas' => '#eeeeee',
      'hero' => '#ececec',
      'top_container' => '#eaeaea',
      'messages' => '#e8e8e8',
      'title' => '#e6e6e6',
      'breadcrumb' => '#e4e4e4',
      'content_above' => '#e2e2e2',
      'main_container' => '#e0e0e0',
      'content_below' => '#dedede',
      'bottom_container' => '#dcdcdc',
      'footer_container' => '#dadada',
      'nav_footer' => '#d8d8d8',
      'copyright' => '#d6d6d6',
      'top_first' => '#d4d4d4',
      'top_second' => '#d2d2d2',
      'top_third' => '#d0d0d0',
      'sidebar_first' => '#cecece',
      // Rule 3: sidebar_second matches sidebar_first.
      'sidebar_second' => '#cecece',
      // Rule 3: content differs from sidebars.
      'content' => '#cacaca',
      'bottom_first' => '#c8c8c8',
      'bottom_second' => '#c6c6c6',
      'bottom_third' => '#c4c4c4',
      'bottom_fourth' => '#c2c2c2',
      'footer_first' => '#c0c0c0',
      'footer_second' => '#bebebe',
      'footer_third' => '#bcbcbc',
    ];

    $scheme = [];
    foreach ($hexes as $regionId => $hex) {
      $scheme[$regionId] = $this->makeRegion($hex);
    }

    $warnings = $this->validator->validate($scheme);

    self::assertSame(
      [],
      $warnings,
      'Valid scheme should produce no warnings. Got: ' . implode(' | ', $warnings),
    );
  }

}
