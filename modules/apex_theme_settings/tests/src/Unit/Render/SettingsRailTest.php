<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit\Render;

use Drupal\apex_theme_settings\Render\SettingsRail;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The server-printed settings rail and its one open section.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SettingsRail::class)]
#[Group('apex_theme_settings')]
final class SettingsRailTest extends UnitTestCase {

  /**
   * The first rail entry opens, and links follow the rail groups.
   */
  public function testFirstRailEntryOpensByDefault(): void {
    $form = $this->rail([])->preRender($this->form());

    $this->assertSame(['global'], $this->open($form));
    $links = [];
    foreach ($form['apex_settings_rail']['#context']['groups'] as $group) {
      foreach ($group['links'] as $link) {
        $links[] = $link['key'] . ':' . $link['title'];
      }
    }
    $this->assertSame(['global:Global & Site', 'header:Header', 'logo:Logo'], $links);
    $this->assertSame('apex_settings_rail', array_key_first($form));
  }

  /**
   * The address picks the section; an unknown or array value is ignored.
   */
  public function testAddressPicksTheOpenSection(): void {
    $this->assertSame(['logo'], $this->open($this->rail(['section' => 'logo'])->preRender($this->form())));
    $this->assertSame(['global'], $this->open($this->rail(['section' => 'nope'])->preRender($this->form())));
    $this->assertSame(['global'], $this->open($this->rail(['section' => ['logo']])->preRender($this->form())));
  }

  /**
   * A section holding a validation error wins over the address.
   */
  public function testSectionWithErrorWins(): void {
    $form = $this->form();
    $form['apex_settings']['header']['#children_errors'] = ['x' => 'Wrong'];

    $built = $this->rail(['section' => 'logo', 'destination' => 'admin'])->preRender($form);
    $this->assertSame(['header'], $this->open($built));
    // The next save returns to the corrected section, not to the old one.
    $this->assertSame('?section=header&destination=admin', $built['#action']);
    $this->assertArrayNotHasKey('#action', $this->rail(['section' => 'logo'])->preRender($this->form()));
  }

  /**
   * The rail adds markup only: every element the form had is still the same.
   */
  public function testFormElementsAreUnchanged(): void {
    $before = $this->form();
    $after = $this->rail([])->preRender($before);

    $this->assertSame('inline_template', $after['apex_settings_rail']['#type']);
    $this->assertSame($before['apex_settings']['header'], $after['apex_settings']['header']);
    $this->assertSame($before['apex_settings']['global']['field'], $after['apex_settings']['global']['field']);
    $this->assertSame($before['logo'], $after['logo']);
  }

  /**
   * A form with no marked section is returned untouched.
   */
  public function testFormWithoutSectionsIsUntouched(): void {
    $form = ['field' => ['#type' => 'textfield']];
    $this->assertSame($form, $this->rail([])->preRender($form));
  }

  /**
   * Builds the rail for a request with the given query.
   *
   * @param array<string, mixed> $query
   *   The query parameters.
   */
  private function rail(array $query): SettingsRail {
    $stack = new RequestStack();
    $stack->push(new Request($query));
    $rail = new SettingsRail($stack);
    $rail->setStringTranslation($this->getStringTranslationStub());
    return $rail;
  }

  /**
   * Three sections, two in the APEX container and one of core's.
   *
   * @return array<string, mixed>
   *   The form.
   */
  private function form(): array {
    $section = static fn (string $key, string $title, int $weight): array => [
      '#type' => 'details',
      '#title' => $title,
      '#weight' => $weight,
      '#attributes' => ['data-apex-section' => $key],
      'field' => ['#type' => 'textfield', '#value' => $key],
    ];
    return [
      'logo' => $section('logo', 'Logo', 50),
      'apex_settings' => [
        '#type' => 'container',
        '#weight' => 0,
        'header' => $section('header', 'Header', 2),
        'global' => $section('global', '<span class="apex-section__label">Global &amp; Site</span>', 1),
      ],
    ];
  }

  /**
   * Lists the sections marked open.
   *
   * @param array<string, mixed> $form
   *   The form.
   *
   * @return string[]
   *   The section keys.
   */
  private function open(array $form): array {
    $open = [];
    foreach ([...$form['apex_settings'], ...$form] as $element) {
      if (is_array($element) && isset($element['#attributes']['data-apex-current'])) {
        $open[] = $element['#attributes']['data-apex-section'];
      }
    }
    return $open;
  }

}
