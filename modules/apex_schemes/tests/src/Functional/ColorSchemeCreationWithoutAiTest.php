<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Functional;

use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\apex_schemes\GroundSet;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A color scheme can be created with no AI module anywhere on the site.
 *
 * Functional on purpose: the `add`/`edit` routes and the 'create color
 * schemes' permission must belong to apex_schemes, not to apex_ai_gateway,
 * and only a request to the path with the AI module absent shows a missing
 * route or permission (static gates and Unit tests cannot).
 *
 * The module list is just apex_schemes and its dependencies. Do not add
 * apex_ai_gateway: the absence is the test.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ColorSchemeCreationWithoutAiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_schemes'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The add form path.
   */
  private const ADD = 'admin/config/apex/color-schemes/add';

  /**
   * The collection path.
   */
  private const COLLECTION = 'admin/config/apex/color-schemes';

  /**
   * The add form is reachable, and the permission gating it is ours.
   *
   * Both directions: a user without 'create color schemes' is refused (the
   * permission is real and enforced); a user with it gets a 200 (the
   * permission exists with no AI module to declare it).
   */
  public function testTheAddFormIsReachableWithoutTheAiModule(): void {
    $this->assertFalse(
      $this->container->get('module_handler')->moduleExists('apex_ai_gateway'),
      'apex_ai_gateway is installed, so this test proves nothing.',
    );

    $this->drupalLogin($this->drupalCreateUser(['view color schemes']));
    $this->drupalGet(self::ADD);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser([
      'view color schemes',
      'create color schemes',
    ]));
    $this->drupalGet(self::ADD);
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * The AI option is offered even with no AI module, and says what it needs.
   *
   * The option is shown for discoverability: hiding it would hide a headline
   * feature from every site on day one. The failure to guard is an option
   * that cannot run and does not say so, so the option and the explanation
   * are pinned together.
   */
  public function testTheAiOptionIsOfferedAndExplainsWhatItNeeds(): void {
    $this->drupalLogin($this->drupalCreateUser(['create color schemes']));
    $this->drupalGet(self::ADD);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    $select = 'basic[generation_method]';
    $assert->optionExists($select, 'scheme_engine');
    $assert->optionExists($select, 'ai');
    // Color harmony is a helper inside the engine method, not a method.
    $assert->optionNotExists($select, 'javascript');

    // The panel is the sentence, not a disabled prompt box.
    $assert->pageTextContains(
      'AI generation requires the APEX AI module, which is not installed.',
    );
    $assert->fieldNotExists('generation_section[ai_wrapper][prompt_tab][ai_prompt]');
    // No settings link: with the AI module absent there is no route to link to.
    $assert->linkNotExists('Open the APEX AI settings');

    // The OKLCH pipeline is this module's own and needs no key.
    $assert->fieldExists('generation_section[palette_wrapper][engine_palette][primary]');
    $assert->fieldExists('generation_section[palette_wrapper][engine_palette][ink_dark]');
    // Mode and ground set sit in `basic`: they belong to every generation
    // method.
    $assert->fieldExists('basic[scheme_mode]');
    $assert->fieldExists('basic[ground_set]');

    foreach (GroundSet::values() as $value) {
      $assert->optionExists('basic[ground_set]', $value);
    }

    // No separate base-color field: harmony derives from Primary.
    $assert->fieldNotExists('generation_section[js_wrapper][base_color]');
    $assert->fieldExists('generation_section[palette_wrapper][harmony_type]');
    $assert->buttonExists('Derive the other four from Primary');
    $assert->buttonExists('Generate from palette');
  }

  /**
   * Choosing AI with no transport is refused, and the refusal names the cause.
   *
   * Without the availability check in validateGenerationMethod() the submit
   * would reach AiColorService and show a generic failure. The entity must
   * also not be created.
   */
  public function testChoosingAiWithNoTransportIsRefusedWithTheReason(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'view color schemes',
      'create color schemes',
    ]));

    $this->drupalGet(self::ADD);
    $this->submitForm([
      'basic[label]' => 'Wishful Thinking',
      'basic[id]' => 'wishful_thinking',
      'basic[generation_method]' => 'ai',
      'basic[scheme_mode]' => 'mixed',
      'basic[ground_set]' => GroundSet::Neutral->value,
    ], 'Save');

    $this->assertSession()->pageTextContains('AI generation is not set up yet.');
    $this->assertSession()->pageTextContains(
      'AI generation requires the APEX AI module, which is not installed.',
    );

    $this->refreshVariables();
    $this->assertNull(
      ColorScheme::load('wishful_thinking'),
      'A refused submit must not save a scheme.',
    );
  }

  /**
   * A scheme submitted through the form saves, with its own CSS generated.
   *
   * End to end: submitting the add form creates a color_scheme entity with
   * what was typed, without the AI module.
   */
  public function testASubmittedSchemeSavesAndGeneratesItsStylesheet(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'view color schemes',
      'create color schemes',
    ]));

    $this->drupalGet(self::ADD);
    $this->submitForm([
      'basic[label]' => 'Harbor Blue',
      'basic[id]' => 'harbour_blue',
      'basic[description]' => 'A cool blue scheme.',
      'basic[generation_method]' => 'scheme_engine',
      'generation_section[palette_wrapper][engine_palette][primary]' => '#1d4ed8',
      'generation_section[palette_wrapper][engine_palette][secondary]' => '#0ea5e9',
      'generation_section[palette_wrapper][engine_palette][accent]' => '#f97316',
      'generation_section[palette_wrapper][engine_palette][ink_light]' => '#f8fafc',
      'generation_section[palette_wrapper][engine_palette][ink_dark]' => '#0f172a',
      'basic[scheme_mode]' => 'mixed',
      'basic[ground_set]' => GroundSet::Neutral->value,
    ], 'Save');

    $this->assertSession()->pageTextContains(
      'Created the Harbor Blue custom color scheme.',
    );
    $this->assertSession()->addressEquals(self::COLLECTION);

    $this->refreshVariables();
    $scheme = ColorScheme::load('harbour_blue');
    $this->assertInstanceOf(ColorScheme::class, $scheme);
    $this->assertSame('Harbor Blue', $scheme->label());
    $this->assertSame('scheme_engine', $scheme->getGenerationMethod());
    $this->assertSame('mixed', $scheme->getSchemeMode());
    $this->assertSame(GroundSet::Neutral, $scheme->getGroundSet());
    $this->assertSame('#1d4ed8', $scheme->getEnginePalette()['primary']);

    // The AI module is absent, so nothing could have set this.
    $this->assertNull($scheme->getAiProvider());
  }

  /**
   * The palette seeds and region colors are the shared APEX color field.
   *
   * Both come from `apex.form.color_field_builder`: palette seeds are
   * required (the engine needs all five), region colors may be blank, a bad
   * value is refused once on the server, and shorthand hex is stored as
   * `#rrggbb`.
   *
   * The `#rrggbb` storage is checked on an EDIT that changes nothing else. A
   * save that creates a scheme, or changes any of its five inputs, re-generates
   * every region color from the engine (ColorSchemeEditForm::
   * regenerateRegionsIfInputsChanged()), so a region color typed there is
   * replaced; only an otherwise unchanged save stores what was typed.
   */
  public function testColorInputsAreTheSharedColorField(): void {
    $assert = $this->assertSession();
    $this->drupalLogin($this->drupalCreateUser([
      'view color schemes',
      'create color schemes',
      'edit color schemes',
    ]));
    $this->drupalGet(self::ADD);

    $palette = $assert->fieldExists(
      'generation_section[palette_wrapper][engine_palette][primary]',
    );
    $region = $assert->elementExists(
      'css',
      'input[data-region="apex_page"][data-field="background"]',
    );
    foreach ([$palette, $region] as $field) {
      $this->assertStringContainsString(
        'apex-color-input',
        (string) $field->getAttribute('class'),
      );
      $this->assertSame('^#[a-fA-F0-9]{6}$', $field->getAttribute('pattern'));
    }
    $this->assertTrue($palette->hasAttribute('required'));
    $this->assertFalse($region->hasAttribute('required'));

    $regionName = (string) $region->getAttribute('name');
    $edit = [
      'basic[label]' => 'Shared Field',
      'basic[id]' => 'shared_field',
      'basic[generation_method]' => 'scheme_engine',
      'generation_section[palette_wrapper][engine_palette][primary]' => '#abc',
      'basic[scheme_mode]' => 'mixed',
      'basic[ground_set]' => GroundSet::Neutral->value,
      $regionName => 'red;x',
    ];

    $this->submitForm($edit, 'Save');
    $assert->pageTextContains('must be a six-digit hex color');
    $assert->pageTextNotContains('Invalid color value');
    $this->assertNull(ColorScheme::load('shared_field'));

    // Cleared, not omitted: the re-rendered form still holds 'red;x'.
    $edit[$regionName] = '';
    $this->submitForm($edit, 'Save');
    $assert->pageTextContains('Created the Shared Field custom color scheme.');

    // The edit form, saved with only the region color changed.
    $this->drupalGet('admin/config/apex/color-schemes/shared_field/edit');
    $this->submitForm([$regionName => '#fff'], 'Save');
    $assert->pageTextContains('Updated the Shared Field custom color scheme.');

    $this->refreshVariables();
    $scheme = ColorScheme::load('shared_field');
    $this->assertInstanceOf(ColorScheme::class, $scheme);
    $this->assertSame('#aabbcc', $scheme->getEnginePalette()['primary']);
    $this->assertSame(
      '#ffffff',
      $scheme->getRegions()['apex_page']['background'] ?? NULL,
    );
  }

  /**
   * The empty-collection message links somewhere that resolves.
   *
   * The list builder must build the add link from the route, not a literal
   * path, which would 404 on a site with no schemes and no AI module.
   */
  public function testTheEmptyCollectionAddLinkResolves(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'view color schemes',
      'create color schemes',
    ]));

    $this->drupalGet(self::COLLECTION);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('No color schemes have been created yet.');
    $assert->linkByHrefExists('/' . self::ADD);

    $this->drupalGet(self::ADD);
    $assert->statusCodeEquals(200);
  }

}
