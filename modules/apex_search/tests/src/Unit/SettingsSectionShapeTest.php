<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Unit;

use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex_search\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_search\Service\Search\SearchEngineDetectorInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormState;
use Drupal\Core\StringTranslation\TranslationInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The settings section is shaped like the others, and says when it is idle.
 *
 * 1. Vertical tabs inside the accordion, as in the eight sibling sections.
 * 2. With no usable engine, a message replaces the tabs: all six settings
 *    style markup only a Search API results page produces, so without one
 *    they are switches wired to nothing.
 *
 * The `#default_tab` assertion is the point: an id core never produced
 * silently falls back to pane 0 and looks correct.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
final class SettingsSectionShapeTest extends TestCase {

  /**
   * Runs the subscriber and returns the section it built.
   *
   * @param bool $active
   *   Whether the detector reports a usable search engine.
   * @param bool $engineInstalled
   *   Whether Search API itself is installed.
   *
   * @return array<string, mixed>
   *   The `search_results` section.
   */
  private function section(bool $active, bool $engineInstalled = TRUE): array {
    $engine = $this->createMock(SearchEngineDetectorInterface::class);
    $engine->method('isActive')->willReturn($active);
    $engine->method('isEngineInstalled')->willReturn($engineInstalled);

    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturn(NULL);

    $translation = $this->createMock(TranslationInterface::class);
    $translation->method('translateString')->willReturnCallback(
      static fn($string) => $string->getUntranslatedString(),
    );

    $subscriber = new ThemeSettingsSubscriber($settings, $engine);
    $subscriber->setStringTranslation($translation);

    $event = new ThemeSettingsFormEvent(
      ['apex_settings' => []],
      new FormState(),
      'apex_theme',
    );
    $subscriber->onThemeSettingsFormAlter($event);

    return $event->getForm()['apex_settings']['search_results'] ?? [];
  }

  /**
   * With a usable engine, the section is vertical tabs — not a flat list.
   */
  public function testItBuildsVerticalTabsWhenTheEngineIsUsable(): void {
    $section = $this->section(TRUE);

    $this->assertNotSame([], $section, 'Control: the section must be built.');
    $this->assertSame(
      'vertical_tabs',
      $section['search_tabs']['#type'] ?? NULL,
      'The section no longer uses vertical tabs, so it does not match the '
      . 'eight sibling sections on the same form.',
    );

    foreach (['results', 'empty_state', 'facets'] as $pane) {
      $this->assertSame('details', $section[$pane]['#type'] ?? NULL, sprintf(
        'Pane "%s" is missing or is not a details element.',
        $pane,
      ));
      $this->assertSame(
        'search_tabs',
        $section[$pane]['#group'] ?? NULL,
        sprintf('Pane "%s" is not grouped into the tabs, so it renders as a '
          . 'loose details element below them.', $pane),
      );
    }
  }

  /**
   * Every setting lives in exactly one pane, and none is left loose.
   *
   * A field at section level still saves but renders above the tabs, like a
   * rendering bug rather than a missing `#group`.
   */
  public function testEverySettingLivesInAPane(): void {
    $section = $this->section(TRUE);
    $panes = ['results', 'empty_state', 'facets'];

    $found = [];
    foreach ($panes as $pane) {
      foreach (array_keys($section[$pane]) as $key) {
        if (str_starts_with((string) $key, 'search__')) {
          $found[] = $key;
        }
      }
    }
    sort($found);

    $this->assertCount(6, $found, sprintf(
      'Expected all 6 settings inside panes, found %d (%s).',
      count($found),
      implode(', ', $found),
    ));

    $loose = array_filter(
      array_keys($section),
      static fn($k) => str_starts_with((string) $k, 'search__'),
    );
    $this->assertSame([], array_values($loose), sprintf(
      'These settings sit at section level instead of inside a pane, so they '
      . 'render above the tabs: %s',
      implode(', ', $loose),
    ));
  }

  /**
   * The default tab names an id the section actually declares.
   *
   * Core uses `#id` verbatim but derives one via Html::getUniqueId() when
   * absent, depending on enabled sub-modules, so a `#default_tab` naming a
   * derived path can aim at another pane or nothing while core falls back to
   * pane 0.
   */
  public function testTheDefaultTabNamesAnIdTheSectionDeclares(): void {
    $section = $this->section(TRUE);

    $defaultTab = $section['search_tabs']['#default_tab'] ?? NULL;
    $this->assertIsString($defaultTab, 'No #default_tab is set.');

    $declared = [];
    foreach (['results', 'empty_state', 'facets'] as $pane) {
      if (isset($section[$pane]['#id'])) {
        $declared[] = $section[$pane]['#id'];
      }
    }

    $this->assertContains($defaultTab, $declared, sprintf(
      '#default_tab is "%s" but no pane declares that #id (declared: %s). '
      . 'Core would derive an id instead, and the pointer would silently aim '
      . 'at nothing while the form still rendered pane 0.',
      $defaultTab,
      $declared === [] ? 'none' : implode(', ', $declared),
    ));
  }

  /**
   * With no usable engine, a message replaces the tabs entirely.
   */
  public function testItShowsAMessageInsteadOfTabsWhenThereIsNoEngine(): void {
    $section = $this->section(FALSE);

    $this->assertArrayHasKey('unavailable', $section,
      'No explanation is offered when the engine is unusable, so the section '
      . 'is either empty or still showing controls that do nothing.',
    );
    $this->assertArrayNotHasKey('search_tabs', $section,
      'The tabs are still built with no usable engine, so a builder is '
      . 'offered six switches wired to nothing.',
    );

    foreach (['results', 'empty_state', 'facets'] as $pane) {
      $this->assertArrayNotHasKey($pane, $section, sprintf(
        'Pane "%s" survives into the unavailable state.',
        $pane,
      ));
    }
  }

  /**
   * The message names the specific cause, as the two need different actions.
   */
  public function testTheMessageDistinguishesItsTwoCauses(): void {
    $noModule = (string) ($this->section(FALSE, FALSE)['unavailable']['#markup'] ?? '');
    $noIndex = (string) ($this->section(FALSE, TRUE)['unavailable']['#markup'] ?? '');

    $this->assertNotSame($noModule, $noIndex,
      'The same message is shown whether Search API is missing entirely or '
      . 'merely has no enabled index, so it cannot tell the builder what to do.',
    );
    $this->assertStringContainsString('not installed', $noModule);
    $this->assertStringContainsString('no Search API index', $noIndex);
  }

  /**
   * The section description never contradicts the unavailable message.
   *
   * A static description cannot know which cause applies and would
   * contradict the message, so it is omitted when the engine is absent; the
   * message is the single owner of that explanation.
   */
  public function testTheIdleSectionDoesNotAssertACauseTwice(): void {
    $section = $this->section(FALSE, FALSE);

    $this->assertNull($section['#description'] ?? NULL,
      'The idle section carries a description as well as its unavailable '
      . 'message. Two explanations of one state, and the description cannot '
      . 'see which cause applies — it will contradict the message.',
    );
    $this->assertArrayHasKey('unavailable', $section,
      'Control: the message must still be there, or this test would pass on a '
      . 'section that explains nothing at all.',
    );
  }

}
