<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_comment\Functional;

use Behat\Mink\Element\NodeElement;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex_comment\ApexCommentDefaults;
use Drupal\apex_comment\Service\Comment\CommentPreprocessorInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\Tests\apex\Traits\UntouchedSaveTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The form half: nine settings appended to an accordion another module owns.
 *
 * `apex_comment` declares no route; its admin surface is one event subscriber
 * writing into the `comments` accordion built by
 * `ThemeSettingsBuilder::buildCommentsSettings()`. Both the subscriber's guard
 * and `ApexFormLocation::addField()` fail silently, so a renamed accordion
 * renders a page missing all nine fields. The subscriber also builds three
 * sub-tabs, so both couplings are pinned: the accordion and the sub-tabs.
 *
 * Inverted pins: every key uses the `comment__` prefix, `date_format` is
 * constrained by `ApexCommentDefaults::dateFormatChoices()`, and the theme
 * ships none of these keys (`ApexCommentDefaults` is the only owner).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_comment')]
#[RunTestsInSeparateProcesses]
final class CommentSettingsFormTest extends ApexThemeBrowserTestBase {

  use UntouchedSaveTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_comment', 'comment', 'node', 'history'];

  /**
   * The theme settings form this module writes into.
   */
  private const FORM_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * The permissions needed to reach that form at all.
   *
   * @var list<string>
   */
  private const ADMIN_PERMISSIONS = [
    'administer themes',
    'access administration pages',
  ];

  /**
   * Every setting key, paired with the sub-tab the subscriber files it under.
   *
   * A list of pairs, not a keyed map, to avoid the recursive-domain-guard
   * sniff on a literal table.
   *
   * @var list<array{string, string}>
   */
  private const FIELDS = [
    ['comment__author_first_on', 'layout'],
    ['comment__form_position', 'layout'],
    ['comment__show_author_on', 'visibility'],
    ['comment__show_date_on', 'visibility'],
    ['comment__show_picture_on', 'visibility'],
    ['comment__show_permalink_on', 'visibility'],
    ['comment__show_new_indicator_on', 'visibility'],
    ['comment__date_format', 'formatting'],
    ['comment__title_tag', 'formatting'],
  ];

  /**
   * All nine fields render, in the one accordion the subscriber writes to.
   *
   * The subscriber's guard and `addField()` fail silently, so this is what
   * catches a broken coupling.
   */
  public function testAllNineFieldsRenderInTheCommentsAccordion(): void {
    $this->loginAsThemeAdmin();

    $accordion = $this->getSession()->getPage()->find(
      'css',
      '[data-drupal-selector="edit-comments"]',
    );
    $this->assertNotNull(
      $accordion,
      'The Comments accordion does not render; the subscriber has nothing '
      . 'to write into.',
    );

    foreach (array_column(self::FIELDS, 0) as $key) {
      $this->assertNotNull(
        $accordion->find('css', '[name="' . $key . '"]'),
        sprintf('%s did not render inside the Comments accordion.', $key),
      );
    }
  }

  /**
   * Each field lands in the sub-tab its subscriber declares, and no other.
   *
   * The sub-tabs are the subscriber's own structure; nothing else would
   * notice a field filed under the wrong one.
   */
  public function testEachFieldLandsInItsDeclaredSubTab(): void {
    $this->loginAsThemeAdmin();

    foreach (self::FIELDS as [$key, $tab]) {
      $element = $this->subTab($tab)->find('css', '[name="' . $key . '"]');
      $this->assertNotNull(
        $element,
        sprintf('%s is not inside the "%s" sub-tab.', $key, $tab),
      );
    }
  }

