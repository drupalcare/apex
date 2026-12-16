<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Unit;

use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Form\Color\ColorFieldBuilder;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\apex_preloader\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormState;
use Drupal\Core\StringTranslation\TranslationInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The Loading & Transitions shape the maintainer specified on 2026-09-09.
 *
 * ⭐ FOUR RULES, ALL FROM THE MAINTAINER, AND NONE OF THEM VISIBLE TO ANY
 * OTHER TEST.
 * "this section must be just text explain what is going on" · one-word tab
 * cspell:disable-next-line -- the maintainer's words, quoted verbatim.
 * names prefixed `Preloader - ` · "first tab of preloder must have a check
 * box name activate Preloader" · "if the user check it, it will show all
 * config in the five vertical tabs". Every one is a structural claim about a
 * form, which is exactly the kind of thing that renders fine while wrong.
 *
 * ⚠ THE SKELETON IS BUILT FROM `ApexFormLocation`, NOT FROM LITERALS. The pane
 * keys are the contract between the parent builder and this subscriber, and the
 * enum is where that contract lives. Hand-typing 'behavior' here would let the
 * parent rename a pane and leave this test green against a form nobody renders
 * -- a probe inventing the value it was meant to collide with.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_preloader')]
final class PreloaderTabGatingTest extends TestCase {

  /**
   * The five panes apex_preloader owns, in the order they render.
   */
  private const PRELOADER_PANES = [
    ApexFormLocation::PRELOADER_BEHAVIOR,
    ApexFormLocation::PRELOADER_APPEARANCE,
    ApexFormLocation::PRELOADER_BACKGROUND,
    ApexFormLocation::PRELOADER_TIMING,
    ApexFormLocation::PRELOADER_PROGRESS_MESSAGE,
  ];

  /**
   * Runs the subscriber over a parent-shaped skeleton and returns the section.
   *
   * @return array<string, mixed>
   *   The `preloader` section after the subscriber has written into it.
   */
  private function section(): array {
    $settings = $this->createMock(ThemeSettingsProvider::class);
    $settings->method('getSetting')->willReturn(NULL);

    $translation = $this->createMock(TranslationInterface::class);
    $translation->method('translateString')->willReturnCallback(
      static fn($string) => $string->getUntranslatedString(),
    );

    // The REAL color builder, over a resolver that returns each element
    // unchanged: this test counts gated fields, and a mocked builder would
    // return [] for all four color fields and silently shrink the count.
    $bounds = $this->createMock(SchemaBoundResolverInterface::class);
    $bounds->method('applyStringBound')->willReturnArgument(0);
    // No text format exists, so the welcome message omits `#format`.
    $formats = $this->createMock(EntityStorageInterface::class);
    $formats->method('load')->willReturn(NULL);
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')->willReturn($formats);
    $subscriber = new ThemeSettingsSubscriber(
      $translation,
      $settings,
      $this->createMock(ConfigFactoryInterface::class),
      new ColorFieldBuilder($bounds),
      $entityTypeManager,
    );
    // ThemeSettingsProviderTrait keeps its own property and falls back to the
    // container when it is unset, so the constructor argument alone is not
    // enough here -- setThemeSettingsProvider() is the injected path.
    $subscriber->setThemeSettingsProvider($settings);

    // The parent builds the accordion, the tabs container and panes 1 and 7;
    // this subscriber builds its own five. Reproduce only the parent's half.
    $section = ['preloader_tabs' => ['#type' => 'vertical_tabs']];
    foreach ([ApexFormLocation::LOADING_ON_CLICK, ApexFormLocation::LOADING_TRANSITIONS] as $pane) {
      $section[(string) $pane->getTab()] = [
        '#type' => 'details',
        '#group' => 'preloader_tabs',
      ];
    }

    // '#submit' exists on the real form; the subscriber unshifts its handlers
    // onto it. Omitting it here would fail for a reason the form never has.
    $event = new ThemeSettingsFormEvent(
      [
        '#submit' => [],
        'apex_settings' => ['preloader' => $section],
      ],
      new FormState(),
      'apex_theme',
    );
    $subscriber->onThemeSettingsFormAlter($event);

    return $event->getForm()['apex_settings']['preloader'] ?? [];
  }

  /**
   * Returns a pane's children, excluding '#' properties.
   *
   * @param array<string, mixed> $section
   *   The built section.
   * @param \Drupal\apex\Form\ApexFormLocation $pane
   *   The pane to read.
   *
   * @return array<string, mixed>
   *   The pane's child elements.
   */
  private function children(array $section, ApexFormLocation $pane): array {
    $element = $section[(string) $pane->getTab()] ?? [];

    return array_filter(
      $element,
      static fn($key) => is_string($key) && !str_starts_with($key, '#'),
      ARRAY_FILTER_USE_KEY,
    );
  }

  /**
   * Tab 1 explains and offers nothing to click.
   *
   * The maintainer's words: *"this section must be just text explain what is
   * going on"*. A single stray control here would look like a feature and
   * would sit far from the settings it governs.
   */
  public function testTheFirstTabCarriesNoControls(): void {
    $kids = $this->children($this->section(), ApexFormLocation::LOADING_ON_CLICK);

    $this->assertNotSame([], $kids,
      'Control: the explainer tab is empty, so the assertion below would pass '
      . 'against a subscriber that wrote nothing at all.');

    $controls = [];
    foreach ($kids as $key => $child) {
      $type = $child['#type'] ?? '';
      if (in_array($type, [
        'checkbox', 'select', 'textfield', 'number', 'textarea',
        'text_format', 'radios', 'color', 'checkboxes',
      ], TRUE)) {
        $controls[] = sprintf('%s (%s)', $key, $type);
      }
    }

    $this->assertSame([], $controls, sprintf(
      'The "What happens on click" tab is explanation only, but it carries '
      . 'controls: %s. A switch belongs beside the settings it reveals.',
      implode(', ', $controls),
    ));
  }

