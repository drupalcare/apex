<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Functional;

use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The rule form picks a scheme with the shared picker and two selects.
 *
 * What it stores is the server's decision, never the browser's: the two
 * selects are only HIDDEN for a custom or signature scheme (picker.js), so
 * they still POST, and the rule must store NULL for both anyway — the scheme
 * owns those answers (owner rulings, SCHEME-RULES-BRIEF.md step (b), Q2).
 * The category is derived from the registry, and a scheme id that is not in
 * the registry is refused even though a radio list cannot offer one.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ColorSchemeRuleFormTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_schemes', 'block'];

  /**
   * The add form.
   */
  private const ADD = 'admin/config/apex/color-scheme-rules/add';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    ColorScheme::create(['id' => 'harbor', 'label' => 'Harbor'])->save();
    $this->container->get('apex_schemes.registry')->clearCache();

    $this->drupalLogin($this->drupalCreateUser([
      'administer color scheme rules',
      'create color scheme rules',
      'edit color scheme rules',
    ]));
  }

  /**
   * Each kind of scheme stores what it should, whatever the selects posted.
   */
  public function testEachKindStoresItsOwnAnswers(): void {
    $cases = [
      'predefined' => [$this->firstOfType('predefined'), 'dark', 'tinted'],
      'custom' => ['harbor', NULL, NULL],
      'signature' => [$this->firstOfType('signature'), NULL, NULL],
    ];

    foreach ($cases as $kind => [$schemeId, $mode, $groundSet]) {
      $this->drupalGet(self::ADD);
      // Dark and tinted are posted for every kind: the hidden selects still
      // submit, so a server that trusted them would store them.
      $this->submitForm([
        'label' => 'Rule ' . $kind,
        'id' => 'rule_' . $kind,
        'scheme_id' => $schemeId,
        'scheme_mode' => 'dark',
        'ground_set' => 'tinted',
      ], 'Save');
      $this->assertSession()->pageTextContains('Created the Rule ' . $kind . ' color scheme rule.');

      $scheme = $this->container->get('apex_schemes.registry')->getScheme($schemeId);
      $config = $this->config('apex_schemes.rule.rule_' . $kind);
      self::assertSame(
        $kind === 'custom' ? 'custom:' . $schemeId : $schemeId,
        $config->get('scheme_id'),
        $kind . ': scheme id',
      );
      self::assertSame($scheme['category'] ?? NULL, $config->get('scheme_category'), $kind . ': category');
      self::assertSame($mode, $config->get('scheme_mode'), $kind . ': page mode');
      self::assertSame($groundSet, $config->get('ground_set'), $kind . ': ground set');
    }

    // Re-opened, a custom rule selects its scheme's row, which carries the
    // bare id the picker lists.
    $this->drupalGet('admin/config/apex/color-scheme-rules/rule_custom/edit');
    $this->assertSession()->elementExists(
      'xpath',
      '//input[@type="radio"][@name="scheme_id"][@value="harbor"][@checked]',
    );
  }

  /**
   * The rule form offers no way to clear the scheme: a rule needs one.
   *
   * Theme settings keeps its "Clear Scheme selection" choice
   * (SchemePickerThemeSettingsTest); the rule form turns it off with the
   * picker's `#allow_clear`.
   */
  public function testTheRuleFormOffersNoClearChoice(): void {
    $this->drupalGet(self::ADD);
    $this->assertSession()->elementExists('css', '.apex-scheme-picker');
    $this->assertSession()->pageTextNotContains('Clear Scheme selection');
    $this->assertSession()->elementNotExists(
      'xpath',
      '//input[@type="radio"][@name="scheme_id"][@value=""]',
    );
  }

  /**
   * A posted scheme id the registry does not know is refused.
   *
   * A radio list cannot offer one, so the value is set on the raw request,
   * the way a forged POST would arrive.
   */
  public function testAnUnknownSchemeIsRefused(): void {
    $this->drupalGet(self::ADD);

    /** @var \Symfony\Component\BrowserKit\AbstractBrowser $client */
    $client = $this->getSession()->getDriver()->getClient();
    $form = $client->getCrawler()->selectButton('Save')->form();
    $form->disableValidation();
    $form['label'] = 'Forged';
    $form['id'] = 'forged';
    $form['scheme_id'] = 'not-a-scheme';
    $client->submit($form);

    $this->assertSession()->pageTextContains('The selected color scheme does not exist.');
    self::assertNull(ColorSchemeRule::load('forged'));
  }

  /**
   * The id of the first scheme of a kind in the registry.
   *
   * @param string $type
   *   The scheme type.
   *
   * @return string
   *   The scheme id.
   */
  private function firstOfType(string $type): string {
    foreach ($this->container->get('apex_schemes.registry')->getAllSchemesByCategory() as $schemes) {
      foreach ($schemes as $id => $scheme) {
        if (($scheme['type'] ?? NULL) === $type) {
          return (string) $id;
        }
      }
    }
    self::fail('The registry has no ' . $type . ' scheme.');
  }

}