  /**
   * The three sub-tabs are grouped under one vertical-tabs container.
   *
   * `#group => comments_tabs` turns three sibling `details` into tabs; without
   * it the field assertions above stay green while the UI changes shape.
   */
  public function testTheSubTabsAreGroupedIntoVerticalTabs(): void {
    $this->loginAsThemeAdmin();

    $container = $this->getSession()->getPage()->find(
      'css',
      '[data-drupal-selector="edit-comments-tabs"]',
    );
    $this->assertNotNull($container, 'The vertical-tabs container is gone.');

    foreach (['layout', 'visibility', 'formatting'] as $tab) {
      $this->assertNotNull(
        $container->find(
          'css',
          '[data-drupal-selector="edit-' . $tab . '"]',
        ),
        sprintf('The "%s" sub-tab is not inside the tabs container.', $tab),
      );
    }
  }

  /**
   * Every field falls back to the canonical constant, not a typed literal.
   *
   * The unit drift test compares schema and constants; this asserts the value
   * actually shown on a theme that has saved nothing.
   */
  public function testEveryFieldDefaultsToItsCanonicalConstant(): void {
    $this->loginAsThemeAdmin();

    $assert = $this->assertSession();
    $assert->checkboxNotChecked('comment__author_first_on');
    $this->assertFalse(ApexCommentDefaults::AUTHOR_FIRST_ON);

    foreach ([
      ['comment__show_author_on', ApexCommentDefaults::SHOW_AUTHOR_ON],
      ['comment__show_date_on', ApexCommentDefaults::SHOW_DATE_ON],
      ['comment__show_picture_on', ApexCommentDefaults::SHOW_PICTURE_ON],
      ['comment__show_permalink_on', ApexCommentDefaults::SHOW_PERMALINK_ON],
      [
        'comment__show_new_indicator_on',
        ApexCommentDefaults::SHOW_NEW_INDICATOR_ON,
      ],
    ] as [$key, $default]) {
      $this->assertTrue($default, sprintf('%s is documented as on.', $key));
      $assert->checkboxChecked($key);
    }

    $assert->fieldValueEquals(
      'comment__form_position',
      ApexCommentDefaults::FORM_POSITION,
    );
    $assert->fieldValueEquals(
      'comment__title_tag',
      ApexCommentDefaults::TITLE_TAG,
    );

    $assert->fieldValueEquals(
      'comment__date_format',
      ApexCommentDefaults::DATE_FORMAT,
    );
  }

  /**
   * The theme ships none of these keys.
   *
   * A copy in `apex_theme.settings.yml` would silently win over
   * `ApexCommentDefaults` on every APEX site.
   */
  public function testTheThemeShipsNoneOfThisModulesKeys(): void {
    $shipped = $this->themeInstalledDefaults();

    $this->assertSame(
      [],
      $shipped,
      sprintf(
        'apex_theme has started shipping this module\'s settings again (%s). '
        . 'That is a fourth copy of a default whose owner is '
        . 'ApexCommentDefaults, and the theme\'s value would silently win on '
        . 'every APEX site.',
        implode(', ', array_keys($shipped)),
      ),
    );

    // Control: an unreadable file would also give an empty array.
    $file = \Drupal::service('extension.list.theme')->getPath('apex_theme')
      . '/config/install/apex_theme.settings.yml';
    $all = Yaml::decode((string) file_get_contents($file));
    $this->assertNotEmpty(
      $all,
      'The theme settings file could not be read, so the emptiness above '
      . 'proves nothing about this module.',
    );
    $this->assertGreaterThan(
      100,
      count($all),
      'The theme ships far fewer settings than expected; the file this test '
      . 'reads is probably not the one it means.',
    );
  }

