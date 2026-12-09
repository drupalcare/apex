<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Form;

use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_schemes\Form\ColorSchemeEditForm;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeTemplateParser;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the template the form hands to the scheme engine against the parser.
 *
 * The v3 contract puts `palette` under `curator`; a top-level one fails both
 * structural checks ("Missing required key: 'curator'.; Unknown top-level key:
 * 'palette'.") and the method could never produce a scheme. The template is
 * assembled inline and handed to a service, so static tools see a well-formed
 * array; this runs the form's own builder through the real parser.
 *
 * @see \Drupal\apex_schemes\Form\ColorSchemeEditForm::buildEngineTemplate()
 */
#[Group('apex_schemes')]
final class EngineTemplateShapeTest extends UnitTestCase {

  /**
   * The five v3 seeds, matching the form's own defaults.
   */
  private const PALETTE = [
    'primary' => '#1d4ed8',
    'secondary' => '#0ea5e9',
    'accent' => '#f97316',
    'ink_light' => '#f8fafc',
    'ink_dark' => '#0f172a',
  ];

  /**
   * The real parser accepts the template the form builds.
   *
   * Fails with the same message the UI shows.
   */
  public function testParserAcceptsTheFormsTemplate(): void {
    $result = $this->parser()->parse($this->template());

    self::assertSame(
      [],
      $result->errors,
      'The scheme engine rejected the template the form builds.',
    );
  }

  /**
   * The palette sits under `curator`, and never at the top level.
   *
   * Asserted separately from the parser run so a regression names the cause
   * rather than only the symptom.
   */
  public function testPaletteIsNestedUnderCurator(): void {
    $template = $this->template();

    self::assertArrayNotHasKey(
      'palette',
      $template,
      '`palette` is not an allowed top-level key.',
    );
    self::assertSame(self::PALETTE, $template['curator']['palette']);
  }

  /**
   * An unsaved scheme still produces a parseable template.
   *
   * The button is reachable before the entity has ever been saved, so id and
   * label are both NULL on the first pass and have to fall back.
   */
  public function testUnsavedSchemeStillParses(): void {
    $template = $this->template(NULL, NULL);

    self::assertSame('custom-scheme', $template['id']);
    self::assertSame('Custom scheme', $template['name']);
    self::assertSame([], $this->parser()->parse($template)->errors);
  }

  /**
   * Builds the template through the form's own code.
   *
   * @param string|null $id
   *   The scheme id.
   * @param string|null $label
   *   The scheme label.
   *
   * @return array<string, mixed>
   *   The template.
   */
  private function template(
    ?string $id = 'custom_scheme',
    ?string $label = 'Custom scheme',
  ): array {
    $method = new \ReflectionMethod(
      ColorSchemeEditForm::class,
      'buildEngineTemplate',
    );

    return $method->invoke(NULL, $id, $label, self::PALETTE);
  }

  /**
   * The real parser, with only its regions dependency stubbed.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\SchemeTemplateParser
   *   A parser wired to the standard region roster.
   */
  private function parser(): SchemeTemplateParser {
    $regions = $this->createMock(RegionsProviderInterface::class);
    $regions->method('getAllRegions')->willReturn([
      'apex_page',
      'header',
      'nav_primary',
      'content',
      'footer',
    ]);

    return new SchemeTemplateParser();
  }

}
