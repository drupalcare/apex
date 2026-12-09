<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_login\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Pins the DOM names the hook stamps against the ones the behavior reads.
 *
 * `OverlayLoginRenderTest` covers the rendered dialog; this covers the two
 * ends the module owns, which are hand-typed literals in different languages:
 * `ApexOverlayLoginHooks::linkAlter()` stamps the trigger markers and
 * `aria-controls="overlay-login"`, `overlay-login.js` builds its selector from
 * them and looks the dialog up by `#overlay-login`, and `overlay-login.css`
 * styles the `__inner` element the behavior writes `max-width` onto.
 *
 * A rename on one side is silent: `once()` attaches to zero elements, the link
 * keeps its real `href`, and the click just navigates. A shared constant
 * cannot work because the consumer is JavaScript and the dialog comes from
 * `apex_theme`'s partial, so the source files are read instead.
 *
 * @group apex_overlay_login
 */
#[Group('apex_overlay_login')]
final class OverlayLoginDomContractDriftTest extends TestCase {

  /**
   * The hook's `aria-controls` value is the id the behavior opens.
   *
   * `aria-controls` is the same string the JS hands to `querySelector()`.
   */
  public function testTheHookAndTheBehaviorAgreeOnTheDialogId(): void {
    $stamped = $this->captured(
      "/\\['aria-controls'\\] = '([^']+)'/",
      $this->hookSource(),
    );
    $looked_up = $this->captured(
      "/'#([a-z0-9-]+), \\.[a-z0-9-]+'/",
      $this->behaviorSource(),
    );

    $this->assertNotEmpty(
      $stamped,
      'linkAlter() no longer writes aria-controls. If this is empty the '
      . 'pattern is wrong, not the codebase — the assertion below would then '
      . 'pass by comparing nothing.',
    );
    $this->assertNotEmpty(
      $looked_up,
      'overlay-login.js no longer looks the dialog up by an id.',
    );

    foreach ($stamped as $id) {
      $this->assertContains(
        $id,
        $looked_up,
        "linkAlter() points every login link at '#" . $id . "', but "
        . 'overlay-login.js does not look the dialog up by that id. The '
        . 'trigger would resolve to nothing and the click would fall through '
        . 'to the real /user/login href — a working page, and no overlay.',
      );
    }
  }

  /**
   * The markers the hook stamps are the ones the trigger selector matches.
   *
   * The data attribute survives `apex_menu` and core's link generator; the
   * class is the hand-authored escape hatch.
   */
  public function testTheHookAndTheBehaviorAgreeOnTheTriggerMarkers(): void {
    $hook = $this->hookSource();
    $stamped = array_merge(
      $this->captured("/\\['attributes'\\]\\['(data-[a-z0-9-]+)'\\]/", $hook),
      $this->captured("/\\['class'\\]\\[\\] = '([^']+)'/", $hook),
    );

    $behavior = $this->behaviorSource();
    $selected = array_merge(
      $this->captured("/'\\[(data-[a-z0-9-]+)\\], \\.[a-z0-9-]+'/", $behavior),
      $this->captured("/'\\[data-[a-z0-9-]+\\], \\.([a-z0-9-]+)'/", $behavior),
    );

    $this->assertCount(
      2,
      $stamped,
      'linkAlter() stamps exactly two trigger markers — a data attribute and '
      . 'a class. A third would need adding to the JS selector too.',
    );
    $this->assertNotEmpty(
      $selected,
      'overlay-login.js no longer builds a trigger selector.',
    );

    foreach ($stamped as $marker) {
      $this->assertContains(
        $marker,
        $selected,
        "linkAlter() stamps '" . $marker . "' onto every login link, but the "
        . 'trigger selector in overlay-login.js does not match it. '
        . 'once() would attach to zero elements and no error would be '
        . 'thrown.',
      );
    }
  }

  /**
   * Every element class the behavior reaches into is styled by the module.
   *
   * The JS writes `max-width` onto `.apex-overlay-login__inner`, which the
   * theme partial publishes; the module's stylesheet must use the same name,
   * or `panel_max_width` silently does nothing.
   */
  public function testEveryElementClassTheBehaviorReadsIsStyled(): void {
    $read = $this->captured(
      "/'\\.(apex-overlay-login__[a-z0-9-]+)'/",
      $this->behaviorSource(),
    );
    $styled = $this->captured(
      '/\\.(apex-overlay-login__[a-z0-9-]+)/',
      $this->stylesheetSource(),
    );

    $this->assertNotEmpty(
      $read,
      'overlay-login.js no longer reaches into a BEM element by class. If '
      . 'this is empty the pattern is wrong, not the codebase.',
    );
    $this->assertNotEmpty(
      $styled,
      'overlay-login.css no longer styles any BEM element of this block.',
    );

    foreach ($read as $class) {
      $this->assertContains(
        $class,
        $styled,
        "overlay-login.js reads '." . $class . "', but overlay-login.css "
        . 'does not style it. The two names have drifted, so the element the '
        . 'behavior writes to is not the element the module lays out.',
      );
    }
  }

  /**
   * Returns the deduplicated first capture group of every match.
   *
   * @param string $pattern
   *   A PCRE pattern with exactly one capture group.
   * @param string $subject
   *   The source to search.
   *
   * @return list<string>
   *   Captured strings, in order of first appearance.
   */
  private function captured(string $pattern, string $subject): array {
    preg_match_all($pattern, $subject, $found);

    return array_values(array_unique($found[1] ?? []));
  }

  /**
   * Returns the hook implementation's source.
   *
   * @return string
   *   File contents.
   */
  private function hookSource(): string {
    return $this->read(
      dirname(__DIR__, 3) . '/src/Hook/ApexOverlayLoginHooks.php',
    );
  }

  /**
   * Returns the behavior's JavaScript source.
   *
   * @return string
   *   File contents.
   */
  private function behaviorSource(): string {
    return $this->read(dirname(__DIR__, 3) . '/js/overlay-login.js');
  }

  /**
   * Returns the component stylesheet's source.
   *
   * @return string
   *   File contents.
   */
  private function stylesheetSource(): string {
    return $this->read(dirname(__DIR__, 3) . '/css/overlay-login.css');
  }

  /**
   * Reads a file, failing loudly when it is not where it is expected.
   *
   * A moved path would otherwise make every assertion pass against an empty
   * string.
   *
   * @param string $path
   *   Absolute path.
   *
   * @return string
   *   File contents.
   */
  private function read(string $path): string {
    $this->assertFileExists($path, 'Expected file at ' . $path);
    $contents = file_get_contents($path);
    $this->assertIsString($contents);
    $this->assertNotSame('', $contents, $path . ' is empty.');

    return $contents;
  }

}