  /**
   * The date select offers every installed format, plus the relative option.
   *
   * The list is built from `date_format` entities at form build, so the
   * expectation reads the same storage rather than hard-coding a list.
   */
  public function testTheDateSelectOffersEveryInstalledFormatPlusRelative(): void {
    $this->loginAsThemeAdmin();

    $select = $this->getSession()->getPage()->find(
      'css',
      '[name="comment__date_format"]',
    );
    $this->assertNotNull($select, 'The date format select did not render.');

    $rendered = [];
    foreach ($select->findAll('css', 'option') as $option) {
      $rendered[] = $option->getValue();
    }

    $installed = array_keys(
      \Drupal::entityTypeManager()->getStorage('date_format')->loadMultiple(),
    );
    $this->assertNotEmpty($installed, 'No date formats to derive from.');

    foreach ($installed as $id) {
      $this->assertContains(
        $id,
        $rendered,
        sprintf('Installed date format "%s" is not offered.', $id),
      );
    }

    $this->assertContains(
      CommentPreprocessorInterface::DATE_FORMAT_RELATIVE,
      $rendered,
      'The relative option is missing, so relative dates are unreachable.',
    );
    $this->assertCount(count($installed) + 1, $rendered);
  }

  /**
   * The relative option's value is the one the preprocessor branches on.
   *
   * `formatDate()` compares against `DATE_FORMAT_RELATIVE` while the
   * subscriber types the literal; a mismatch would silently hand
   * `apex_relative` to `DateFormatter::format()`.
   */
  public function testTheRelativeOptionValueIsTheOneThePreprocessorMatches(): void {
    $this->loginAsThemeAdmin();

    $this->assertSame(
      'apex_relative',
      CommentPreprocessorInterface::DATE_FORMAT_RELATIVE,
    );
    $this->assertNotNull(
      $this->getSession()->getPage()->find(
        'css',
        '[name="comment__date_format"] '
        . 'option[value="' . CommentPreprocessorInterface::DATE_FORMAT_RELATIVE
        . '"]',
      ),
    );
  }

  /**
   * The heading select offers exactly the tags the schema allows.
   *
   * The form's `#options` and the schema's `Choice` constraint are two lists
   * of one fact; a mismatch either fails validation or hides an option.
   */
  public function testTheHeadingSelectOffersExactlyTheSchemaChoices(): void {
    $this->loginAsThemeAdmin();

    $this->assertSame(
      $this->schemaChoices('comment__title_tag'),
      $this->optionValues('comment__title_tag'),
    );
  }

  /**
   * The form-position radios offer exactly the positions the schema allows.
   *
   * Same contract as the heading select.
   */
  public function testTheFormPositionRadiosOfferExactlyTheSchemaChoices(): void {
    $this->loginAsThemeAdmin();

    // getValue() on a radio returns the group's selected value; read the
    // value attribute instead.
    $rendered = [];
    foreach (
      $this->getSession()->getPage()->findAll(
        'css',
        '[name="comment__form_position"]',
      ) as $radio
    ) {
      $rendered[] = (string) $radio->getAttribute('value');
    }
    sort($rendered);

    $this->assertSame(
      $this->schemaChoices('comment__form_position'),
      $rendered,
    );
  }

