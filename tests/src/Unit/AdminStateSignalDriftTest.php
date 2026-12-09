<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit;

use Drupal\Tests\apex\Unit\Traits\AdminCssRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * No admin state is signaled by a background color and nothing else.
 *
 * In the admin UI a persistent state (selected, checked, active, current, in
 * error) must be carried by something that survives losing color: a border,
 * an outline, an inline-start accent bar, a weight change. A background fill
 * alone fails twice:
 *
 * - `forced-colors: active` replaces every author `background-color` with
 *   the system `Canvas`, so a tinted row and an untinted one compute the same
 *   color. A border survives as a shape.
 * - A dark admin inverts it: a light tint chosen against Gin's light surface
 *   reads as a lighter patch on its dark one. A non-color signal needs no
 *   dark twin.
 *
 * Worked examples: `css/admin/apex-admin-dimension.css:199,212` (the px/rem
 * tint is decoration on top of `border-color`/`color`, restated structurally
 * under forced colors with `Highlight`/`LinkText`) and
 * `components/picker/picker.css:152` (the selected row takes a 4px inset
 * accent bar, a 1px inset outline and a bold name, with
 * `outline: 2px solid SelectedItem` under forced colors).
 *
 * The detector recognizes state by reading the selector, and no list of state
 * spellings is complete (`--unit-px` is a state that looks like a variant).
 * The token list carries the invariant forward;
 * `testTheDetectorReadsEveryBackgroundRule()` asserts the full population is
 * still reached, so a token list that stops matching cannot pass as clean.
 *
 * @see docs/planning/ADMIN-LAYOUT-CHECKUP.md
 */
#[Group('apex')]
final class AdminStateSignalDriftTest extends TestCase {

  use AdminCssRosterTrait;

  /**
   * Selector fragments that name a persistent state.
   *
   * Hover, focus and `:active` are deliberately absent: they are transient
   * feedback, conventionally drawn with a background tint.
   */
  private const PERSISTENT_STATE = [
    ':checked',
    ':disabled',
    ':invalid',
    '[aria-selected',
    '[aria-current',
    '[aria-pressed',
    '[open]',
    '.is-active',
    '.is-selected',
    '.is-open',
    '.is-error',
    '.is-invalid',
    '.is-disabled',
    '--active',
    '--selected',
    '--current',
    '--error',
    '.active',
    '.selected',
    '.error',
    '.current',
  ];

  /**
   * Properties that still say "this one" when color is taken away.
   */
  private const NON_COLOR_SIGNALS = [
    'border',
    'outline',
    'box-shadow',
    'font-weight',
    'text-decoration',
    'content',
  ];

  /**
   * Properties that paint a fill.
   */
  private const BACKGROUND_PROPERTIES = [
    'background',
    'background-color',
    'background-image',
  ];

  /**
   * A persistent state never rests on a background fill alone.
   */
  public function testNoAdminStateIsSignalledByBackgroundAlone(): void {
    $bad = [];
    $graded = 0;

    foreach ($this->adminContextRoster() as $file => $css) {
      $graded++;
      foreach ($this->cssRules($css) as $rule) {
        if (!$this->declares($rule['declarations'], self::BACKGROUND_PROPERTIES)) {
          continue;
        }
        if (!$this->namesPersistentState($rule['selector'])) {
          continue;
        }
        if ($this->declares($rule['declarations'], self::NON_COLOR_SIGNALS)) {
          continue;
        }
        $bad[] = sprintf(
          '%s:%d  %s',
          $this->relativeToSuite($file),
          $rule['line'],
          $rule['selector'],
        );
      }
    }

    // Control: "nothing is wrong" also passes on a scan that read no files.
    // The floor leaves room for real removals.
    $this->assertGreaterThanOrEqual(15, $graded, sprintf(
      'Only %d admin-context stylesheet(s) were graded. That means the '
      . 'roster stopped recognizing admin CSS, not that the suite dropped '
      . 'its admin styling. See AdminCssRosterTrait.',
      $graded,
    ));

    $this->assertSame([], $bad, sprintf(
      "%d admin rule(s) signal a persistent state with a background fill and "
      . "nothing else. Under forced-colors: active the fill is replaced by "
      . "the system Canvas, so the state and its absence compute the same "
      . "color and become indistinguishable; on a dark admin the tint "
      . "inverts. Add a border, an outline or an inline-start accent bar -- "
      . "components/picker/picker.css:152 is the worked example. Do NOT fix "
      . "this by adding !important (checkup step 4) or by hoisting a "
      . "property to :root (CLAUDE.md rule 35).\n  %s",
      count($bad),
      implode("\n  ", $bad),
    ));
  }