  /**
   * The Activate switch is the first thing in the first Preloader tab.
   */
  public function testTheActivateSwitchOpensTheFirstPreloaderTab(): void {
    $section = $this->section();
    $behavior = $this->children($section, ApexFormLocation::PRELOADER_BEHAVIOR);

    $this->assertArrayHasKey('preloader__on', $behavior,
      'The Activate switch is not in "Preloader - Visibility". It was moved '
      . 'there on 2026-09-09 precisely so it sits above what it reveals.');

    $switch = $behavior['preloader__on'];
    $this->assertSame('checkbox', $switch['#type'] ?? NULL);
    $this->assertSame(
      'Activate Preloader',
      (string) ($switch['#title'] ?? ''),
      'The switch label changed. The maintainer named it "Activate Preloader".',
    );

    // Nothing else in that pane may outrank it.
    foreach ($behavior as $key => $child) {
      if ($key === 'preloader__on') {
        continue;
      }
      $this->assertGreaterThan(
        (int) ($switch['#weight'] ?? 0),
        (int) ($child['#weight'] ?? 0),
        sprintf('"%s" renders above the Activate switch.', $key),
      );
    }
  }

  /**
   * Every setting in all five Preloader tabs is gated on the switch.
   *
   * ⚠ COUNTED, NOT SAMPLED. An assertion that merely walks whatever it finds
   * passes just as happily over an empty set, which is how a gate that stopped
   * being applied would look.
   */
  public function testEverySettingInTheFivePanesIsGatedOnTheSwitch(): void {
    $section = $this->section();
    $selector = ':input[name="preloader__on"]';

    $checked = 0;
    $ungated = [];
    foreach (self::PRELOADER_PANES as $pane) {
      foreach ($this->children($section, $pane) as $key => $child) {
        if ($key === 'preloader__on' || str_ends_with($key, '_off_note')) {
          continue;
        }
        $checked++;
        if (!isset($child['#states']['visible'][$selector])) {
          $ungated[] = sprintf('%s.%s', (string) $pane->getTab(), $key);
        }
      }
    }

    $this->assertGreaterThanOrEqual(15, $checked, sprintf(
      'Only %d gated children were examined; the five panes held 19 when this '
      . 'was written. A gate applied to nothing reports a clean run.',
      $checked,
    ));
    $this->assertSame([], $ungated, sprintf(
      'These settings stay visible with the preloader switched off: %s',
      implode(', ', $ungated),
    ));
  }

  /**
   * Each tab the switch empties says why, and links to the switch.
   */
  public function testEmptiedTabsExplainThemselves(): void {
    $section = $this->section();
    $switch = $this->children($section, ApexFormLocation::PRELOADER_BEHAVIOR)['preloader__on'];

    foreach (array_slice(self::PRELOADER_PANES, 1) as $pane) {
      $notes = array_filter(
        $this->children($section, $pane),
        static fn (string $key): bool => str_ends_with($key, '_off_note'),
        ARRAY_FILTER_USE_KEY,
      );
      $this->assertCount(1, $notes, (string) $pane->getTab());
      $note = reset($notes);
      $this->assertSame(
        ['visible' => [':input[name="preloader__on"]' => ['checked' => FALSE]]],
        $note['#states'],
      );
      $this->assertSame($switch['#id'], $note['link']['#url']->getOption('fragment'));
    }
  }

  /**
   * A child's own '#states' survives the gate being merged onto it.
   *
   * 🚨 THE FAILURE THIS PINS IS SILENT AND WRONG IN THE DANGEROUS DIRECTION.
   * Nine of the nineteen children already carry a condition -- the logo URL
   * needs a logo style, the gradient row needs a gradient background. An
   * overwrite would drop those, so the fields would appear in states their own
   * logic forbids, and every one of them would still render perfectly.
   */
  public function testAnExistingConditionIsMergedNotReplaced(): void {
    $section = $this->section();
    $selector = ':input[name="preloader__on"]';

    $merged = 0;
    foreach (self::PRELOADER_PANES as $pane) {
      foreach ($this->children($section, $pane) as $child) {
        $visible = $child['#states']['visible'] ?? [];
        if (count($visible) > 1) {
          $merged++;
          $this->assertArrayHasKey($selector, $visible,
            'A child kept its own condition but lost the preloader gate.');
        }
      }
    }

    $this->assertGreaterThanOrEqual(5, $merged, sprintf(
      'Only %d children carry BOTH their own condition and the gate; 9 did '
      . 'when this was written. A drop means the merge became an overwrite.',
      $merged,
    ));
  }

  /**
   * The five tabs are named for the preloader, one word each.
   */
  public function testTheFivePanesCarryTheMaintainersTabNames(): void {
    $section = $this->section();
    $expected = [
      'Preloader - Visibility',
      'Preloader - Appearance',
      'Preloader - Colors',
      'Preloader - Timing',
      'Preloader - Message',
    ];

    $actual = [];
    foreach (self::PRELOADER_PANES as $pane) {
      $actual[] = (string) ($section[(string) $pane->getTab()]['#title'] ?? '');
    }

    $this->assertSame($expected, $actual,
      'The tab names drifted from the ones the maintainer specified.');
  }

}