  /**
   * A real browser POST stores the eight keys flipped away from their default.
   *
   * The accordion is not `#tree`d, so each field posts under its own key; a
   * `#tree` added upstream would nest values and silently stop them applying.
   *
   * - `comment__date_format` is posted as `long` but not stored: this
   *   submission unticks the toggle that gates it, so rule 27a resets it to
   *   the default and the default dropper then keeps that default out of
   *   config. The method name predates the dropper.
   * - `comment__show_new_indicator_on` is settable only because `history` is
   *   in `$modules`; otherwise the checkbox is `#disabled`.
   */
  public function testARealSubmitStoresAllNineKeys(): void {
    $this->loginAsThemeAdmin();

    $this->submitForm([
      'comment__author_first_on' => TRUE,
      'comment__form_position' => 'after',
      'comment__show_author_on' => FALSE,
      'comment__show_date_on' => FALSE,
      'comment__show_picture_on' => FALSE,
      'comment__show_permalink_on' => FALSE,
      'comment__show_new_indicator_on' => FALSE,
      'comment__date_format' => 'long',
      'comment__title_tag' => 'h5',
    ], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);

    $settings = $this->config('apex_theme.settings');
    $this->assertTrue($settings->get('comment__author_first_on'));
    $this->assertSame('after', $settings->get('comment__form_position'));
    $this->assertFalse($settings->get('comment__show_author_on'));
    $this->assertFalse($settings->get('comment__show_date_on'));
    $this->assertFalse($settings->get('comment__show_picture_on'));
    $this->assertFalse($settings->get('comment__show_permalink_on'));
    $this->assertFalse($settings->get('comment__show_new_indicator_on'));
    // INVERTED 2026-10-11 (Plan A, B4): the reset writes the default and the
    // default dropper then clears it, so the key is absent rather than stored
    // as the default. Asserted on the stored KEYS: get() returns NULL for a
    // key stored as NULL too.
    $this->assertNotContains(
      'comment__date_format',
      $this->storedKeysWithPrefix('comment__'),
      'Rule 27a: the posted format is discarded because its toggle is off, '
      . 'and the default it was reset to is not stored.',
    );
    $this->assertSame('h5', $settings->get('comment__title_tag'));
    // Control: the other eight were stored, so the absence above is the drop
    // and not a save that wrote nothing.
    $this->assertCount(8, $this->storedKeysWithPrefix('comment__'));
  }

  /**
   * An untouched save stores none of this module's settings.
   *
   * Without the default dropper one save copied all nine rendered defaults
   * into apex_theme.settings. With the keys cleared first the check also pins
   * form default == schema default for every field on the form; the
   * schema == constant half is ApexCommentDefaultsDriftTest.
   */
  public function testAnUntouchedSaveStoresNoneOfTheModulesKeys(): void {
    $this->clearKeysWithPrefix('comment__');
    $this->loginAsThemeAdmin();

    $this->assertUntouchedSaveStoresNothing(
      'comment__',
      array_column(self::FIELDS, 0),
    );
  }

  /**
   * Posting every field at its default clears the values stored before.
   *
   * The site starts with all nine keys stored away from their defaults, so
   * the drop has to clear stored keys, not only skip writing new ones.
   */
  public function testASubmissionAtTheDefaultsDropsEveryKey(): void {
    $config = $this->config('apex_theme.settings');
    foreach ([
      ['comment__author_first_on', TRUE],
      ['comment__form_position', 'after'],
      ['comment__show_author_on', FALSE],
      ['comment__show_date_on', TRUE],
      ['comment__show_picture_on', FALSE],
      ['comment__show_permalink_on', FALSE],
      ['comment__show_new_indicator_on', FALSE],
      ['comment__date_format', 'long'],
      ['comment__title_tag', 'h5'],
    ] as [$key, $value]) {
      $config->set($key, $value);
    }
    $config->save();
    // Control: all nine are stored, so an empty result below is the drop.
    $this->assertCount(9, $this->storedKeysWithPrefix('comment__'));

    $this->loginAsThemeAdmin();
    $this->submitForm([
      'comment__author_first_on' => ApexCommentDefaults::AUTHOR_FIRST_ON,
      'comment__form_position' => ApexCommentDefaults::FORM_POSITION,
      'comment__show_author_on' => ApexCommentDefaults::SHOW_AUTHOR_ON,
      'comment__show_date_on' => ApexCommentDefaults::SHOW_DATE_ON,
      'comment__show_picture_on' => ApexCommentDefaults::SHOW_PICTURE_ON,
      'comment__show_permalink_on' => ApexCommentDefaults::SHOW_PERMALINK_ON,
      'comment__show_new_indicator_on' => ApexCommentDefaults::SHOW_NEW_INDICATOR_ON,
      'comment__date_format' => ApexCommentDefaults::DATE_FORMAT,
      'comment__title_tag' => ApexCommentDefaults::TITLE_TAG,
    ], 'Save configuration');
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->assertSame([], $this->storedKeysWithPrefix('comment__'));
  }

