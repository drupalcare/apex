<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_toast\Functional;

use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The runtime half: one preprocess hook, and what it hands to two clients.
 *
 * `ApexToastHooks::preprocessStatusMessages()` runs only when core's
 * `status_messages` theme hook renders, so it is a property of an assembled
 * page; a test that calls it with an array proves nothing about whether the
 * library and settings reach the response.
 *
 * Two clients sit on the far side of that hook:
 *   1. `js/apex-toast.js` reads `drupalSettings.apex_toast`, whose values have
 *      been through `ToastSettingsBuilder` (an allowlist for the two strings,
 *      a clamp for the two numbers). Theme settings are not validated against
 *      schema constraints on save, so config written by import, drush or a
 *      recipe reaches the builder unchecked; the guards are pinned here by
 *      storing values the form would refuse.
 *   2. `apex_theme`'s `status-messages.html.twig` reads `apex_toast_enabled`
 *      and hides the server-rendered message list; losing it renders every
 *      message twice, inverting it hides messages from no-JavaScript users.
 *
 * `apex_toast_position` is set by the hook but read by nothing (the template
 * uses only the boolean, the JS reads position from `drupalSettings`);
 * `testThePositionReachesTheClientOnlyThroughDrupalSettings()` states that as
 * it is today.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_toast')]
