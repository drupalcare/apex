<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_copyright\Functional;

use Drupal\block\Entity\Block;
use Drupal\filter\Entity\FilterFormat;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The Copyright block's rendered output, from placement to markup.
 *
 * CopyrightBlock::build() is a props factory: it turns block configuration
 * into the apex_copyright:block SDC's prop bag, and the two SDC templates turn
 * that bag into markup. Neither half is observable from a Unit test — the Unit
 * test asserts the props, this asserts what the browser actually receives, and
 * only this catches a props/template disagreement.
 *
 * Deliberately a plain BrowserTestBase, not ApexThemeBrowserTestBase: the
 * block is a block, it renders in whatever theme places it, and nothing here
 * depends on an APEX-rendered page. Pay for the 22-module theme fixture only
 * when the assertion is about APEX theme integration.
 *
 * The block is placed once per test method and reconfigured in place, because
 * a fresh site install per assertion is by far the most expensive thing a
 * Functional test can do.
 *
 * `filter` is listed below because apex_copyright does NOT declare it, yet
 * both blockForm() (`#type: text_format`) and build() (`check_markup()`) need
 * it. That missing dependency is a real defect, recorded on the board rather
 * than fixed here — it changes what a site installs, so it is live-gated.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_copyright')]
#[RunTestsInSeparateProcesses]
final class CopyrightBlockRenderTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'apex_copyright', 'filter'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The site name the copyright line is expected to substitute.
   */
  private const SITE_NAME = 'APEX Test Site';

  /**
   * The placed Copyright block.
   */
  private Block $block;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config('system.site')
      ->set('name', self::SITE_NAME)
      ->save();

    $this->block = $this->drupalPlaceBlock(
      'apex_copyright_block',
      ['region' => 'footer'],
    );
  }

  /**
   * The copyright line resolves its year and site-name placeholders.
   */
  public function testCopyrightLineComposition(): void {
    $assert = $this->assertSession();
    $year = date('Y');

    // Defaults: current year, site name, no range.
    $this->drupalGet('user/login');
    $assert->elementExists(
      'css',
      '.apex-copyright-block.apex-copyright-block--inline.apex-copyright-block--align-center',
    );
    $assert->elementTextEquals(
      'css',
      '.apex-copyright-block__text',
      $this->expectedLine($year, self::SITE_NAME),
    );

    // A start year turns the single year into a range.
    $this->configureBlock(['copyright__start_year' => '2019']);
    $this->drupalGet('user/login');
    $assert->elementTextEquals(
      'css',
      '.apex-copyright-block__text',
      $this->expectedLine('2019-' . $year, self::SITE_NAME),
    );

    // The organization name overrides the site name, not the other way round.
    $this->configureBlock([
      'copyright__organization_name' => 'Flash Web Center',
    ]);
    $this->drupalGet('user/login');
    $assert->elementTextEquals(
      'css',
      '.apex-copyright-block__text',
      $this->expectedLine('2019-' . $year, 'Flash Web Center'),
    );

    // Auto-year off pins the line to the current year and ignores the range:
    // the start year is only ever a range opener, never a standalone year.
    $this->configureBlock(['copyright__auto_year_on' => FALSE]);
    $this->drupalGet('user/login');
    $assert->elementTextEquals(
      'css',
      '.apex-copyright-block__text',
      $this->expectedLine($year, 'Flash Web Center'),
    );
  }

  /**
   * Only enabled legal links render, in weight order, with their separators.
   *
   * The separator belongs to the link component, not to the list, and is
   * suppressed on the first item — so it reads as a delimiter between links
   * rather than a bullet in front of every one of them.
   */
  public function testLegalLinksRendering(): void {
    $assert = $this->assertSession();

    // No link is enabled by default, so the nav is absent entirely.
    $this->drupalGet('user/login');
    $assert->elementNotExists('css', '.apex-copyright-block__links');

    $this->configureBlock([
      'copyright__legal_links' => [
        'terms' => $this->link('terms', 'Terms of Service', '/terms', 2, [
          'new_tab' => TRUE,
        ]),
        'privacy' => $this->link('privacy', 'Privacy Policy', '/privacy', 0),
        'cookie' => $this->link('cookie', 'Cookie Policy', '/cookie', 1, [
          'enabled' => FALSE,
        ]),
      ],
    ]);
    $this->drupalGet('user/login');

    $assert->elementExists(
      'css',
      'nav.apex-copyright-block__links[aria-label="Legal links"]',
    );
    // The disabled row is not rendered at all.
    $assert->elementsCount('css', '.apex-copyright-block__links-item', 2);
    $assert->pageTextNotContains('Cookie Policy');

    // Weight, not config order, decides the sequence.
    $items = $this->getSession()->getPage()->findAll(
      'css',
      '.apex-copyright-block__links-item',
    );
    $this->assertStringContainsString(
      'apex-copyright-block__links-item--privacy',
      (string) $items[0]->getAttribute('class'),
    );
    $this->assertStringContainsString(
      'apex-copyright-block__links-item--terms',
      (string) $items[1]->getAttribute('class'),
    );

    // The separator sits inside the second <li>, never the first.
    $this->assertNull($items[0]->find('css', '.apex-copyright-block__separator'));
    $assert->elementTextEquals(
      'css',
      '.apex-copyright-block__links-item--terms .apex-copyright-block__separator',
      '|',
    );

    // New-tab links carry the rel that makes target="_blank" safe.
    $assert->elementAttributeContains(
      'css',
      '.apex-copyright-block__links-item--terms a',
      'rel',
      'noopener noreferrer',
    );
    $this->assertNull(
      $items[0]->find('css', 'a')?->getAttribute('target'),
    );

    // Icons follow their toggle and are the registry's SVG, not a
    // placeholder. They default to on (CopyrightBlock::defaultConfiguration()),
    // so the off state is set first.
    $this->configureBlock(['copyright__show_icons_on' => FALSE]);
    $this->drupalGet('user/login');
    $assert->elementNotExists('css', '.apex-copyright-block__link-icon');
    $this->configureBlock(['copyright__show_icons_on' => TRUE]);
    $this->drupalGet('user/login');
    $assert->elementExists('css', '.apex-copyright-block__link-icon svg');

    // "none" is a real option, not a literal separator string.
    $this->configureBlock(['copyright__separator' => 'none']);
    $this->drupalGet('user/login');
    $assert->elementNotExists('css', '.apex-copyright-block__separator');
  }

  /**
   * Each layout emits its own structure, and alignment is a wrapper modifier.
   */
  public function testLayoutVariants(): void {
    $assert = $this->assertSession();

    // Inline and stacked share one flow; only two-column splits the primary.
    $this->drupalGet('user/login');
    $assert->elementExists('css', '.apex-copyright-block__primary');
    $assert->elementNotExists('css', '.apex-copyright-block__primary-left');

    $this->configureBlock(['copyright__layout' => 'stacked']);
    $this->drupalGet('user/login');
    $assert->elementExists('css', '.apex-copyright-block--stacked');
    $assert->elementNotExists('css', '.apex-copyright-block__primary-left');

    $this->configureBlock([
      'copyright__layout' => 'two-column',
      'copyright__alignment' => 'right',
    ]);
    $this->drupalGet('user/login');
    $assert->elementExists(
      'css',
      '.apex-copyright-block--two-column .apex-copyright-block__primary-left',
    );
    $assert->elementExists(
      'css',
      '.apex-copyright-block--two-column .apex-copyright-block__primary-right',
    );
    $assert->elementExists('css', '.apex-copyright-block--align-right');
    $assert->elementNotExists('css', '.apex-copyright-block--align-center');
  }

  /**
   * Admin-entered URLs and classes are neutralized before they reach markup.
   *
   * Both are trust boundaries even though only an administrator can cross
   * them: Twig's attribute escaping does not neutralize a `javascript:` scheme
   * in an href, and a class string is interpolated into the wrapper's class
   * attribute. UrlHelper::stripDangerousProtocols() and the shared
   * CssClassValidator are the actual guards; this proves they are wired in.
   */
  public function testUntrustedInputIsNeutralized(): void {
    $assert = $this->assertSession();

    $this->configureBlock([
      'copyright__legal_links' => [
        'custom' => $this->link(
          'custom',
          'Dangerous',
          'javascript:stealCookies()',
          0,
        ),
      ],
      'copyright__developer_name' => 'Agency',
      'copyright__developer_url' => 'javascript:stealSession()',
      'copyright__extra_classes' => 'apex-footer-extra 9bad',
    ]);
    $this->drupalGet('user/login');

    $linkHref = (string) $this->getSession()->getPage()
      ->find('css', '.apex-copyright-block__links-item a')
      ?->getAttribute('href');
    $this->assertStringNotContainsString('javascript:', $linkHref);

    $developerHref = (string) $this->getSession()->getPage()
      ->find('css', '.apex-copyright-block__developer a')
      ?->getAttribute('href');
    $this->assertStringNotContainsString('javascript:', $developerHref);

    // A valid class survives; one that cannot start a CSS identifier does not.
    $assert->elementExists('css', '.apex-copyright-block.apex-footer-extra');
    $assert->responseNotContains('9bad');

    // A dangerous token is rejected ON ITS OWN, and the valid class beside
    // it survives. This asserts the CURRENT policy, which changed
    // deliberately on 2026-08-18 (row 32 finding C): CssClassValidator used
    // to return '' for the whole field the moment any token matched, so one
    // bad token silently deleted every good class next to it while the form
    // still reported a successful save. Its docblock at
    // CssClassValidator.php:95-109 states why that bought no safety - every
    // DANGEROUS_PATTERN needs a character VALID_CLASS_PATTERN already
    // forbids, so the per-token check rejects each one alone.
    //
    // This test asserted the OLD drop-whole policy until 2026-08-20 and had
    // been red ever since that change; it is a stale test, not a defect. The
    // security half is unchanged and is what the last two assertions pin.
    $this->configureBlock([
      'copyright__extra_classes' => 'safe-looking <script>alert(1)</script>',
    ]);
    $this->drupalGet('user/login');
    $assert->elementExists('css', '.apex-copyright-block.safe-looking');
    $assert->responseNotContains('alert(1)');
    $assert->responseNotContains('<script>alert');
  }

  /**
   * Schema.org markup, and the registration line, appear only with the toggle.
   *
   * The registration number is the reason this matters beyond SEO: it is
   * rendered twice — as taxID inside the LD+JSON and as a visible span — and
   * both are gated on the same toggle, so switching Schema.org off must remove
   * the visible line too, not just the structured data.
   */
  public function testSchemaOrgMarkup(): void {
    $assert = $this->assertSession();

    // Schema.org defaults to on (CopyrightBlock::defaultConfiguration()).
    $this->configureBlock(['copyright__schema_org_enabled_on' => FALSE]);
    $this->drupalGet('user/login');
    $assert->elementNotExists('css', 'script[type="application/ld+json"]');

    $this->configureBlock([
      'copyright__schema_org_enabled_on' => TRUE,
      'copyright__schema_org_type' => 'Corporation',
      'copyright__business_registration' => 'REG-12345',
    ]);
    $this->drupalGet('user/login');

    // Decoded, not pattern-matched: the template escapes every value with
    // Twig's e('js'), so the raw text is full of \uXXXX sequences even for a
    // plain ASCII site name. What has to hold is the parsed data a search
    // engine sees, which is also the only thing worth pinning.
    $ldJson = (string) $this->getSession()->getPage()
      ->find('css', 'script[type="application/ld+json"]')
      ?->getText();
    $data = json_decode($ldJson, TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertSame('https://schema.org', $data['@context']);
    $this->assertSame('Corporation', $data['@type']);
    $this->assertSame(self::SITE_NAME, $data['name']);
    $this->assertSame('REG-12345', $data['taxID']);
    // The URL is the site's, never the developer's.
    $this->assertSame($this->baseUrl, $data['url']);
    $assert->elementTextEquals(
      'css',
      '.apex-copyright-block__registration',
      'REG-12345',
    );

    // Toggle off: both renderings go, even though the value is still stored.
    $this->configureBlock(['copyright__schema_org_enabled_on' => FALSE]);
    $this->drupalGet('user/login');
    $assert->elementNotExists('css', 'script[type="application/ld+json"]');
    $assert->elementNotExists('css', '.apex-copyright-block__registration');
    $assert->pageTextNotContains('REG-12345');
  }

  /**
   * The formatted branding field replaces the simple fields and the (c) line.
   *
   * The block offers two mutually exclusive branding modes. build() honors
   * the toggle by reading only the active branch, and suppresses the copyright
   * line when the formatted field has content so the footer does not show the
   * same statement twice. Both halves are asserted with the inactive branch
   * still populated, because that is the state the toggle has to survive.
   */
  public function testFormattedBrandingReplacesTheSimpleFields(): void {
    $assert = $this->assertSession();

    FilterFormat::create([
      'format' => 'apex_copyright_test',
      'name' => 'APEX copyright test',
      'filters' => [],
    ])->save();

    $this->configureBlock([
      'copyright__use_formatted_on' => TRUE,
      'copyright__formatted_text' => [
        'value' => '<em>Built by Flash Web Center</em>',
        'format' => 'apex_copyright_test',
      ],
      'copyright__powered_by_text' => 'Powered by APEX',
      'copyright__developer_name' => 'Agency',
      // No URL, so the name renders as plain text rather than a new-tab link.
      'copyright__developer_url' => '',
    ]);
    $this->drupalGet('user/login');

    $assert->elementExists('css', '.apex-copyright-block--branding-formatted');
    $assert->elementExists(
      'css',
      '.apex-copyright-block__branding-formatted em',
    );
    $assert->pageTextContains('Built by Flash Web Center');
    // The simple fields are stored but must not render alongside it.
    $assert->elementNotExists('css', '.apex-copyright-block__powered-by');
    $assert->elementNotExists('css', '.apex-copyright-block__developer');
    // The (c) line is suppressed so the footer states it once.
    $assert->elementNotExists('css', '.apex-copyright-block__text');

    // Toggle on but empty: nothing replaces the line, so the line comes back.
    $this->configureBlock([
      'copyright__formatted_text' => [
        'value' => '',
        'format' => 'apex_copyright_test',
      ],
    ]);
    $this->drupalGet('user/login');
    $assert->elementExists('css', '.apex-copyright-block__text');
    $assert->elementNotExists('css', '.apex-copyright-block__branding-formatted');

    // Toggle off: the simple branch renders and the formatted one does not.
    $this->configureBlock([
      'copyright__use_formatted_on' => FALSE,
      'copyright__formatted_text' => [
        'value' => '<em>Built by Flash Web Center</em>',
        'format' => 'apex_copyright_test',
      ],
    ]);
    $this->drupalGet('user/login');
    $assert->elementTextEquals(
      'css',
      '.apex-copyright-block__powered-by',
      'Powered by APEX',
    );
    $assert->elementTextEquals(
      'css',
      '.apex-copyright-block__developer',
      'Agency',
    );
    $assert->elementNotExists('css', '.apex-copyright-block__branding-formatted');
    $assert->pageTextNotContains('Built by Flash Web Center');
  }

  /**
   * Overwrites the given settings on the placed block and saves it.
   *
   * @param array<string, mixed> $settings
   *   Block plugin settings to change; every other setting is kept.
   */
  private function configureBlock(array $settings): void {
    $this->block
      ->set('settings', $settings + $this->block->get('settings'))
      ->save();
  }

  /**
   * Builds a legal-link row in the shape the block stores.
   *
   * @param string $type
   *   The link type ID from LinkTypeRegistryInterface::DEFAULT_TYPES.
   * @param string $label
   *   The link label.
   * @param string $url
   *   The link URL or path.
   * @param int $weight
   *   The sort weight.
   * @param array<string, bool> $overrides
   *   Optional 'enabled' / 'new_tab' overrides; both default to their
   *   most common value (enabled, same tab).
   *
   * @return array{type: string, label: string, url: string, weight: int, enabled: bool, new_tab: bool}
   *   The stored link row.
   */
  private function link(
    string $type,
    string $label,
    string $url,
    int $weight,
    array $overrides = [],
  ): array {
    return [
      'type' => $type,
      'label' => $label,
      'url' => $url,
      'weight' => $weight,
      'enabled' => $overrides['enabled'] ?? TRUE,
      'new_tab' => $overrides['new_tab'] ?? FALSE,
    ];
  }

  /**
   * Resolves the configured copyright text the way the block does.
   *
   * Derived from the stored template rather than restating it, so the default
   * copyright string keeps its single owner in CopyrightBlock.
   *
   * @param string $year
   *   The expected year or year range.
   * @param string $name
   *   The expected organization or site name.
   *
   * @return string
   *   The expected rendered copyright line.
   */
  private function expectedLine(string $year, string $name): string {
    $settings = $this->block->get('settings');

    return str_replace(
      ['%year%', '%site_name%'],
      [$year, $name],
      (string) $settings['copyright__text'],
    );
  }

}