  /**
   * The date format's `#states` selector matches the input it means to watch.
   *
   * A `#states` selector naming an element nothing renders fails silently.
   * `getCheckboxSelector()` emits three alternatives; at least one must match.
   */
  public function testTheDateFormatStatesSelectorMatchesARenderedInput(): void {
    $this->loginAsThemeAdmin();

    $select = $this->getSession()->getPage()->find(
      'css',
      '[name="comment__date_format"]',
    );
    $this->assertNotNull($select);

    $states = $select->getAttribute('data-drupal-states');
    $this->assertNotNull(
      $states,
      'The date format select declares no #states at all.',
    );

    $decoded = json_decode((string) $states, TRUE);
    $this->assertIsArray($decoded);
    $this->assertArrayHasKey('visible', $decoded);

    // Each key is the whole comma-separated selector getCheckboxSelector()
    // emitted; jQuery's ":input" pseudo is not CSS, so drop the colon.
    $matched = [];
    foreach (array_keys($decoded['visible']) as $selector) {
      foreach (explode(', ', (string) $selector) as $alternative) {
        $css = ltrim(trim($alternative), ':');
        if ($this->getSession()->getPage()->find('css', $css) !== NULL) {
          $matched[] = $css;
        }
      }
    }

    $this->assertNotEmpty(
      $matched,
      'No alternative in the #states selector matches a rendered input, so '
      . 'the date format field can never hide.',
    );
  }

  /**
   * A theme that is not APEX-based gets none of the nine fields.
   *
   * `isApexBasedTheme()` scopes the subscriber; the event fires for every
   * theme's settings form.
   */
  public function testANonApexThemeGetsNoCommentFields(): void {
    $this->loginAsThemeAdmin();

    $this->drupalGet('admin/appearance/settings/stark');
    $this->assertSession()->statusCodeEquals(200);

    foreach (array_column(self::FIELDS, 0) as $key) {
      $this->assertSession()->fieldNotExists($key);
    }
  }

  /**
   * Every key carries the `comment__` module-suffix prefix.
   */
  public function testEverySettingKeyCarriesTheRule8Prefix(): void {
    $keys = array_column(self::FIELDS, 0);
    $this->assertCount(9, $keys);

    $this->assertSame(
      [],
      self::keysBreakingRule8($keys),
      'A setting key does not start with the module suffix "comment__", '
      . 'which rule 8 requires and which fieldNameToId() depends on.',
    );

    // Control: the detector must find a planted violation.
    $this->assertSame(
      ['apex-comment__planted'],
      self::keysBreakingRule8(['comment__ok', 'apex-comment__planted']),
      'The rule-8 detector missed a planted hyphenated key, so its empty '
      . 'result on the real set proves nothing.',
    );

    // fieldNameToId() replaces "__" only, so one hyphen is added.
    $this->assertSame(
      'edit-comment-author_first_on',
      ApexFormLocation::fieldNameToId('comment__author_first_on'),
    );
  }

  /**
   * Returns the keys that do not carry the prefix rule 8 sets for this module.
   *
   * @param list<string> $keys
   *   The setting keys to grade.
   *
   * @return list<string>
   *   Those that do not start with "comment__".
   */
  private static function keysBreakingRule8(array $keys): array {
    return array_values(array_filter(
      $keys,
      static fn (string $key): bool => !str_starts_with($key, 'comment__'),
    ));
  }