  /**
   * The full background population is still reachable, not just the tokens.
   *
   * A clean result above has two indistinguishable causes: the suite keeps
   * the rule, or the rule parser stopped returning declarations. This
   * separates them without pinning an exact number; the floor fails loudly on
   * a half-dead parser while leaving room for real deletions.
   */
  public function testTheDetectorReadsEveryBackgroundRule(): void {
    $backgrounds = 0;
    foreach ($this->adminContextRoster() as $css) {
      foreach ($this->cssRules($css) as $rule) {
        if ($this->declares($rule['declarations'], self::BACKGROUND_PROPERTIES)) {
          $backgrounds++;
        }
      }
    }

    $this->assertGreaterThanOrEqual(30, $backgrounds, sprintf(
      'Only %d background-setting rule(s) were found across the admin '
      . 'roster; 59 were counted on 2026-09-01. The rule parser is not '
      . 'reading declarations, so the sweep above is passing on an empty '
      . 'population.',
      $backgrounds,
    ));
  }

  /**
   * The path rule recognizes all three shapes the suite actually ships.
   *
   * Naming a real file per shape is the assertion a count cannot make: two
   * copies of the path rule that disagree by one shape can both hold the same
   * number of files.
   */
  public function testTheAdminPathRuleRecognizesAllThreeShapes(): void {
    $shapes = [
      'css/admin/ directory' => 'modules/apex_social/css/admin/admin-social.css',
      'admin-*.css name' => 'css/admin-color-picker.css',
      '*-admin.css name' => 'modules/apex_menu_badge/css/badge-admin.css',
    ];

    foreach ($shapes as $shape => $relative) {
      $file = $this->suiteRoot() . '/' . $relative;
      $this->assertFileExists($file, sprintf(
        'The example of the "%s" shape has moved. Re-point this test at a '
        . 'real file of that shape; do not delete the shape.',
        $shape,
      ));
      $this->assertTrue($this->isAdminPath($file), sprintf(
        '%s is admin CSS by its "%s" shape and the path rule does not see '
        . 'it. Every stylesheet of that shape is then graded as front-end '
        . 'CSS by every test using this trait -- silently, because the '
        . 'roster simply gets smaller.',
        $relative,
        $shape,
      ));
    }
  }

