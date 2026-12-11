<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Every module hook on a core template stands down under a non-APEX theme.
 *
 * A module hook runs for every theme (Gin on `/admin/*`, Claro, Olivero)
 * while a theme hook runs for one, so a module hook whose output only makes
 * sense under an APEX theme must open by asking whether one is active, or it
 * fires where its CSS, JS and templates do not exist (for example adding
 * `aria-haspopup="dialog"` to Olivero's menu links).
 *
 * The rule is not universal: a class injected into core's own
 * `menu.html.twig`, which any theme renders, needs no guard
 * (`apex_menu_badge`'s test runs under stark on purpose). Whether a hook's
 * output only means something under an APEX theme is a judgment no scan can
 * make, so this test pins the roster: every core-template hook must appear in
 * exactly one of the two lists below, and the scoped ones must be guarded. A
 * new hook belongs to neither and fails, forcing the judgment to be made and
 * recorded.
 *
 * It is a text scan. It follows one level of delegation to a private helper
 * in the same class (`ApexHooks::preprocessHtml()` guards inside the
 * `publishFeatureMap()` it calls). A guard behind a service is declared in
 * GUARDED_BY_DELEGATE and then READ, not trusted: the named service method
 * must still contain the guard, and the hook must still call it.
 *
 * Besides `preprocess*`, the page-level hooks in PAGE_LEVEL_HOOKS are
 * scanned: they reach every response under every theme, Gin's `/admin/*`
 * included.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex')]
final class CoreTemplateHooksAreThemeGuardedTest extends UnitTestCase {

  use SourceTreeWalkerTrait;

  /**
   * Theme hooks APEX itself defines, which no other theme can render.
   *
   * Inherently scoped: `apex_menu` is APEX's own theme hook, so a preprocess
   * for it cannot fire under Olivero because Olivero never renders it.
   */
  private const APEX_OWNED_HOOKS = [
    'preprocess_apex_menu',
    'preprocess_block__apex_menu_block',
    'preprocess_paragraph__wg_compare_bundle',
    'preprocess_paragraph__wg_spec_bundle',
    // apex_widgets registers `paragraph__<type>` for each of its own
    // paragraph types in hook_theme() (base hook paragraph), so these
    // preprocesses fire only for a paragraph of a type the module ships.
    // Not theme-guarded on purpose: the content renders under every theme and
    // the component's `styled` prop gates the CSS (rule 12b, plan D5).
    'preprocess_paragraph__wg_links_bundle',
    'preprocess_paragraph__wg_steps_bundle',
    'preprocess_paragraph__wg_tier_bundle',
    'preprocess_paragraph__wg_bars_bundle',
    'preprocess_paragraph__wg_search_bundle',
    'preprocess_paragraph__wg_frame_bundle',
    'preprocess_paragraph__wg_quote_bundle',
    'preprocess_paragraph__wg_dates_bundle',
    'preprocess_paragraph__wg_figure_bundle',
    'preprocess_paragraph__wg_timeline_bundle',
    // apex_patterns defines the `apex_patterns_radio` theme hook itself
    // (ApexPatternsHooks::theme()), and only its insert form renders it.
    'preprocess_apex_patterns_radio',
  ];

  /**
   * Hooks that are DELIBERATELY not theme-guarded, each with its reason.
   *
   * An entry is a claim that the hook's output is meaningful under any theme,
   * backed by that module's own tests, which run under `stark` on purpose.
   */
  private const DELIBERATELY_THEME_AGNOSTIC = [
    // "preprocess_menu runs for core's own menu.html.twig, so nothing about
    // this needs the APEX theme" -- MenuBadgeOptInRenderTest, under stark.
    'apex_menu_badge::preprocessMenu',
    // Same mechanism: icons are injected into core's menu.html.twig.
    'apex_menu_icon::preprocessMenu',
    // BlockTitleRenderTest asserts it reaches non-APEX blocks on purpose --
    // "Cleanup now reaches non-APEX blocks; it used to skip them".
    'apex_block::preprocessBlock',
    // The collapse CSS follows a placed Copyright block, and the block is a
    // module SDC any theme can place. ApexCopyrightCollapseCssTest runs under
    // stark and asserts the media query reaches the page.
    'apex_copyright::pageAttachments',
    // The debug overlay inspects any `img[srcset]`, and the formatter it
    // debugs renders under any theme (ResponsiveImageFormatterRenderTest is
    // stark). ResponsiveImageDebugUnderStarkTest asserts it attaches there.
    'apex_responsive_image::pageAttachments',
    // The icon gap/transition CSS styles `.apex-menu__icon`, which an
    // `apex_menu_block` renders under any theme (apex_menu has no theme
    // gate). MenuIconUnderStarkTest asserts both reach a stark page.
    'apex_menu_icon::pageAttachments',
  ];

  /**
   * Hooks whose theme guard lives in a service they delegate to.
   *
   * Keyed by hook ID. `call` must appear in the hook body; `file` (relative
   * to the APEX module root) must define `method`, and that method, or a
   * `$this->x()` it calls in the same class, must contain a guard.
   *
   * @var array<string, array{call: string, file: string, method: string}>
   */
  private const GUARDED_BY_DELEGATE = [
    // SubthemeHandlers::forActiveTheme() returns handlers only for the
    // sub-themes SubthemeDetection::inUse() reports, and inUse() returns []
    // unless isApexTheme(). testSubthemeGuardChainIsIntact() reads that chain.
    'apex_subtheme_helper::preprocessPage' => [
      'call' => '$this->handlers->forActiveTheme(',
      'file' => 'modules/apex_subtheme_helper/src/Subtheme/SubthemeHandlers.php',
      'method' => 'forActiveTheme',
    ],
    // routeRobotsApplies() returns FALSE unless isServedSubthemeInUse(), which
    // is only TRUE while inUse() (isApexTheme()-gated) names a served theme.
    'apex_subtheme_helper::pageAttachments' => [
      'call' => '$this->routeRobotsApplies(',
      'file' => 'modules/apex_subtheme_helper/src/Hook/RobotsHooks.php',
      'method' => 'routeRobotsApplies',
    ],
    // ChatSurface::build() returns [] unless isAvailable(), which asks
    // isApexTheme(); ChatSurfaceTest::testOnANonApexThemeThereIsNoSurface.
    'apex_ai_bridge::pageBottom' => [
      'call' => '$this->chatSurface->build(',
      'file' => 'modules/apex_ai_bridge/src/Service/Chat/ChatSurface.php',
      'method' => 'build',
    ],
  ];

  /**
   * A hook registered with extra attribute arguments, which the scan must see.
   *
   * `#[Hook('preprocess_page', order: Order::Last)]`; the original pattern
   * required `')]` straight after the hook name and skipped it.
   */
  private const KNOWN_ORDERED_HOOK = 'apex_layout::preprocessPage';

  /**
   * A hook in a class whose file name has a digit, which the scan must see.
   */
  private const KNOWN_DIGIT_FILE_HOOK = 'apex_a11y::pageAttachments';

  /**
   * One `#[Hook(...)]` attribute and the public method it sits on.
   *
   * Extra arguments run to the end of the line, so a `]` inside one (an
   * array argument) cannot end the match early.
   */
  private const HOOK_PATTERN = "/#\\[Hook\\('([a-z_0-9]+)'(?:,[^\\n]*?)?\\)\\]\\s*\\n\\s*public function (\\w+)\\(/";

  /**
   * Non-preprocess hooks that reach every page under every theme.
   *
   * `link_alter` decorates core's links; the page-level hooks attach
   * libraries and markup to every response, Gin's `/admin/*` included.
   */
  private const PAGE_LEVEL_HOOKS = [
    'link_alter',
    'page_attachments',
    'page_attachments_alter',
    'page_top',
    'page_bottom',
    'css_alter',
  ];

  /**
   * Detection calls that count as a theme guard.
   *
   * Either method on ThemeDetectionService counts as a guard, and so do the
   * two apex_subtheme_helper detection calls built on it.
   * `isApexBasedTheme()` is the named-theme form and `isApexTheme()` the
   * active-theme form.
   */
  private const GUARDS = [
    'isApexTheme(',
    'isApexBasedTheme(',
    // apex_subtheme_helper's own detection: stricter than isApexTheme(),
    // because it is TRUE only for a served APEX sub-theme in use. Its chain
    // down to isApexTheme() is read by testSubthemeGuardChainIsIntact().
    'isServedSubthemeInUse(',
    'subthemeDetection->inUse(',
  ];

  /**
   * The APEX module root.
   */
  private static function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

  /**
   * PHP source with every comment token removed.
   *
   * `token_get_all()` rather than a regex: it understands strings, so a `//`
   * inside a quoted value is not mistaken for a comment.
   *
   * @param string $php
   *   A fragment of PHP source (a method body).
   *
   * @return string
   *   The same source with T_COMMENT and T_DOC_COMMENT dropped.
   */
  private static function stripComments(string $php): string {
    $out = '';
    foreach (token_get_all('<?php ' . $php) as $token) {
      if (is_array($token)) {
        if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
          continue;
        }
        $out .= $token[1];
        continue;
      }
      $out .= $token;
    }

    return $out;
  }

  /**
   * A method body plus the bodies of the private helpers it hands its input.
   *
   * @param string $src
   *   The whole class source.
   * @param string $body
   *   The method body.
   *
   * @return string
   *   The body with each `$this->helper($arg)` private helper appended.
   */
  private static function withPrivateHelpers(string $src, string $body): string {
    if (preg_match_all('/\$this->(\w+)\(\$\w+\)/', $body, $calls)) {
      foreach ($calls[1] as $callee) {
        $re = '/\n  private function ' . preg_quote($callee, '/') . '\([^)]*\)[^{]*\{(.*?)\n  \}/s';
        if (preg_match($re, $src, $d) === 1) {
          $body .= $d[1];
        }
      }
    }

    return $body;
  }

  /**
   * Whether a fragment of PHP calls a guard outside its comments.
   *
   * @param string $php
   *   A method body, comments included.
   *
   * @return bool
   *   TRUE when one of GUARDS appears in code.
   */
  private static function containsGuard(string $php): bool {
    $code = self::stripComments($php);
    foreach (self::GUARDS as $guard) {
      if (str_contains($code, $guard)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Whether a delegated hook still reaches a guard in its service.
   *
   * @param string $hookCode
   *   The hook body, comments stripped.
   * @param array{call: string, file: string, method: string} $delegate
   *   The GUARDED_BY_DELEGATE entry.
   *
   * @return bool
   *   TRUE when the hook makes the call and the service method is guarded,
   *   directly or through one `$this->x()` in the same class.
   */
  private static function delegateIsGuarded(string $hookCode, array $delegate): bool {
    if (!str_contains($hookCode, $delegate['call'])) {
      return FALSE;
    }
    $path = self::moduleRoot() . '/' . $delegate['file'];
    if (!is_file($path)) {
      return FALSE;
    }
    $src = (string) file_get_contents($path);
    $body = self::methodBody($src, $delegate['method']);
    if ($body === NULL) {
      return FALSE;
    }
    if (self::containsGuard($body)) {
      return TRUE;
    }
    preg_match_all('/\$this->(\w+)\(/', self::stripComments($body), $calls);
    foreach ($calls[1] as $callee) {
      $inner = self::methodBody($src, $callee);
      if ($inner !== NULL && self::containsGuard($inner)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * The body of a two-space-indented method in a class source.
   *
   * @param string $src
   *   The class source.
   * @param string $method
   *   The method name.
   *
   * @return string|null
   *   The body, or NULL when the class has no such method.
   */
  private static function methodBody(string $src, string $method): ?string {
    $re = '/\n  (?:public|protected|private) function '
      . preg_quote($method, '/') . '\([^)]*\)[^{]*\{(.*?)\n  \}/s';

    return preg_match($re, $src, $m) === 1 ? $m[1] : NULL;
  }

  /**
   * The hook class files the scan reads, test code excluded.
   *
   * The file-name class includes digits: `ApexA11yHooks.php` was skipped
   * by `[A-Za-z]+` and its three hooks were never judged.
   *
   * @return list<string>
   *   Absolute paths.
   */
  private static function hookFiles(): array {
    $paths = [];
    $files = new \RegexIterator(
      self::sourceTreeWalker(self::moduleRoot()),
      '#/src/Hook/[A-Za-z0-9]+\.php$#',
    );
    foreach ($files as $file) {
      $path = (string) $file;
      if (!str_contains($path, '/tests/')) {
        $paths[] = $path;
      }
    }

    return $paths;
  }

  /**
   * How many `#[Hook(` attributes the module tree declares, and the scan sees.
   *
   * `declared` walks every non-test PHP file independently of hookFiles()
   * and counts attribute lines; `matched` applies HOOK_PATTERN to the files
   * the scan reads. Any gap is a hook the scan never judged.
   *
   * @return array{declared: int, matched: int}
   *   The two counts.
   */
  private static function attributeCounts(): array {
    $declared = 0;
    $all = self::sourceTreeWalker(self::moduleRoot());
    foreach ($all as $file) {
      $path = (string) $file;
      if (!str_ends_with($path, '.php') || str_contains($path, '/tests/')) {
        continue;
      }
      $declared += self::countHookAttributes(
        (string) file_get_contents($path),
      );
    }

    $matched = 0;
    foreach (self::hookFiles() as $path) {
      $matched += (int) preg_match_all(
        self::HOOK_PATTERN,
        (string) file_get_contents($path),
      );
    }

    return ['declared' => $declared, 'matched' => $matched];
  }

  /**
   * Counts `Hook` attributes in PHP source, in every spelling PHP accepts.
   *
   * Plain `#[Hook(`, grouped `#[Foo, Hook(` and fully-qualified
   * `#[\\Drupal\\Core\\Hook\\Attribute\\Hook(` all count, so a spelling
   * HOOK_PATTERN cannot read shows up as a gap rather than vanishing.
   *
   * @param string $src
   *   PHP source.
   *
   * @return int
   *   The number of attribute lines naming Hook.
   */
  private static function countHookAttributes(string $src): int {
    return (int) preg_match_all(
      '/^\s*#\[(?:[^\]\n]*,\s*)?\\\\?(?:Drupal\\\\Core\\\\Hook\\\\Attribute\\\\)?Hook\(/m',
      $src,
    );
  }

  /**
   * Agnostic-roster entries whose hook is now guarded anyway.
   *
   * @param list<array{guarded: bool, id: string, hook: string}> $rows
   *   Scanned hooks.
   * @param list<string> $roster
   *   DELIBERATELY_THEME_AGNOSTIC, or a planted list in a control.
   *
   * @return list<string>
   *   IDs that are both exempted and guarded.
   */
  private static function staleExemptions(array $rows, array $roster): array {
    $stale = [];
    foreach ($rows as $row) {
      if ($row['guarded'] && in_array($row['id'], $roster, TRUE)) {
        $stale[] = $row['id'];
      }
    }

    return $stale;
  }

  /**
   * Every core-template hook found, with whether it is guarded.
   *
   * @return list<array{guarded: bool, id: string, hook: string}>
   *   One row per hook implementation.
   */
  private static function hooks(): array {
    $rows = [];

    foreach (self::hookFiles() as $path) {
      $src = (string) file_get_contents($path);
      preg_match_all(self::HOOK_PATTERN, $src, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

      foreach ($matches as $m) {
        $hook = $m[1][0];
        $method = $m[2][0];
        $isTemplateHook = str_starts_with($hook, 'preprocess')
          || in_array($hook, self::PAGE_LEVEL_HOOKS, TRUE);
        if (!$isTemplateHook || in_array($hook, self::APEX_OWNED_HOOKS, TRUE)) {
          continue;
        }

        $start = $m[0][1] + strlen($m[0][0]);
        $rest = substr($src, $start);
        $end = preg_match('/\n  (?:public|private|protected) function /', $rest, $n, PREG_OFFSET_CAPTURE)
          ? $n[0][1]
          : strlen($rest);
        $body = substr($rest, 0, $end);

        preg_match('#modules/(apex[a-z_0-9]*)/src/Hook#', $path, $mod);
        $id = ($mod[1] ?? 'apex') . '::' . $method;

        // Strip comments before looking for the guard: the comment
        // explaining a guard contains the words `isApexTheme()`, so a search
        // over the raw body matches an explanation whose guard is gone.
        $guarded = self::containsGuard(self::withPrivateHelpers($src, $body));

        if (!$guarded && isset(self::GUARDED_BY_DELEGATE[$id])) {
          $guarded = self::delegateIsGuarded(
            self::stripComments($body),
            self::GUARDED_BY_DELEGATE[$id],
          );
        }

        $rows[] = [
          'guarded' => $guarded,
          'id' => $id,
          'hook' => $hook,
        ];
      }
    }

    return $rows;
  }

  /**
   * Every core-template hook is either guarded or listed as deliberately not.
   */
  public function testEveryCoreTemplateHookHasMadeTheDecision(): void {
    $rows = self::hooks();

    // Control: an empty roster, from a wrong path or a broken pattern,
    // passes everything below.
    self::assertGreaterThan(
      20,
      count($rows),
      'Found almost no core-template hooks, so this scan is broken rather '
      . 'than the suite being clean.',
    );

    $undecided = [];
    foreach ($rows as $row) {
      if ($row['guarded']) {
        continue;
      }
      if (in_array($row['id'], self::DELIBERATELY_THEME_AGNOSTIC, TRUE)) {
        continue;
      }
      $undecided[] = $row['id'] . " (#[Hook('" . $row['hook'] . "')])";
    }

    self::assertSame(
      [],
      $undecided,
      "A module hook decorates a core template and has NOT made the "
      . "theme-scoping decision. Ask: does its output mean anything under "
      . "Gin, Claro or Olivero?\n"
      . "  If NO  -- open the method with "
      . "`if (!\$this->themeDetection->isApexTheme()) { return; }`\n"
      . "  If YES -- add it to DELIBERATELY_THEME_AGNOSTIC with the reason, "
      . "and back it with a test that runs under stark.\n"
      . "Undecided:\n  " . implode("\n  ", $undecided),
    );
  }

  /**
   * The sub-theme helper's guards still rest on isApexTheme().
   *
   * GUARDS trusts two calls by name. This reads them, so the trust is checked:
   * SubthemeDetection::inUse() must still ask isApexTheme(),
   * isServedSubthemeInUse() must still go through inUse(), and
   * SubthemeHandlers::forActiveTheme() must still go through inUse().
   */
  public function testSubthemeGuardChainIsIntact(): void {
    $detection = (string) file_get_contents(
      self::moduleRoot() . '/modules/apex_subtheme_helper/src/SubthemeDetection.php',
    );
    $handlers = (string) file_get_contents(
      self::moduleRoot() . '/modules/apex_subtheme_helper/src/Subtheme/SubthemeHandlers.php',
    );

    $inUse = self::methodBody($detection, 'inUse');
    self::assertNotNull($inUse, 'SubthemeDetection::inUse() is gone.');
    self::assertStringContainsString('isApexTheme(', self::stripComments($inUse));

    $served = self::methodBody($detection, 'isServedSubthemeInUse');
    self::assertNotNull($served, 'SubthemeDetection::isServedSubthemeInUse() is gone.');
    self::assertStringContainsString('$this->inUse(', self::stripComments($served));

    $forActive = self::methodBody($handlers, 'forActiveTheme');
    self::assertNotNull($forActive, 'SubthemeHandlers::forActiveTheme() is gone.');
    self::assertStringContainsString('subthemeDetection->inUse(', self::stripComments($forActive));
  }

  /**
   * CONTROL: the scan can tell a guarded hook from an unguarded one.
   *
   * The assertion above turns on reading method bodies. If the scan found no
   * guarded hook at all it is not reading them, and its verdict is worthless.
   */
  public function testTheScanDistinguishesGuardedFromUnguarded(): void {
    $rows = self::hooks();

    $guarded = array_filter($rows, static fn(array $r): bool => $r['guarded']);
    $unguarded = array_filter($rows, static fn(array $r): bool => !$r['guarded']);

    self::assertNotEmpty($guarded, 'The scan found no guarded hook, so it is '
      . 'not reading method bodies at all.');
    self::assertNotEmpty($unguarded, 'The scan found no unguarded hook, but '
      . 'several are deliberately unguarded -- so it is matching everything.');
  }

  /**
   * CONTROL: a hook with extra attribute arguments is scanned at all.
   *
   * The original pattern stopped at `')]` and silently skipped every
   * `#[Hook('x', order: ...)]`, so those hooks could never be judged.
   */
  public function testHooksWithAttributeArgumentsAreScanned(): void {
    $ids = array_column(self::hooks(), 'id');

    self::assertContains(self::KNOWN_ORDERED_HOOK, $ids, 'A hook declared '
      . 'with `order:` was not scanned; the attribute pattern is too narrow.');
  }

  /**
   * CONTROL: a hook class whose file name contains a digit is scanned.
   */
  public function testHookFilesWithDigitsAreScanned(): void {
    self::assertContains(
      self::KNOWN_DIGIT_FILE_HOOK,
      array_column(self::hooks(), 'id'),
      'ApexA11yHooks.php was not scanned; the file-name filter is too narrow.',
    );
  }

  /**
   * Every `#[Hook(` attribute in the tree is one the scan matched.
   */
  public function testEveryHookAttributeIsMatched(): void {
    $counts = self::attributeCounts();

    self::assertGreaterThan(100, $counts['declared'], 'Found almost no '
      . '#[Hook( attributes, so the independent count is broken.');
    self::assertSame($counts['declared'], $counts['matched'], 'Some '
      . '#[Hook( attributes were not matched by the scan, so those hooks '
      . 'were never judged.');
  }

  /**
   * CONTROL: the independent counter sees every spelling of the attribute.
   */
  public function testTheAttributeCounterSeesEverySpelling(): void {
    $src = "  #[Hook('a')]\n"
      . "  #[Foo, Hook('b')]\n"
      . "  #[\\Drupal\\Core\\Hook\\Attribute\\Hook('c')]\n"
      . "  // #[Hook('in a comment')]\n"
      . "  #[HookSomethingElse('d')]\n";

    self::assertSame(3, self::countHookAttributes($src));
  }

  /**
   * An exemption whose hook is now guarded is stale and must be removed.
   */
  public function testNoExemptedHookIsAlsoGuarded(): void {
    self::assertSame([], self::staleExemptions(
      self::hooks(),
      self::DELIBERATELY_THEME_AGNOSTIC,
    ), 'A DELIBERATELY_THEME_AGNOSTIC hook is guarded; drop its entry.');
  }

  /**
   * CONTROL: the stale-exemption check flags a guarded, exempted hook.
   */
  public function testTheStaleExemptionCheckCanFail(): void {
    $rows = [
      ['guarded' => TRUE, 'id' => 'x::guarded', 'hook' => 'page_top'],
      ['guarded' => FALSE, 'id' => 'x::open', 'hook' => 'page_top'],
    ];

    self::assertSame(
      ['x::guarded'],
      self::staleExemptions($rows, ['x::guarded', 'x::open']),
    );
  }

  /**
   * Every roster entry names a hook the scan still finds.
   *
   * A renamed or deleted hook would otherwise leave an exemption that
   * silently covers whatever takes its ID next.
   */
  public function testEveryRosterEntryIsStillScannedHook(): void {
    $ids = array_column(self::hooks(), 'id');
    $roster = array_merge(
      self::DELIBERATELY_THEME_AGNOSTIC,
      array_keys(self::GUARDED_BY_DELEGATE),
    );

    self::assertSame([], array_values(array_diff($roster, $ids)), 'A roster '
      . 'entry names a hook the scan no longer finds.');
  }

  /**
   * CONTROL: a delegate entry is verified, not trusted.
   *
   * The same entry must fail when the hook stops making the call, and when
   * the named method does not exist.
   */
  public function testTheDelegateCheckCanFail(): void {
    $delegate = self::GUARDED_BY_DELEGATE['apex_ai_bridge::pageBottom'];

    self::assertTrue(self::delegateIsGuarded(
      '$chat = $this->chatSurface->build();',
      $delegate,
    ));
    self::assertFalse(self::delegateIsGuarded(
      '$chat = [];',
      $delegate,
    ), 'A hook that no longer calls its delegate still counted as guarded.');
    self::assertFalse(self::delegateIsGuarded(
      '$chat = $this->chatSurface->build();',
      ['method' => 'noSuchMethod'] + $delegate,
    ), 'A delegate method that does not exist still counted as guarded.');
    self::assertFalse(self::delegateIsGuarded(
      '$chat = $this->chatSurface->build();',
      ['method' => 'firstMessage'] + $delegate,
    ), 'An unguarded delegate method still counted as guarded.');
  }

}