#[RunTestsInSeparateProcesses]
final class ToastAttachmentTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_toast'];

  /**
   * The feature toggle, as the subscriber, the builder and the schema name it.
   */
  private const TOGGLE = 'toast__enabled_on';

  /**
   * The drupalSettings branch the JavaScript reads.
   */
  private const PAYLOAD = 'apex_toast';

  /**
   * The account used to provoke a status message on a front-end page.
   */
  private UserInterface $messageUser;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->messageUser = $this->drupalCreateUser();
  }

  /**
   * Nothing is attached while the toggle is off, on a page that has messages.
   *
   * Asserted on a page where the hook definitely runs, so a pass can only mean
   * the toggle held.
   */
  public function testNothingIsAttachedWhileTheToggleIsOff(): void {
    $this->setToggle(FALSE);
    $this->visitAPageWithAMessage();

    $this->assertArrayNotHasKey(self::PAYLOAD, $this->getDrupalSettings());
    $this->assertSame([], $this->moduleAssetUrls());
    $this->assertSession()
      ->elementNotExists('css', '[data-drupal-messages].visually-hidden');
  }

  /**
   * Nothing is attached on a page with no messages, even with the toggle on.
   *
   * The performance property: core does not render `status_messages` when the
   * request carries no message, so the library ships only when needed. Moving
   * the attach to page attachments would keep every other assertion here green
   * while adding a stylesheet and script to every page.
   */
  public function testNothingIsAttachedOnAPageWithNoMessages(): void {
    $this->setToggle(TRUE);
    $this->drupalGet('<front>');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', '[data-drupal-messages]');
    $this->assertArrayNotHasKey(self::PAYLOAD, $this->getDrupalSettings());
    $this->assertSame([], $this->moduleAssetUrls());
  }

  /**
   * With the toggle on, the library, the payload and the theme contract arrive.
   *
   * One test, because the three are one event: the hook runs or it does not.
   * The payload's values are asserted separately.
   */
  public function testTheToggleAttachesTheLibraryThePayloadAndHidesTheList(): void {
    $this->setToggle(TRUE);
    $this->visitAPageWithAMessage();

    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $this->assertNotEmpty(
      $this->moduleAssetUrls(),
      'The toast library did not reach the response.',
    );
    $this->assertSame(
      ['position', 'delay', 'maxVisible', 'animation'],
      array_keys($this->payload()),
      'The payload no longer matches the contract js/apex-toast.js reads.',
    );
    // The theme's half: the server-rendered list stays in the DOM (for
    // no-JavaScript users) but hidden, so messages are not shown twice.
    $assert->elementExists('css', '[data-drupal-messages].visually-hidden');
  }

  /**
   * An unset config yields exactly the defaults the schema declares.
   *
   * The builder's fallbacks are only observable in the payload, and nothing at
   * runtime reads the schema; asserting against the schema file closes the
   * drift loop that ToastSettingsFormTest opens.
   */
  public function testAnUnsetConfigYieldsTheSchemaDefaults(): void {
    $this->setToggle(TRUE);
    $this->visitAPageWithAMessage();

    $defaults = $this->schemaDefaults();
    $this->assertSame(
      [
        'position' => $defaults['toast__position_value'],
        'delay' => $defaults['toast__delay_value'],
        'maxVisible' => $defaults['toast__max_visible_value'],
        'animation' => $defaults['toast__animation_value'],
      ],
      $this->payload(),
      'The builder fallbacks and the schema defaults have drifted.',
    );
  }

  /**
   * Out-of-range numbers stored behind the form's back are clamped.
   *
   * `#min`/`#max` are a browser courtesy; the clamp is the guard. Both ends of
   * each schema `Range` are exercised, since a clamp fails asymmetrically when
   * one bound is dropped.
   */
  public function testOutOfRangeNumbersAreClampedForTheClient(): void {
    $ranges = $this->schemaRanges();
    $this->setToggle(TRUE);
    $this->setValues([
      'toast__delay_value' => 999999,
      'toast__max_visible_value' => 99,
    ]);
    $this->visitAPageWithAMessage();

    $payload = $this->payload();
    $this->assertSame($ranges['toast__delay_value']['max'], $payload['delay']);
    $this->assertSame(
      $ranges['toast__max_visible_value']['max'],
      $payload['maxVisible'],
    );

    $this->setValues([
      'toast__delay_value' => -5000,
      'toast__max_visible_value' => 0,
    ]);
    $this->visitAPageWithAMessage();

    $payload = $this->payload();
    $this->assertSame($ranges['toast__delay_value']['min'], $payload['delay']);
    $this->assertSame(
      $ranges['toast__max_visible_value']['min'],
      $payload['maxVisible'],
    );
  }

  /**
   * Values outside the schema's Choice lists fall back to the defaults.
   *
   * The two strings reach the client as CSS class names
   * (`apex-toast-container--{position}`, `apex-toast--{animation}-enter`), so
   * the allowlist is the trust boundary for untrusted config.
   */
  public function testValuesOutsideTheChoiceListsFallBackToTheDefaults(): void {
    $defaults = $this->schemaDefaults();
    $this->setToggle(TRUE);
    $this->setValues([
      'toast__position_value' => 'middle-of-nowhere',
      'toast__animation_value' => 'explode',
    ]);
    $this->visitAPageWithAMessage();

    $payload = $this->payload();
    $this->assertSame($defaults['toast__position_value'], $payload['position']);
    $this->assertSame(
      $defaults['toast__animation_value'],
      $payload['animation'],
    );
  }

  /**
   * A configured position reaches the client only through drupalSettings.
   *
   * The `apex_toast_position` template variable has no consumer: the position
   * is nowhere in the served markup, because the JavaScript builds the
   * container from `drupalSettings` after load. If a change starts rendering
   * the position server-side this turns red, which is the moment to decide
   * which statement owns it.
   */
  public function testThePositionReachesTheClientOnlyThroughDrupalSettings(): void {
    $this->setToggle(TRUE);
    $this->setValues(['toast__position_value' => 'top-start']);
    $this->visitAPageWithAMessage();

    $this->assertSame('top-start', $this->payload()['position']);
    $this->assertSession()
      ->elementNotExists('css', '[class*="apex-toast-container"]');
    $this->assertSession()
      ->elementNotExists('css', '[data-apex-toast-position]');
  }

  /**
   * Provokes a status message on a page rendered by the APEX theme.
   *
   * It has to be a front-end route: the hook reads the active theme's
   * settings, and an admin theme owns no `toast__*` key. The password-reset
   * form is the cheapest anonymous front-end route that ends on a message.
   */
  private function visitAPageWithAMessage(): void {
    $this->drupalGet('user/password');
    $this->submitForm(
      ['name' => $this->messageUser->getAccountName()],
      'Submit',
    );
    $this->assertSession()->elementExists('css', '[data-drupal-messages]');
  }

  /**
   * Sets the feature toggle and clears everything that caches its effect.
   *
   * @param bool $on
   *   Whether toast notifications are enabled.
   */
  private function setToggle(bool $on): void {
    $this->setValues([self::TOGGLE => $on]);
  }

  /**
   * Writes theme settings directly, bypassing the form.
   *
   * @param array<string, mixed> $values
   *   Settings keyed by their `toast__*` name.
   */
  private function setValues(array $values): void {
    $settings = $this->config('apex_theme.settings');
    foreach ($values as $key => $value) {
      if (!is_string($key)) {
        continue;
      }
      $settings->set($key, $value);
    }
    $settings->save();
    $this->resetAll();
  }

  /**
   * Reads the module's drupalSettings payload out of the rendered page.
   *
   * @return array<string, mixed>
   *   The `apex_toast` settings branch.
   */
  private function payload(): array {
    $settings = $this->getDrupalSettings();
    $this->assertArrayHasKey(
      self::PAYLOAD,
      $settings,
      'The toast payload is missing from the page.',
    );

    return $settings[self::PAYLOAD];
  }

  /**
   * Every stylesheet and script URL on the page that belongs to this module.
   *
   * The library name never appears in the response, so the attachment is
   * asserted on the resolved asset files.
   *
   * @return list<string>
   *   Asset URLs, in document order.
   */
  private function moduleAssetUrls(): array {
    $urls = [];
    $page = $this->getSession()->getPage();

    foreach ($page->findAll('css', 'link[rel="stylesheet"]') as $link) {
      $urls[] = (string) $link->getAttribute('href');
    }
    foreach ($page->findAll('css', 'script[src]') as $script) {
      $urls[] = (string) $script->getAttribute('src');
    }

    return array_values(array_filter(
      $urls,
      static fn (string $url): bool => str_contains($url, 'apex_toast'),
    ));
  }

  /**
   * The module's own config schema, decoded.
   *
   * @return array<string, mixed>
   *   The mapping under the single top-level schema key.
   */
  private function schema(): array {
    $file = dirname(__DIR__, 3) . '/config/schema/apex_toast.schema.yml';
    $schema = Yaml::decode((string) file_get_contents($file));
    $mapping = $schema[(string) array_key_first($schema)]['mapping'] ?? [];
    $this->assertNotEmpty($mapping, 'The schema defines no mapping.');

    return $mapping;
  }

  /**
   * Every declared default, keyed by field name.
   *
   * @return array<string, mixed>
   *   The `default_value` of each mapped key.
   */
  private function schemaDefaults(): array {
    $defaults = [];
    foreach ($this->schema() as $key => $definition) {
      $defaults[$key] = $definition['default_value'] ?? NULL;
    }

    return $defaults;
  }

  /**
   * Every declared `Range` constraint, keyed by field name.
   *
   * @return array<string, array{min: int, max: int}>
   *   The bounds of each ranged key.
   */
  private function schemaRanges(): array {
    $ranges = [];
    foreach ($this->schema() as $key => $definition) {
      $range = $definition['constraints']['Range'] ?? NULL;
      if (is_array($range)) {
        $ranges[$key] = [
          'min' => (int) $range['min'],
          'max' => (int) $range['max'],
        ];
      }
    }
    $this->assertNotEmpty($ranges, 'The schema declares no ranges.');

    return $ranges;
  }

}