  /**
   * The rule parser does what the sweep assumes, proved on planted input.
   *
   * The instrument is shown finding a positive before an empty finding is
   * trusted.
   */
  public function testTheRuleParserFindsAPlantedPositive(): void {
    $fixture = <<<'CSS'
    /* Prose naming background-color on .is-selected, which is a comment. */
    .a.is-selected { background-color: #eef; }
    .b.is-selected { background-color: #eef; border: 2px solid; }
    .c.is-selected { box-shadow: inset 4px 0 0 blue; }
    .d { background-color: #eef; }
    .e:hover { background: #eef; }
    @media (forced-colors: active) {
      .f.is-selected { background-color: Highlight; }
    }
    CSS;

    $rules = $this->cssRules($this->stripCssComments($fixture));
    $bySelector = [];
    foreach ($rules as $rule) {
      $bySelector[$rule['selector']] = $rule;
    }

    $this->assertCount(6, $rules, 'The parser did not return every rule.');
    $this->assertArrayNotHasKey(
      '',
      $bySelector,
      'A comment was parsed into a rule.',
    );

    $unpaired = $bySelector['.a.is-selected'];
    $this->assertTrue(
      $this->declares($unpaired['declarations'], self::BACKGROUND_PROPERTIES)
      && $this->namesPersistentState($unpaired['selector'])
      && !$this->declares($unpaired['declarations'], self::NON_COLOR_SIGNALS),
      'The detector missed a planted violation. Every clean sweep it '
      . 'reports is therefore worthless.',
    );

    $paired = $bySelector['.b.is-selected'];
    $this->assertTrue(
      $this->declares($paired['declarations'], self::NON_COLOR_SIGNALS),
      'A border beside the fill was not seen, so real state styling would '
      . 'be reported as a violation.',
    );

    $this->assertFalse(
      $this->declares(
        $bySelector['.c.is-selected']['declarations'],
        self::BACKGROUND_PROPERTIES,
      ),
      'box-shadow was mistaken for a background.',
    );
    $this->assertFalse(
      $this->namesPersistentState($bySelector['.d']['selector']),
      'A stateless selector was read as a state.',
    );
    $this->assertFalse(
      $this->namesPersistentState($bySelector['.e:hover']['selector']),
      'Hover is transient feedback and must not be graded as state.',
    );

    $nested = $bySelector['.f.is-selected'];
    $this->assertSame(
      '@media (forced-colors: active)',
      $nested['context'],
      'The parser does not descend into at-rules, so half the suite\'s '
      . 'state styling is invisible to it.',
    );
  }

  /**
   * Whether a selector names a state the page holds after the pointer leaves.
   *
   * @param string $selector
   *   The selector text.
   *
   * @return bool
   *   TRUE when it names a persistent state.
   */
  private function namesPersistentState(string $selector): bool {
    $lower = strtolower($selector);
    foreach (self::PERSISTENT_STATE as $token) {
      if (str_contains($lower, $token)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Whether a declaration block sets any of the given properties.
   *
   * Matches the property name only where a declaration can start, so
   * `border-color` does not answer for `border` by accident and a value
   * containing the word does not answer at all.
   *
   * @param string $declarations
   *   The text between the braces.
   * @param list<string> $properties
   *   Property names, longhand or shorthand.
   *
   * @return bool
   *   TRUE when at least one is declared.
   */
  private function declares(string $declarations, array $properties): bool {
    foreach ($properties as $property) {
      $pattern = '/(?:^|[;{}\s])' . preg_quote($property, '/') . '[a-z-]*\s*:/i';
      if (preg_match($pattern, $declarations) === 1) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Every declaration block in a stylesheet, at-rules descended into.
   *
   * @param string $css
   *   Stylesheet text with comments already stripped.
   *
   * @return list<array{line: int, selector: string, declarations: string, context: string}>
   *   One entry per rule, in source order.
   */
  private function cssRules(string $css): array {
    $rules = [];
    $stack = [];
    $buffer = '';
    $line = 1;
    $index = 0;
    $length = strlen($css);

    while ($index < $length) {
      $character = $css[$index];

      if ($character === '{') {
        $selector = trim(preg_replace('/\s+/', ' ', $buffer) ?? '');
        if (str_starts_with($selector, '@')) {
          $stack[] = $selector;
          $buffer = '';
          $index++;
          continue;
        }

        $end = $index + 1;
        $depth = 1;
        while ($end < $length && $depth > 0) {
          if ($css[$end] === '{') {
            $depth++;
          }
          elseif ($css[$end] === '}') {
            $depth--;
          }
          $end++;
        }

        $rules[] = [
          'line' => $line,
          'selector' => $selector,
          'declarations' => substr($css, $index + 1, $end - $index - 2),
          'context' => implode(' > ', $stack),
        ];
        $line += substr_count(substr($css, $index, $end - $index), "\n");
        $index = $end;
        $buffer = '';
        continue;
      }

      if ($character === '}') {
        array_pop($stack);
        $buffer = '';
        $index++;
        continue;
      }

      if ($character === "\n") {
        $line++;
      }
      $buffer .= $character;
      $index++;
    }

    return $rules;
  }

}
