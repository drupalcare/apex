<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Reading text takes its font size and line height from the setting.
 *
 * The owner's rule:
 * all reading text in apex_theme, the twelve sub-themes and modules/apex
 * follows the typography setting -- fluid "auto" computes the values, "fixed"
 * uses the owner's. The setting reaches the page only through custom
 * properties (`--apex-body-line-height`, `--apex-text-*`, `--apex-hN-*`,
 * `--apex-leading-*`), so a `font-size` or `line-height` that is a bare
 * number, px, rem, vw or a `clamp()` with no `var(--apex-...)` in it is a
 * value the setting can never change. Measured before this test existed:
 * setting 1.5, `.apex-page` 1.50, a body paragraph 1.70, because
 * apex-base.css set `.apex-field--items-stacked` to 1.7.
 *
 * What is graded, in every *.css under themes/** and modules/apex/**
 * (components/** included, symlinks followed, tests/ and node_modules/
 * skipped):
 * - `font-size`, `line-height`, and the `font` shorthand's size AND its
 *   `/<line-height>` part, each graded like the longhand.
 * - Custom properties BY VALUE, not by name, wherever a font-size or line
 *   height reads them, directly or through any chain of var(): a custom
 *   property whose value is a bare number, length or a clamp() with no
 *   setting token in it is fixed, and so is every property that reads a
 *   fixed one. `--apex-<vertical>-line-height-body: 1.7`, `--apex-menu-
 *   line-height: var(--apex-leading-base)` and the per-step
 *   `--apex-leading-<step>` numbers (FluidScaleCalculator::LEADING, never
 *   derived from the setting) all bypass it exactly as a literal does.
 *   The only exceptions are the CANONICAL tokens the setting itself writes,
 *   and only where SCALE_OWNERS declares their defaults; a CANONICAL token
 *   redeclared anywhere else with a literal is graded where it is declared.
 *
 * Fails first: any var() with a literal fallback (`var(--x, 1.5)`, rule 34);
 * a var-only fallback (`var(--a, var(--b))`) is fine. Also any
 * `var(--apex-pxNN)`: those tokens are fixed rem values, not the setting.
 * And a value that names a setting token but keeps a literal term:
 * `calc(var(--apex-text-base) * 0 + 18px)`, an absolute length outside a
 * clamp() whose two bounds follow the setting, an added bare number.
 *
 * Passes: a value reading only tokens that follow the setting; the global
 * keywords; font-size in em, %, ex, ch, cap, ic or lh, and `smaller`/
 * `larger` (relative to a parent that follows the setting). A line height in
 * em or % is NOT relative in that sense -- it computes to a fixed ratio of
 * the element's own size and is inherited as a length -- so it is graded as
 * a literal.
 *
 * One narrow pass for a fixed number: a value that is EXACTLY apex_theme's
 * heading line-height formula, `calc(var(--apex-body-line-height) *
 * var(--apex-leading-<step>) / var(--apex-leading-base))`, step in
 * FluidScaleCalculator::LEADING. That is the unitless-multiplier case below
 * with the number behind a name; any other use of a leading ratio is still
 * graded fixed (positive.css (5)).
 *
 * Not seen (needs checking elsewhere): values written at runtime by PHP and
 * a custom property consumed outside these two trees.
 *
 * Exempt by rule (no roster entry needed): anything inside `@media print`
 * (paper has no setting), and admin-only stylesheets (ADMIN_PATHS).
 *
 * Everything else that is not reading text is named, one entry per
 * path + selector, in ROSTER with its reason. The brief's allow-list is the
 * only source of reasons: icons (0/1), buttons and inputs, badges, big
 * display numbers, drop caps, the normalize `html` reset, leading-none UI.
 * A second test fails when an entry no longer matches anything, so the
 * roster cannot outlive the code it excuses.
 *
 * Lives in apex (moved from apex_theme, 2026-12-10): the check reads
 * modules/apex CSS and apex_theme's token files, so it needs the monorepo
 * and skips with a reason outside it (MonorepoRootTrait).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class TypographyFollowsSettingDriftTest extends UnitTestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * Trees graded, relative to the repository root.
   */
  private const TREES = ['themes', 'modules/apex'];

  /**
   * Fewer stylesheets than this means the walk is looking in the wrong place.
   *
   * The trees held 574 on 2026-10-07 (tests/ and node_modules/ excluded).
   */
  private const MIN_FILES = 500;

  /**
   * Fewer graded declarations than this means the parser is reading nothing.
   *
   * 2026-10-07: 527 graded. The floor sits well under that, so the other
   * lanes deleting literals and vertical tokens does not trip it.
   */
  private const MIN_DECLARATIONS = 300;

  /**
   * Files that declare the defaults of the CANONICAL tokens.
   *
   * Path => reason. Only a CANONICAL token is exempt here; any other custom
   * property in these files is graded by value like everywhere else (that is
   * how `--apex-leading-lg: 1.4` counts as fixed), and a `font-size` or
   * `line-height` in them is graded like any other.
   */
  private const SCALE_OWNERS = [
    'themes/apex_theme/css/base/apex-tokens.css' => 'apex_theme owns the type scale defaults in @layer apex.tokens; the setting overrides them (CLAUDE.md rule 34).',
    'themes/apex_theme/css/base/apex-variables.css' => 'apex_theme owns the theme-wide token defaults.',
  ];

  /**
   * Tokens whose literal default in SCALE_OWNERS the setting replaces.
   *
   * Name => reason. A redeclaration elsewhere is graded as a font size for
   * the `--apex-text-*` steps and the hero multiplier, as a line height for
   * the rest (canonicalKind()). A token belongs here only when the setting
   * WRITES it (or it is an identity multiplier another owner writes); a
   * number the setting never writes (`--apex-leading-lg`,
   * `--apex-leading-none`, `--apex-pxNN`) does not, however canonical its
   * file.
   */
  private const CANONICAL = [
    '--apex-text-2xs' => 'Type scale step: ApexTokenHooks writes it from FluidScaleCalculator::buildTypeScale() in auto; TypographyInlineCssBuilder writes it (TEXT_STEPS) in fixed.',
    '--apex-text-xs' => 'Type scale step: written by the setting in auto and fixed, as --apex-text-2xs.',
    '--apex-text-base' => 'The body size: the setting writes it on body and .apex-page (ApexTokenHooks BODY_TOKENS, TypographyInlineCssBuilder).',
    '--apex-text-lg' => 'Type scale step: written by the setting in auto and fixed, as --apex-text-2xs.',
    '--apex-text-xl' => 'Heading scale step: ApexTokenHooks writes it from buildTypeScale(); --apex-h4..h6-font-size map to the steps.',
    '--apex-text-2xl' => 'Heading scale step, as --apex-text-xl.',
    '--apex-text-3xl' => 'Heading scale step, as --apex-text-xl.',
    '--apex-text-4xl' => 'Heading scale step, as --apex-text-xl.',
    '--apex-body-line-height' => 'The setting\'s line height: written on body and .apex-page in auto and fixed; the default reads --apex-leading-base.',
    '--apex-font-lh-adjust' => 'Identity multiplier (1) apex_font replaces with the chosen font\'s x-height factor; scales the setting, never replaces it.',
    '--apex-hero-title-scale' => 'Multiplier of --apex-h1-font-size for hero titles (brief Amendment 1, Q2); verticals must not set their own.',
  ];

  /**
   * Admin-only stylesheets, as regular expressions on the relative path.
   *
   * Pattern => reason. Admin pages render in Gin/Claro, not the front-end
   * typography setting (brief: "admin-only CSS" is out of scope).
   */
  private const ADMIN_PATHS = [
    '#/css/admin/#' => 'Every module\'s css/admin/ directory is attached only to admin forms and routes.',
    '#/admin[^/]*\.css$#' => 'Stylesheets named admin-*.css are admin-form chrome (e.g. modules/apex/css/admin-color-picker.css).',
    '#/[^/]*-admin\.css$#' => 'Stylesheets named *-admin.css are menu-admin chrome (apex_menu_badge, apex_menu_icon).',
    '#^modules/apex/modules/apex_blueprint/#' => 'apex_blueprint is a permission-gated diagnostic page of the theme\'s regions, not reading content.',
    '#^modules/apex/modules/apex_schemes/components/picker/#' => 'The scheme picker SDC renders only inside the theme-settings form.',
    '#^modules/apex/modules/apex_menu/css/debug/apex-debug\.css$#' => 'Developer-only debug overlay: library apex_menu/debug (apex_menu.libraries.yml:250-253) is attached only when the block\'s menu__debug_enabled_on is set (ApexMenuBlock.php:1252-1254).',
    '#^modules/apex/modules/apex_color_editor/#' => 'The live color editor panel and its toggle render only for "administer themes" (ApexColorEditorHooks.php:213).',
  ];

  /**
   * Roster reasons -- the brief's allow-list, one constant per class.
   */
  private const ICON = 'Icon: font-size/line-height 0 or 1 sizes a glyph, not reading text.';
  private const CONTROL = 'Button or input: control sizing stays fixed (brief allow-list).';
  private const BADGE = 'Badge: a short pill label, not reading text (brief allow-list).';
  private const DISPLAY = 'Big display number: stays fixed (brief Q3 decision).';
  private const DROP_CAP = 'Drop cap: ::first-letter stays fixed (brief allow-list).';
  private const RESET = 'Normalize reset: shadowed by the setting on body / the parent line box.';
  private const LEADING_NONE = 'Leading-none UI: a one-line glyph or wordmark, line-height 1.';

  /**
   * Reading-text exceptions the brief allows, path + selector => reason.
   *
   * The selector is the rule's prelude with whitespace collapsed to single
   * spaces, exactly as the failure message prints it. Built for the TARGET
   * state of the 2026-10-07 plan: everything not listed here is reading text
   * and must follow the setting.
   *
   * @var array<string, array<string, string>>
   */
  private const ROSTER = [
    'modules/apex/modules/apex_comment/css/apex-comments.css' => [
      '.apex-comment__permalink a' => self::ICON,
      '.apex-page .apex-comment-new' => self::BADGE,
      'button.apex-comment__replies-toggle' => self::CONTROL,
    ],
    'modules/apex/modules/apex_font/assets/font-awesome-7.0.1.css' => [
      '.fa,.fa-brands,.fa-classic,.fa-regular,.fa-solid,.fab,.far,.fas' => self::ICON,
      '.fa-2xs' => self::ICON,
      '.fa-xs' => self::ICON,
      '.fa-sm' => self::ICON,
      '.fa-lg' => self::ICON,
      '.fa-xl' => self::ICON,
      '.fa-2xl' => self::ICON,
      '.fa-stack' => self::ICON,
    ],
    'modules/apex/modules/apex_font/assets/material-symbols-outlined.css' => [
      '.material-symbols-outlined' => self::ICON,
    ],
    'modules/apex/modules/apex_font/assets/material-symbols-rounded.css' => [
      '.material-symbols-rounded' => self::ICON,
    ],
    'modules/apex/modules/apex_font/assets/material-symbols-sharp.css' => [
      '.material-symbols-sharp' => self::ICON,
    ],
    'modules/apex/modules/apex_layout/css/components/apex-sidebar-collapse.css' => [
      '.apex-page .apex-sidebar__toggle' => self::CONTROL,
    ],
    'modules/apex/modules/apex_menu/css/components/apex-menu-first-image.css' => [
      '.apex-menu__first-image-link' => self::ICON,
      '.apex-menu__first-image-icon' => self::ICON,
    ],
    'modules/apex/modules/apex_menu_badge/components/badge/badge.css' => [
      '.apex-menu__badge' => self::BADGE,
      '.apex-menu__badge[style*="--apex-menu-badge-font-size"]' => self::BADGE,
    ],
    'modules/apex/modules/apex_menu_icon/components/icon/icon.css' => [
      '.apex-menu__icon' => self::ICON,
    ],
    'modules/apex/modules/apex_overlay_login/css/overlay-login.css' => [
      '.apex-overlay-login__panel input[type="text"], .apex-overlay-login__panel input[type="password"], .apex-overlay-login__panel input[type="email"]' => self::CONTROL,
      '.apex-overlay-login__panel form button' => self::CONTROL,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-alert/pb-sl-alert--bulletin.css' => [
      '.paragraphs-bundles.pb-alert.pb-sl-alert.pb-sl-alert--bulletin > .pb-ui-inner > .pb-alert__content > .pb-alert__state-label' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-alert/pb-sl-alert--console.css' => [
      '.paragraphs-bundles.pb-alert.pb-sl-alert.pb-sl-alert--console .pb-alert__countdown :is(.pb-digits, [data-pb-countdown-label])' => self::DISPLAY,
      '.paragraphs-bundles.pb-alert.pb-sl-alert.pb-sl-alert--console > .pb-ui-inner > .pb-alert__content > .pb-alert__state-label' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-cards/pb-sl-cards--spine.css' => [
      '.paragraphs-bundles.pb-sl-cards.pb-sl-cards--spine .pb-col-middle .field--name-pb-content-body p' => self::BADGE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-carousel-3d/pb-sl-carousel-3d--orbit.css' => [
      '.paragraphs-bundles.pb-sl.pb-sl-carousel-3d--orbit .pb-3d-carousel__options-inner .pb-slideshow__number:not(.visually-hidden)' => self::DISPLAY,
      '.paragraphs-bundles.pb-sl.pb-sl-carousel-3d--orbit .pb-3d-carousel__slide .pb-hero__text-inner .pb-content__kicker' => self::BADGE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-carousel/pb-sl-carousel--column.css' => [
      '.paragraphs-bundles.pb-sl.pb-sl-carousel--column .pb-carousel__slide .field--name-pb-content-body p:has(+ h3)' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-grid/pb-sl-grid--figures.css' => [
      '.paragraphs-bundles.pb-sl-grid--figures .pb-grid__wrapper .pb-content__title' => self::DISPLAY,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-grid/pb-sl-grid--icon-cards.css' => [
      '.pb-icon__header .icon-wrapper' => self::ICON,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-grid/pb-sl-grid--rows.css' => [
      '.pb-grid__wrapper > .paragraph::after' => self::DISPLAY,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-grid/pb-sl-grid--stats.css' => [
      '.paragraphs-bundles.pb-sl-grid--stats .pb-icon .pb-content__title' => self::DISPLAY,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-hero/pb-sl-hero--dock.css' => [
      '.paragraphs-bundles.pb-sl-hero--dock .pb-hero__text-inner .pb-ui-link .field--name-pb-content-body > p:nth-child(2)' => self::CONTROL,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-listing/pb-sl-listing--depth.css' => [
      '.views-field-apex-published-date' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-modal/pb-sl-modal--guide.css' => [
      '.paragraphs-bundles.pb-sl.pb-sl-modal--guide .pb-simple__inner li::before' => self::BADGE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-modal/pb-sl-modal--letter.css' => [
      '.paragraphs-bundles.pb-sl.pb-sl-modal--letter::before' => self::LEADING_NONE,
      '.paragraphs-bundles.pb-sl.pb-sl-modal--letter .pb-modal__button .pb-ui-btn' => self::CONTROL,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-modal/pb-sl-modal--planes.css' => [
      '.paragraphs-bundles.pb-sl.pb-sl-modal--planes .pb-simple__inner li::before' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-overlay/pb-sl-overlay--plate.css' => [
      '.pb-sl-overlay.pb-sl-overlay--plate .paragraphs-bundles.pb-image-overlay .pb-overlay__title::before' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-parallax/pb-sl-parallax--depth.css' => [
      '.pb-sl-parallax--depth .pb-parallax__text > .pb-content__full > .field--name-pb-content-body::before' => self::DISPLAY,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-parallax/pb-sl-parallax--essay.css' => [
      '.pb-sl-parallax--essay blockquote::before' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-slideshow/pb-sl-slideshow--index.css' => [
      '.paragraphs-bundles.pb-sl.pb-sl-slideshow--index .pb-slideshow__slide-inner p:has(+ h3)' => self::LEADING_NONE,
      '.paragraphs-bundles.pb-sl.pb-sl-slideshow--index .pb-ui-inner .pb-slideshow__stage > .pb-slideshow__nav.pb-slideshow__number[class*="nav--"] > .pb-slideshow__nav-btn' => self::DISPLAY,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-slideshow/pb-sl-slideshow--progress.css' => [
      '.paragraphs-bundles.pb-sl.pb-sl-slideshow--progress .pb-ui-inner .pb-slideshow__stage > .pb-slideshow__nav.pb-slideshow__number[class*="nav--dot"] > .pb-slideshow__nav-btn' => self::CONTROL,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-tabs/pb-sl-tabs--index.css' => [
      '.paragraphs-bundles.pb-sl.pb-sl-tabs--index .pb-tabs__tab::before' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-tabs/pb-sl-tabs--signal.css' => [
      '.paragraphs-bundles.pb-sl.pb-sl-tabs--signal .pb-simple__inner li::before' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-three-col/pb-sl-three-col--frontpage.css' => [
      '.paragraphs-bundles.pb-sl-three-col--frontpage .pb-col-left ol li::before' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-two-col/pb-sl-two-col--broadsheet.css' => [
      '.paragraphs-bundles.pb-sl-two-col.pb-sl-two-col--broadsheet .pb-col-left .pb-simple__inner .field--name-pb-content-body > p:first-child' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/patterns/pb-sl-two-col/pb-sl-two-col--kinetic.css' => [
      '.paragraphs-bundles.pb-sl-two-col--kinetic .pb-col-right .field--name-pb-content-body > p strong' => self::DISPLAY,
    ],
    'modules/apex/modules/apex_patterns/css/pb-sl-base.css' => [
      '.icon-wrapper :is(span, .apex-icon)' => self::ICON,
      '.paragraphs-bundles.pb-sl.pb-sl.pb-sl :is(.pb-nav__prev, .pb-nav__next, .pb-nav__play, .pb-nav__pause, .pb-carousel__play-pause)' => self::CONTROL,
    ],
    'modules/apex/modules/apex_patterns/css/pb-sl-carousel-3d.t5.css' => [
      '.paragraphs-bundles.pb-sl.pb-sl-carousel-3d > .pb-content__kicker' => self::LEADING_NONE,
    ],
    'modules/apex/modules/apex_patterns/css/pb-sl-grid.css' => [
      '.paragraphs-bundles.pb-sl-grid--tasks .pb-icon__header .icon-wrapper, .paragraphs-bundles.pb-sl-grid--stats .pb-icon__header .icon-wrapper' => self::ICON,
    ],
    'modules/apex/modules/apex_patterns/css/pb-sl-modal.css' => [
      '.paragraphs-bundles.pb-sl-modal .pb-modal__header .control-btn' => self::CONTROL,
    ],
    'modules/apex/modules/apex_share/components/bar/bar.css' => [
      '.apex-share__qr-close' => self::CONTROL,
    ],
    'themes/apex_theme/css/base/apex-base.css' => [
      '.apex-page sub, .apex-page sup' => self::RESET,
      '.apex-icon' => self::ICON,
      '.apex-page button:not(nav button, :where(.control-btn)), .apex-page .button:not(nav .button, :where(.control-btn)), .apex-page input[type="button"]:not(nav input[type="button"], :where(.control-btn)), .apex-page input[type="reset"]:not(nav input[type="reset"], :where(.control-btn)), .apex-page input[type="submit"]:not(nav input[type="submit"], :where(.control-btn)), .apex-page .form-actions a:not(.button)' => self::CONTROL,
    ],
    'themes/apex_theme/css/base/apex-normalize.css' => [
      'html' => self::RESET,
    ],
    'themes/apex_theme/css/base/apex-svg-toggle.css' => [
      '.apex-svg-button__wrapper button' => self::CONTROL,
    ],
    'themes/apex_theme/css/components/core-dialog.css' => [
      '.ui-dialog.ui-widget .ui-dialog-titlebar-close' => self::ICON,
      '.ui-dialog.ui-widget .ui-dialog-titlebar-close::before' => self::ICON,
    ],
    'themes/apex_theme/css/components/breadcrumb.css' => [
      '.apex-breadcrumb__sep' => self::LEADING_NONE,
    ],
  ];

  /**
   * Parsed declarations per absolute path, so the walk parses each file once.
   *
   * @var array<string, list<array{line: int, property: string, value: string, selector: string, atRules: list<string>}>>
   */
  private static array $parsed = [];

  /**
   * The tree's fixed custom properties, built once per process.
   *
   * @var array{size: array<string, string>, lh: array<string, string>}|null
   */
  private static ?array $treeFixed = NULL;

  /**
   * No reading-text rule hard-codes a font size or line height.
   */
  public function testReadingTextFollowsTheSetting(): void {
    $files = $this->sourceFiles();
    $this->assertGreaterThanOrEqual(self::MIN_FILES, count($files), sprintf(
      'Found %d stylesheets under %s; the trees hold well over %d. A smaller '
      . 'number means the walk is broken, not that the CSS went away.',
      count($files),
      implode(' and ', self::TREES),
      self::MIN_FILES,
    ));

    $fixed = $this->treeFixed();
    $graded = 0;
    $bad = [];
    foreach ($files as $file) {
      $relative = $this->relative($file);
      foreach ($this->violations($relative, $this->parse($file), $fixed, $graded) as $hit) {
        $bad[] = $hit['message'];
      }
    }

    $this->assertGreaterThanOrEqual(self::MIN_DECLARATIONS, $graded, sprintf(
      'Graded %d font-size/line-height declarations; expected at least %d. '
      . 'A smaller number means the parser is reading nothing.',
      $graded,
      self::MIN_DECLARATIONS,
    ));

    $this->assertSame([], $bad, sprintf(
      "%d reading-text declaration(s) hard-code a font size or line height, "
      . "so the typography setting can never change them. Use the setting's "
      . "tokens (--apex-body-line-height, --apex-leading-tight/snug/normal/"
      . "relaxed, --apex-text-*, --apex-hN-font-size), or -- only for the "
      . "brief's allow-list -- add a ROSTER entry with its reason.\n  %s",
      count($bad),
      implode("\n  ", $bad),
    ));
  }

  /**
   * The value grading sees through custom properties, in the real tree.
   *
   * Control for the by-value rule: the per-step leading tokens are fixed
   * numbers the setting never writes (FluidScaleCalculator::LEADING), so
   * they must be in the fixed set; the setting's own tokens and the roles
   * derived from the body line height must not be.
   */
  public function testFixedTokensAreKnownByValue(): void {
    $fixed = $this->treeFixed();
    foreach (['--apex-leading-lg', '--apex-leading-base', '--apex-leading-none', '--apex-px14'] as $name) {
      $this->assertArrayHasKey($name, $fixed['lh'], $name . ' is a fixed number, so reading it is a literal line height.');
    }
    $this->assertArrayHasKey('--apex-px14', $fixed['size'], '--apex-px14 is a fixed rem size.');
    foreach (array_keys(self::CANONICAL) as $name) {
      $this->assertArrayNotHasKey($name, $fixed['size'], $name . ' is written by the setting.');
      $this->assertArrayNotHasKey($name, $fixed['lh'], $name . ' is written by the setting.');
    }
    foreach (['--apex-leading-tight', '--apex-leading-snug', '--apex-leading-normal', '--apex-leading-relaxed'] as $name) {
      $this->assertArrayNotHasKey($name, $fixed['lh'], $name . ' derives from --apex-body-line-height.');
    }
  }

  /**
   * Every ROSTER entry still excuses at least one real declaration.
   */
  public function testRosterHasNoStaleEntries(): void {
    $stale = $this->staleEntries(self::ROSTER);
    $this->assertSame([], $stale, sprintf(
      "%d ROSTER entries no longer match a literal font-size/line-height "
      . "declaration. Delete them, so the allow-list cannot quietly cover a "
      . "rule written later under the same name.\n  %s",
      count($stale),
      implode("\n  ", $stale),
    ));
  }

  /**
   * The stale check reports an entry that matches nothing, and only that one.
   *
   * Control for the test above: a stale check that never fires would pass it.
   */
  public function testStaleCheckCatchesDeadEntry(): void {
    $roster = self::ROSTER;
    $roster['themes/apex_theme/css/base/apex-base.css']['.apex-no-such-rule'] = self::ICON;
    $roster['themes/apex_theme/css/no-such-file.css']['p'] = self::ICON;

    $this->assertSame([
      'themes/apex_theme/css/base/apex-base.css :: .apex-no-such-rule',
      'themes/apex_theme/css/no-such-file.css :: p',
    ], $this->staleEntries($roster));
  }

  /**
   * Roster entries that excuse no literal declaration in the trees.
   *
   * @param array<string, array<string, string>> $roster
   *   Path => selector => reason.
   *
   * @return list<string>
   *   One "path :: selector" per stale entry.
   */
  private function staleEntries(array $roster): array {
    $fixed = $this->treeFixed();
    $used = [];
    foreach ($this->sourceFiles() as $file) {
      $relative = $this->relative($file);
      if (!isset($roster[$relative])) {
        continue;
      }
      $graded = 0;
      foreach ($this->literals($relative, $this->parse($file), $fixed, $graded) as $hit) {
        $used[$relative][$hit['selector']] = TRUE;
      }
    }

    $stale = [];
    foreach ($roster as $path => $selectors) {
      foreach (array_keys($selectors) as $selector) {
        if (!isset($used[$path][$selector])) {
          $stale[] = $path . ' :: ' . $selector;
        }
      }
    }
    return $stale;
  }

  /**
   * The grader flags the positive fixture by file:line and passes the others.
   *
   * Without this control, a parser that matched nothing would pass the drift
   * test above for the wrong reason. Each positive line is one hole the
   * grader closes; the comment above it in positive.css names which.
   */
  public function testFixturesProveTheGrader(): void {
    $dir = dirname(__DIR__, 2) . '/fixtures/typography_follows_setting';

    $positive = $this->fixtureViolations($dir . '/positive.css');
    $this->assertSame([
      'positive.css:3 p -> line-height: 1.7',
      'positive.css:7 .intro -> font-size: clamp(1rem, 2vw, 1.25rem)',
      'positive.css:11 .body -> line-height: var(--apex-body-line-height, 1.5)',
      'positive.css:15 .meta -> font-size: var(--apex-px14) (reads fixed --apex-px14)',
      'positive.css:21 .lead -> line-height: var(--apex-fx-lead-line-height) (reads fixed --apex-fx-lead-line-height)',
      'positive.css:29 .card -> font-size: var(--apex-fx-card) (reads fixed --apex-fx-card -> --apex-fx-size)',
      'positive.css:34 .gap -> line-height: var(--apex-fx-gap) (reads fixed --apex-fx-gap)',
      'positive.css:39 .mega -> line-height: var(--apex-leading-lg) (reads fixed --apex-leading-lg)',
      'positive.css:45 .menu -> line-height: var(--apex-fx-menu-lh) (reads fixed --apex-fx-menu-lh -> --apex-leading-base)',
      'positive.css:50 .lede -> line-height: var(--apex-leading-none) (reads fixed --apex-leading-none)',
      'positive.css:55 .override -> --apex-text-base: 1.0625rem',
      'positive.css:60 .zeroed -> font-size: calc(var(--apex-text-base) * 0 + 18px)',
      'positive.css:64 .added -> line-height: calc(var(--apex-body-line-height) + 0.2)',
      'positive.css:68 .bounded -> font-size: max(var(--apex-text-xs), 15px)',
      'positive.css:73 .short -> font: 400 var(--apex-text-base)/1.7 var(--apex-font-global)',
      'positive.css:77 .short-size -> font: 700 1.125rem / var(--apex-body-line-height) sans-serif',
      'positive.css:81 .short-bare -> font: italic 18px serif',
      'positive.css:87 .ratio-alone -> line-height: calc(var(--apex-leading-4xl) / var(--apex-leading-base)) (reads fixed --apex-leading-4xl)',
      'positive.css:91 .ratio-added -> line-height: calc(var(--apex-body-line-height) + var(--apex-leading-lg)) (reads fixed --apex-leading-lg)',
      'positive.css:95 .ratio-cancelled -> line-height: calc(var(--apex-body-line-height) / var(--apex-body-line-height) * var(--apex-leading-4xl)) (reads fixed --apex-leading-4xl)',
      'positive.css:99 .ratio-in-max -> line-height: max(var(--apex-body-line-height), 1 * var(--apex-leading-base)) (reads fixed --apex-leading-base)',
    ], $positive);

    $this->assertSame([], $this->fixtureViolations($dir . '/negative.css'));
  }

  /**
   * Graded violations in one fixture, path reduced to its basename.
   *
   * The fixture's own custom properties join the tree's, so a fixture can
   * prove a chain it declares and one that reads a real token.
   *
   * @param string $path
   *   The fixture's absolute path.
   *
   * @return list<string>
   *   One "file:line selector -> property: value" per violation.
   */
  private function fixtureViolations(string $path): array {
    $this->assertFileExists($path);
    $declarations = $this->parse($path);
    $fixed = $this->fixedNames(array_merge(
      $this->treeCustomProperties(),
      $this->customProperties(basename($path), $declarations),
    ));
    $graded = 0;
    $hits = $this->violations(basename($path), $declarations, $fixed, $graded);
    $this->assertGreaterThan(0, $graded, 'The fixture was parsed.');
    return array_map(static fn (array $hit): string => $hit['message'], $hits);
  }

  /**
   * Literal declarations not exempted by rule or excused by the roster.
   *
   * @param string $relative
   *   The path relative to the repository root.
   * @param list<array{line: int, property: string, value: string, selector: string, atRules: list<string>}> $declarations
   *   The stylesheet's declarations.
   * @param array{size: array<string, string>, lh: array<string, string>} $fixed
   *   The fixed custom properties, from fixedNames().
   * @param int $graded
   *   Incremented once per graded declaration.
   *
   * @return list<array{selector: string, message: string}>
   *   The violations.
   */
  private function violations(string $relative, array $declarations, array $fixed, int &$graded): array {
    $out = [];
    foreach ($this->literals($relative, $declarations, $fixed, $graded) as $hit) {
      if (isset(self::ROSTER[$relative][$hit['selector']])) {
        continue;
      }
      $out[] = $hit;
    }
    return $out;
  }

  /**
   * Literal font-size/line-height declarations, after the rule exemptions.
   *
   * Graded: `font-size`, `line-height`, the `font` shorthand, and a
   * declaration of a CANONICAL token outside SCALE_OWNERS (an override of
   * what the setting writes). Every other custom property is graded where a
   * font-size or line-height reads it, by its value (fixedNames()).
   *
   * @param string $relative
   *   The path relative to the repository root.
   * @param list<array{line: int, property: string, value: string, selector: string, atRules: list<string>}> $declarations
   *   The stylesheet's declarations.
   * @param array{size: array<string, string>, lh: array<string, string>} $fixed
   *   The fixed custom properties, from fixedNames().
   * @param int $graded
   *   Incremented once per graded declaration.
   *
   * @return list<array{selector: string, message: string}>
   *   One entry per literal declaration outside print and admin CSS.
   */
  private function literals(string $relative, array $declarations, array $fixed, int &$graded): array {
    if ($this->isAdmin($relative)) {
      return [];
    }

    $out = [];
    foreach ($declarations as $decl) {
      $property = $decl['property'];
      if (str_starts_with($property, '--')) {
        if (!isset(self::CANONICAL[$property]) || isset(self::SCALE_OWNERS[$relative])) {
          continue;
        }
        $kinds = [$this->canonicalKind($property)];
      }
      else {
        $kinds = match ($property) {
          'font-size' => ['size'],
          'line-height' => ['lh'],
          'font' => ['font'],
          default => [],
        };
        if ($kinds === []) {
          continue;
        }
      }

      $graded++;
      if ($this->inPrint($decl['atRules'])) {
        continue;
      }
      $value = strtolower($decl['value']);
      [$kind, $reason] = $kinds[0] === 'font'
        ? $this->fontReason($value, $fixed)
        : [$kinds[0], $this->literalReason($kinds[0], $value, $fixed[$kinds[0]])];
      if ($reason === NULL) {
        continue;
      }
      $out[] = [
        'selector' => $decl['selector'],
        'message' => sprintf(
          '%s:%d %s -> %s: %s%s',
          $relative,
          $decl['line'],
          $decl['selector'],
          $property,
          $decl['value'],
          $reason === '' ? '' : ' (reads fixed ' . $this->chain($reason, $fixed[$kind]) . ')',
        ),
      ];
    }
    return $out;
  }

  /**
   * The literal part of a `font` shorthand, graded as its two longhands.
   *
   * `font: 700 1rem/1.7 sans-serif` sets a font size AND a line height; each
   * is graded exactly as the longhand would be. A system font keyword
   * (`caption`, `menu`) or a global keyword sets no size and passes.
   *
   * @param string $value
   *   The lower-cased value.
   * @param array{size: array<string, string>, lh: array<string, string>} $fixed
   *   The fixed custom properties.
   *
   * @return array{0: string, 1: string|null}
   *   The kind that failed ('size' or 'lh') and literalReason()'s result.
   */
  private function fontReason(string $value, array $fixed): array {
    if ($this->hasLiteralFallback($value)) {
      return ['size', ''];
    }
    $tokens = $this->topLevelTokens($value);
    $slash = array_search('/', $tokens, TRUE);
    $lineHeight = NULL;
    if ($slash !== FALSE) {
      $size = $tokens[$slash - 1] ?? '';
      $lineHeight = $tokens[$slash + 1] ?? '';
    }
    else {
      $size = '';
      foreach ($tokens as $token) {
        // A bare integer is the weight; the first length, function or
        // absolute-size keyword after it is the size.
        if (preg_match('/^\d+$/', $token) !== 1
          && preg_match('/^(?:\d*\.?\d+[a-z%]+|(?:var|calc|clamp|min|max)\(|(?:xx?x?-)?(?:small|large)$|medium$|smaller$|larger$)/', $token) === 1) {
          $size = $token;
          break;
        }
      }
    }
    if ($size !== '') {
      $reason = $this->literalReason('size', $size, $fixed['size']);
      if ($reason !== NULL) {
        return ['size', $reason];
      }
    }
    if ($lineHeight !== NULL) {
      return ['lh', $this->literalReason('lh', $lineHeight, $fixed['lh'])];
    }
    return ['size', NULL];
  }

  /**
   * Splits a value on top-level whitespace; a top-level `/` is its own token.
   *
   * @param string $value
   *   The value.
   *
   * @return list<string>
   *   The tokens.
   */
  private function topLevelTokens(string $value): array {
    $tokens = [];
    $current = '';
    $depth = 0;
    $length = strlen($value);
    for ($i = 0; $i < $length; $i++) {
      $char = $value[$i];
      $depth += match ($char) {
        '(' => 1,
        ')' => -1,
        default => 0,
      };
      if ($depth === 0 && ($char === ' ' || $char === '/')) {
        if ($current !== '') {
          $tokens[] = $current;
        }
        if ($char === '/') {
          $tokens[] = '/';
        }
        $current = '';
        continue;
      }
      $current .= $char;
    }
    if ($current !== '') {
      $tokens[] = $current;
    }
    return $tokens;
  }

  /**
   * Why a value is one the typography setting can never change, or NULL.
   *
   * @param string $kind
   *   Either 'size' (a font size) or 'lh' (a line height).
   * @param string $value
   *   The lower-cased value, `!important` removed.
   * @param array<string, string> $fixed
   *   Fixed custom properties of this kind, name => what makes it fixed.
   *
   * @return string|null
   *   NULL when the value follows the setting; '' when it is a literal
   *   itself; the name of the fixed custom property it reads otherwise.
   */
  private function literalReason(string $kind, string $value, array $fixed): ?string {
    if ($this->hasLiteralFallback($value)) {
      return '';
    }
    preg_match_all('/var\(\s*(--[a-z0-9_-]+)/', $value, $names);
    foreach ($names[1] as $name) {
      if (isset($fixed[$name])) {
        if ($kind === 'lh' && $this->isStepRatioOfTheSetting($value)) {
          continue;
        }
        return $name;
      }
      // `--apex-pxNN` tokens are fixed rem values (`--apex-px14` is
      // 0.875rem): a hard-coded size behind a variable name, even where the
      // walk cannot see the declaration.
      if (preg_match('/^--apex-px\d+$/', $name) === 1) {
        return $name;
      }
    }
    if (str_contains($value, 'var(--apex-')) {
      return $this->hasLiteralTerm($value) ? '' : NULL;
    }
    if (in_array($value, ['inherit', 'initial', 'unset', 'revert', 'revert-layer'], TRUE)) {
      return NULL;
    }

    // Custom-property names inside var() are not values.
    $bare = (string) preg_replace('/var\(\s*--[a-z0-9_-]+/', 'var(', $value);
    if ($kind === 'size' && in_array($bare, ['smaller', 'larger'], TRUE)) {
      return NULL;
    }

    preg_match_all('/(?<![a-z-])(\d*\.?\d+)([a-z%]*)/', $bare, $numbers, PREG_SET_ORDER);
    if ($numbers === []) {
      // No number: an absolute keyword (medium, small, normal) is literal; a
      // bare var() of another namespace (Gin's, a component's) is not graded.
      return preg_match('/^[a-z-]+$/', $bare) === 1 ? '' : NULL;
    }
    if ($kind !== 'size') {
      return '';
    }
    $relative = ['em', '%', 'ex', 'ch', 'cap', 'ic', 'lh'];
    foreach ($numbers as $number) {
      if (!in_array($number[2], $relative, TRUE)) {
        return '';
      }
    }
    return NULL;
  }

  /**
   * Whether a value is exactly apex_theme's heading line-height formula.
   *
   * The WHOLE value must be `calc(var(--apex-body-line-height) *
   * var(--apex-leading-<step>) / var(--apex-leading-base))`, with a step in
   * FluidScaleCalculator::LEADING. Anything else that reads a leading ratio
   * (alone, added, cancelled by dividing the setting by itself, hidden in a
   * max()) is graded fixed (positive.css (5)).
   *
   * @param string $value
   *   The lower-cased value.
   *
   * @return bool
   *   TRUE for the formula and nothing else.
   */
  private function isStepRatioOfTheSetting(string $value): bool {
    $steps = implode('|', array_map(
      static fn (string $step): string => preg_quote($step, '/'),
      array_keys(FluidScaleCalculatorInterface::LEADING),
    ));
    $pattern = '/^calc\(\s*var\(--apex-body-line-height\)\s*\*\s*var\(--apex-leading-(?:' . $steps
      . ')\)\s*\/\s*var\(--apex-leading-base\)\s*\)$/';
    return preg_match($pattern, trim($value)) === 1;
  }

  /**
   * Whether a value that reads the setting still carries a literal term.
   *
   * `calc(var(--apex-text-base) * 0 + 18px)` names a token and computes
   * 18px. Literal: a var() multiplied by zero; an absolute length (px, rem,
   * pt, viewport and container units) anywhere, except as the preferred
   * value of a `clamp()` whose two bounds both follow the setting; a bare
   * number added or subtracted. A unitless multiplier (`* 1.0833`) and an
   * em/% term are relative, so they pass.
   *
   * @param string $value
   *   The lower-cased value.
   *
   * @return bool
   *   TRUE when a literal term remains.
   */
  private function hasLiteralTerm(string $value): bool {
    $value = (string) preg_replace('/var\(\s*--[a-z0-9_-]+\s*\)/', 'var()', $value);
    if (preg_match('/\*\s*0*\.?0+(?![\d.])|(?<![\d.])0*\.?0+\s*\*/', $value) === 1) {
      return TRUE;
    }
    // cspell:ignore hwib whib
    $absolute = '/(?<![\w.-])\d*\.?\d+(?:px|rem|pt|pc|cm|mm|in|q|vw|vh|vi|vb|vmin|vmax|[sld]v[hwib]|cq[whib]|cqmin|cqmax)(?![\w-])/';
    $value = (string) preg_replace_callback(
      '/clamp(\((?:[^()]++|(?1))*\))/',
      function (array $m) use ($absolute): string {
        $args = $this->topLevelArgs(substr($m[1], 1, -1));
        if (count($args) === 3) {
          foreach ([$args[0], $args[2]] as $bound) {
            if (!str_contains($bound, 'var(') || preg_match($absolute, $bound) === 1) {
              return $m[0];
            }
          }
          return 'var()';
        }
        return $m[0];
      },
      $value,
    );
    return preg_match($absolute, $value) === 1
      || preg_match('/\s[+-]\s+\d*\.?\d+(?![\w%.])|(?<![\w.%-])\d*\.?\d+\s+[+-]\s/', $value) === 1;
  }

  /**
   * Splits a function's argument list on top-level commas.
   *
   * @param string $inner
   *   The text between the function's parentheses.
   *
   * @return list<string>
   *   The trimmed arguments.
   */
  private function topLevelArgs(string $inner): array {
    $args = [];
    $current = '';
    $depth = 0;
    $length = strlen($inner);
    for ($i = 0; $i < $length; $i++) {
      $char = $inner[$i];
      $depth += match ($char) {
        '(' => 1,
        ')' => -1,
        default => 0,
      };
      if ($depth === 0 && $char === ',') {
        $args[] = trim($current);
        $current = '';
        continue;
      }
      $current .= $char;
    }
    $args[] = trim($current);
    return $args;
  }

  /**
   * The chain from a fixed custom property to the literal behind it.
   *
   * @param string $name
   *   The fixed custom property a declaration reads.
   * @param array<string, string> $fixed
   *   Fixed custom properties of one kind.
   *
   * @return string
   *   "--a -> --b", ending at the property that holds the literal.
   */
  private function chain(string $name, array $fixed): string {
    $chain = [$name];
    while (($fixed[$name] ?? '') !== '' && !in_array($fixed[$name], $chain, TRUE)) {
      $name = $fixed[$name];
      $chain[] = $name;
    }
    return implode(' -> ', $chain);
  }

  /**
   * The tree's fixed custom properties.
   *
   * @return array{size: array<string, string>, lh: array<string, string>}
   *   See fixedNames().
   */
  private function treeFixed(): array {
    return self::$treeFixed ??= $this->fixedNames($this->treeCustomProperties());
  }

  /**
   * Every custom-property declaration in the graded trees.
   *
   * @return list<array{name: string, value: string}>
   *   See customProperties().
   */
  private function treeCustomProperties(): array {
    $out = [];
    foreach ($this->sourceFiles() as $file) {
      $relative = $this->relative($file);
      array_push($out, ...$this->customProperties($relative, $this->parse($file)));
    }
    return $out;
  }

  /**
   * The custom-property declarations of one stylesheet that can be fixed.
   *
   * Skipped: admin stylesheets, print-only scope, and every CANONICAL token.
   * The setting writes those, so they are never fixed; a literal
   * redeclaration outside SCALE_OWNERS is graded where it is declared
   * (literals()), not at every reader.
   *
   * @param string $relative
   *   The path relative to the repository root.
   * @param list<array{line: int, property: string, value: string, selector: string, atRules: list<string>}> $declarations
   *   The stylesheet's declarations.
   *
   * @return list<array{name: string, value: string}>
   *   Name and lower-cased value per declaration.
   */
  private function customProperties(string $relative, array $declarations): array {
    if ($this->isAdmin($relative)) {
      return [];
    }
    $out = [];
    foreach ($declarations as $decl) {
      $name = $decl['property'];
      if (!str_starts_with($name, '--')
        || $this->inPrint($decl['atRules'])
        || isset(self::CANONICAL[$name])) {
        continue;
      }
      $out[] = ['name' => $name, 'value' => strtolower($decl['value'])];
    }
    return $out;
  }

  /**
   * Custom properties whose value the setting can never change, by value.
   *
   * A custom property is fixed for a kind when ANY of its declarations is
   * literal for that kind, directly or by reading another fixed one; solved
   * to a fixed point, so chains of any length resolve. Graded by value, not
   * by name: `--apex-menu-line-height: var(--apex-leading-base)` is fixed
   * because `--apex-leading-base` is a number the setting never writes.
   *
   * @param list<array{name: string, value: string}> $declarations
   *   The custom-property declarations.
   *
   * @return array{size: array<string, string>, lh: array<string, string>}
   *   Per kind, name => '' (holds a literal) or the fixed name it reads.
   */
  private function fixedNames(array $declarations): array {
    $values = [];
    foreach ($declarations as $decl) {
      $values[$decl['name']][] = $decl['value'];
    }
    $fixed = ['size' => [], 'lh' => []];
    foreach (array_keys($fixed) as $kind) {
      do {
        $changed = FALSE;
        foreach ($values as $name => $list) {
          if (isset($fixed[$kind][$name])) {
            continue;
          }
          foreach ($list as $value) {
            $reason = $this->literalReason($kind, $value, $fixed[$kind]);
            if ($reason !== NULL) {
              $fixed[$kind][$name] = $reason;
              $changed = TRUE;
              break;
            }
          }
        }
      } while ($changed);
    }
    return $fixed;
  }

  /**
   * How a redeclared CANONICAL token is graded.
   *
   * @param string $name
   *   A CANONICAL token.
   *
   * @return string
   *   'size' for the type scale and the hero multiplier, 'lh' otherwise.
   */
  private function canonicalKind(string $name): string {
    return str_starts_with($name, '--apex-text-') || $name === '--apex-hero-title-scale' ? 'size' : 'lh';
  }

  /**
   * Whether a stylesheet is admin-only (ADMIN_PATHS).
   *
   * @param string $relative
   *   The path relative to the repository root.
   *
   * @return bool
   *   TRUE for an admin stylesheet.
   */
  private function isAdmin(string $relative): bool {
    foreach (array_keys(self::ADMIN_PATHS) as $pattern) {
      if (preg_match($pattern, $relative) === 1) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * One stylesheet's declarations, parsed once per process.
   *
   * @param string $path
   *   The absolute path.
   *
   * @return list<array{line: int, property: string, value: string, selector: string, atRules: list<string>}>
   *   See declarations().
   */
  private function parse(string $path): array {
    return self::$parsed[$path] ??= $this->declarations((string) file_get_contents($path));
  }

  /**
   * Whether any var() in the value carries a literal fallback.
   *
   * CLAUDE.md rule 34 forbids inline fallbacks such as
   * `var(--apex-body-line-height, 1.5)`: the literal restates the default the
   * token file owns, and wins wherever the token is unset. A fallback that is
   * itself only a var() (`var(--a, var(--b))`) holds no literal and passes.
   *
   * @param string $value
   *   The lower-cased value.
   *
   * @return bool
   *   TRUE when a fallback, nested vars removed, still holds a value.
   */
  private function hasLiteralFallback(string $value): bool {
    $balancedVar = '/var(\((?:[^()]++|(?1))*\))/';
    preg_match_all($balancedVar, $value, $matches);
    foreach ($matches[1] as $group) {
      $inner = substr($group, 1, -1);
      $comma = strpos($inner, ',');
      if ($comma === FALSE) {
        continue;
      }
      $fallback = substr($inner, $comma + 1);
      $own = (string) preg_replace($balancedVar, '', $fallback);
      if (preg_match('/[0-9a-z]/', $own) === 1
        || $this->hasLiteralFallback($fallback)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Whether any enclosing at-rule is a print media query.
   *
   * @param list<string> $atRules
   *   The enclosing at-rule preludes, outermost first.
   *
   * @return bool
   *   TRUE inside `@media print` (or a list naming print).
   */
  private function inPrint(array $atRules): bool {
    foreach ($atRules as $prelude) {
      if (preg_match('/^@media\b(?!.*\bnot\s+print\b).*\bprint\b/i', $prelude) === 1) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Every declaration in a stylesheet, with its selector and at-rules.
   *
   * A small brace-matching walk: comments are blanked first (newlines kept,
   * so lines stay true) and quoted strings are skipped, so a `{` inside
   * `content: "{"` does not open a block.
   *
   * @param string $css
   *   The stylesheet.
   *
   * @return list<array{line: int, property: string, value: string, selector: string, atRules: list<string>}>
   *   The declarations in source order.
   */
  private function declarations(string $css): array {
    $css = (string) preg_replace_callback(
      '#/\*.*?\*/#s',
      static fn (array $m): string => (string) preg_replace('/[^\n]/', ' ', $m[0]),
      $css,
    );

    $out = [];
    $stack = [];
    $start = 0;
    $length = strlen($css);
    for ($i = 0; $i < $length; $i++) {
      $char = $css[$i];
      if ($char === '"' || $char === "'") {
        $end = strpos($css, $char, $i + 1);
        $i = $end === FALSE ? $length : $end;
        continue;
      }
      if ($char !== '{' && $char !== '}' && $char !== ';') {
        continue;
      }
      $chunk = substr($css, $start, $i - $start);
      $line = substr_count($css, "\n", 0, $start + strlen($chunk) - strlen(ltrim($chunk))) + 1;
      if ($char === '{') {
        $stack[] = (string) preg_replace('/\s+/', ' ', trim($chunk));
      }
      elseif ($stack !== []) {
        $decl = $this->declaration($chunk, $line, $stack);
        if ($decl !== NULL) {
          $out[] = $decl;
        }
        if ($char === '}') {
          array_pop($stack);
        }
      }
      $start = $i + 1;
    }
    return $out;
  }

  /**
   * One parsed declaration, or NULL when the chunk is not one.
   *
   * @param string $chunk
   *   The text between the previous delimiter and this one.
   * @param int $line
   *   The 1-based line the chunk's text starts on.
   * @param list<string> $stack
   *   The enclosing preludes, outermost first.
   *
   * @return array{line: int, property: string, value: string, selector: string, atRules: list<string>}|null
   *   The declaration.
   */
  private function declaration(string $chunk, int $line, array $stack): ?array {
    if (preg_match('/^\s*(--[A-Za-z0-9_-]+|[A-Za-z-]+)\s*:(.*)$/s', $chunk, $m) !== 1) {
      return NULL;
    }
    $selector = '';
    $atRules = [];
    foreach ($stack as $prelude) {
      if (str_starts_with($prelude, '@')) {
        $atRules[] = $prelude;
      }
      else {
        $selector = $prelude;
      }
    }
    $value = trim((string) preg_replace('/\s+/', ' ', $m[2]));
    $value = trim((string) preg_replace('/!\s*important$/i', '', $value));
    return [
      'line' => $line,
      'property' => str_starts_with($m[1], '--') ? $m[1] : strtolower($m[1]),
      'value' => $value,
      'selector' => $selector,
      'atRules' => $atRules,
    ];
  }

  /**
   * Every stylesheet in the graded trees, symlinks followed.
   *
   * @return list<string>
   *   Absolute paths, sorted.
   */
  private function sourceFiles(): array {
    $found = [];
    foreach (self::TREES as $tree) {
      $dir = self::requireMonorepoRoot() . '/' . $tree;
      if (!is_dir($dir)) {
        continue;
      }
      $iterator = self::sourceTreeWalker($dir);
      foreach ($iterator as $file) {
        if (!$file instanceof \SplFileInfo || !$file->isFile()) {
          continue;
        }
        $path = $file->getPathname();
        if (str_ends_with($path, '.css')
          && !str_contains($path, '/tests/')
          && !str_contains($path, '/node_modules/')) {
          $found[] = $path;
        }
      }
    }
    sort($found);
    return $found;
  }

  /**
   * A path relative to the repository root.
   *
   * @param string $file
   *   The absolute path.
   *
   * @return string
   *   The relative path.
   */
  private function relative(string $file): string {
    return str_replace(self::requireMonorepoRoot() . '/', '', $file);
  }

}