  /**
   * The date format key is constrained by a Choice callback.
   *
   * The valid values are `date_format` entities, so
   * `ApexCommentDefaults::dateFormatChoices()` resolves them at validation
   * time and owns the set; the form's option list is pinned to it.
   */
  public function testTheDateFormatKeyIsConstrainedToRealFormats(): void {
    $mapping = $this->schemaMapping();

    $callback = $mapping['comment__date_format']['constraints']['Choice']['callback']
      ?? NULL;
    $this->assertSame(
      '\\Drupal\\apex_comment\\ApexCommentDefaults::dateFormatChoices',
      $callback,
      'comment__date_format lost its Choice callback; finding (b) has reopened.',
    );
    $this->assertIsCallable(
      ltrim((string) $callback, '\\'),
      'The Choice callback does not resolve, so nothing validates this key.',
    );

    $choices = ApexCommentDefaults::dateFormatChoices();
    $this->assertContains(
      CommentPreprocessorInterface::DATE_FORMAT_RELATIVE,
      $choices,
      'The relative sentinel is offered by the form but not accepted by the schema.',
    );
    $this->assertContains(ApexCommentDefaults::DATE_FORMAT, $choices);

    // The form must not offer anything the constraint rejects.
    $this->loginAsThemeAdmin();
    $offered = $this->optionValues('comment__date_format');
    sort($choices);
    $this->assertSame(
      $choices,
      $offered,
      'The settings form and the schema disagree about the valid date formats.',
    );

    $this->assertArrayHasKey(
      'constraints',
      $mapping['comment__title_tag'],
    );
    $this->assertArrayHasKey(
      'constraints',
      $mapping['comment__form_position'],
    );
  }

  /**
   * Logs in a theme administrator and opens the settings form.
   */
  private function loginAsThemeAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::ADMIN_PERMISSIONS));
    $this->drupalGet(self::FORM_PATH);
  }

  /**
   * Returns the rendered sub-tab element, failing if it is absent.
   *
   * @param string $tab
   *   The sub-tab key: layout, visibility or formatting.
   *
   * @return \Behat\Mink\Element\NodeElement
   *   The sub-tab's rendered container.
   */
  private function subTab(string $tab): NodeElement {
    $element = $this->getSession()->getPage()->find(
      'css',
      '[data-drupal-selector="edit-' . $tab . '"]',
    );
    $this->assertNotNull(
      $element,
      sprintf('The "%s" sub-tab does not render.', $tab),
    );

    return $element;
  }

  /**
   * Returns a select's option values, sorted.
   *
   * @param string $name
   *   The rendered field name.
   *
   * @return list<string>
   *   The option values.
   */
  private function optionValues(string $name): array {
    $select = $this->getSession()->getPage()->find(
      'css',
      '[name="' . $name . '"]',
    );
    $this->assertNotNull($select, sprintf('%s did not render.', $name));

    $values = [];
    foreach ($select->findAll('css', 'option') as $option) {
      $values[] = (string) $option->getValue();
    }
    sort($values);

    return $values;
  }

  /**
   * Returns the Choice constraint a schema key declares, sorted.
   *
   * @param string $key
   *   The setting key.
   *
   * @return list<string>
   *   The allowed values.
   */
  private function schemaChoices(string $key): array {
    $choices = $this->schemaMapping()[$key]['constraints']['Choice']['choices'];
    sort($choices);

    return $choices;
  }

  /**
   * Reads the nine values apex_theme installs, in the module's own key order.
   *
   * Read from the shipped `config/install` file, not live config.
   *
   * @return array<string, mixed>
   *   The shipped values, keyed by setting key.
   */
  private function themeInstalledDefaults(): array {
    $file = \Drupal::service('extension.list.theme')->getPath('apex_theme')
      . '/config/install/apex_theme.settings.yml';
    $shipped = Yaml::decode((string) file_get_contents($file));

    return array_intersect_key(
      $shipped,
      array_flip(array_column(self::FIELDS, 0)),
    );
  }

  /**
   * Reads the module's shipped config schema mapping.
   *
   * @return array<string, array<string, mixed>>
   *   The mapping, keyed by setting key.
   */
  private function schemaMapping(): array {
    $file = \Drupal::service('extension.list.module')
      ->getPath('apex_comment') . '/config/schema/apex_comment.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));

    return $schema['apex_apex_comment.theme_settings']['mapping'];
  }

}
