<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The scheme picker admits when a rule outranks it.
 *
 * A color scheme rule beats the `schemes__active` theme setting on every page
 * it matches: `ColorSchemeNegotiator::negotiate()` walks enabled rules first
 * and falls back to the setting only when none matches. Without a warning the
 * failure looks like a broken save: the builder picks a scheme, is told
 * "configuration saved", and the site does not change.
 *
 * The failure mode is silence, so this pins it: a form built while an enabled
 * rule exists must carry the warning, and one without any rule must not.
 *
 * @group apex_schemes
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class SchemeRuleOverrideWarningTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'apex',
    'apex_color',
    'apex_theme_settings',
    'apex_schemes',
  ];

  /**
   * With no rules, the picker says nothing about being overridden.
   *
   * The negative control: a notice shown on every site is one nobody reads.
   */
  public function testNoRuleMeansNoWarning(): void {
    $section = $this->buildSection();

    $this->assertArrayNotHasKey(
      'scheme_rule_override',
      $section,
      'The picker warned about a rule override with no rules present.',
    );
  }

  /**
   * A disabled rule cannot override, so it raises no warning.
   */
  public function testADisabledRuleRaisesNoWarning(): void {
    $this->createRule('quiet', 'atelier-warm', FALSE);

    $section = $this->buildSection();

    $this->assertArrayNotHasKey(
      'scheme_rule_override',
      $section,
      'A disabled rule produced a warning it cannot justify.',
    );
  }

  /**
   * An enabled rule puts a named warning above the picker.
   *
   * Asserting the rule's label and the link is deliberate. "Something
   * overrides this" leaves the site builder exactly where they started;
   * the warning is only worth having if it says WHICH rule and where to
   * go and change it.
   */
  public function testAnEnabledRuleWarnsAndNamesItself(): void {
    $this->createRule('acr', 'atelier-warm', TRUE);

    $section = $this->buildSection();

    $this->assertArrayHasKey(
      'scheme_rule_override',
      $section,
      'An enabled rule overrode the picker with no warning at all — '
      . 'the exact silence this test exists to prevent.',
    );

    $warning = $section['scheme_rule_override'];

    // It must read as a warning, not as neutral help text.
    $this->assertContains(
      'apex-message--warning',
      $warning['#attributes']['class'],
    );

    // It must sit above the radiogroup, not below it.
    $this->assertLessThan(0, $warning['#weight']);

    $items = array_map(
      static fn ($item): string => (string) $item,
      $warning['rules']['#items'],
    );
    $this->assertCount(1, $items);
    $this->assertStringContainsString('acr', $items[0]);

    $this->assertSame(
      'entity.color_scheme_rule.collection',
      $warning['manage']['#url']->getRouteName(),
    );
  }

  /**
   * A rule with no conditions is called out as matching every page.
   *
   * The two cases are not interchangeable. A conditional rule leaves the
   * picker working on the pages it does not match, so "on pages matching
   * its conditions" is the honest wording; an unconditional one means
   * the picker can never win anywhere, and saying that plainly is the
   * difference between a hint and an explanation.
   */
  public function testAnUnconditionalRuleSaysEveryPage(): void {
    $this->createRule('always', 'atelier-warm', TRUE);

    $section = $this->buildSection();
    $items = $section['scheme_rule_override']['rules']['#items'];

    $this->assertStringContainsString(
      'every page',
      (string) $items[0],
    );
  }

  /**
   * Builds the scheme selection section the theme settings form uses.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  private function buildSection(): array {
    return $this->container
      ->get('apex_schemes.form_builder')
      ->buildColorSchemesSection('', 'light');
  }

  /**
   * Creates a color scheme rule.
   *
   * @param string $id
   *   The rule id, also used as its label.
   * @param string $schemeId
   *   The scheme the rule forces.
   * @param bool $status
   *   Whether the rule is enabled.
   */
  private function createRule(
    string $id,
    string $schemeId,
    bool $status,
  ): void {
    ColorSchemeRule::create([
      'id' => $id,
      'label' => $id,
      'status' => $status,
      'weight' => 0,
      'scheme_id' => $schemeId,
      'conjunction' => 'and',
      'conditions' => [],
    ])->save();
  }

}
