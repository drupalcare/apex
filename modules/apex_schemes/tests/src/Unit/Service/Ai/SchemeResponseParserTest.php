<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\Ai;

use Drupal\apex\Service\Security\CssColorSanitizer;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_color\Service\Color\ColorFieldDefinitionProvider;
use Drupal\apex_color\Service\Color\ColorFieldDefinitionProviderInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\Service\Ai\SchemeResponseParser;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeAccessibilityValidatorInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeGenerationResult;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The AI path builds schemes through the engine, or not at all.
 *
 * Anything that is not engine intent is refused (one owner, three consumers:
 * docs/architecture/LIGHT-DARK-MIXED.md § 7). The caller logs the model's own
 * words and tells the editor the reply could not be read, rather than shipping
 * a scheme built by a second implementation that obeys no ground rules.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(SchemeResponseParser::class)]
#[Group('apex_schemes')]
#[Group('apex')]
final class SchemeResponseParserTest extends TestCase {

  /**
   * The parser under test.
   */
  private SchemeResponseParser $parser;

  /**
   * Real field definition provider, reading the shipped YAML.
   *
   * Falls back to `config/install/apex_color.fields.yml` when active config
   * lacks the key, so an empty stub factory yields the real field list.
   */
  private ColorFieldDefinitionProviderInterface $fieldProvider;

  /**
   * Real CSS sanitizer (no Drupal deps).
   */
  private CssColorSanitizerInterface $sanitizer;

  /**
   * The ground set the stub generator was last called with.
   */
  private ?GroundSet $seenGroundSet = NULL;

  /**
   * A valid five-role palette, for the engine-intent payloads.
   *
   * @var array<string, string>
   */
  private const PALETTE = [
    'primary' => '#1a5276',
    'secondary' => '#0ea5e9',
    'accent' => '#f97316',
    'ink_light' => '#f8fafc',
    'ink_dark' => '#0f172a',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $emptyConfig = $this->createMock(ImmutableConfig::class);
    $emptyConfig->method('get')->willReturn(NULL);
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($emptyConfig);

    $this->fieldProvider = new ColorFieldDefinitionProvider($configFactory);
    $this->sanitizer = new CssColorSanitizer();

    $validator = $this->createMock(
      ColorSchemeAccessibilityValidatorInterface::class,
    );
    $validator->method('validateSchemeContrast')->willReturn([]);

    $schemeGenerator = $this->createMock(
      SchemeColorGeneratorInterface::class,
    );
    $schemeGenerator->method('generate')->willReturnCallback(
      function (
        array $template,
        string $mode = 'mixed',
        ?GroundSet $groundSet = NULL,
      ): SchemeGenerationResult {
        $this->seenGroundSet = $groundSet;

        $row = [];
        foreach (array_keys($this->fieldProvider->getFields()) as $fid) {
          if (is_string($fid)) {
            $row[$fid] = '#cccccc';
          }
        }
        $scheme = [];
        foreach (['apex_page', 'header', 'content', 'footer_first'] as $rid) {
          $scheme[$rid] = $row;
        }

        return SchemeGenerationResult::success($scheme, [], []);
      },
    );

    $this->parser = new SchemeResponseParser(
      $validator,
      $this->sanitizer,
      $schemeGenerator,
    );
  }

  /**
   * Engine-intent JSON is expanded by the engine.
   */
  public function testParseEngineIntentJson(): void {
    $result = $this->parser->parse(
      $this->intent(),
      GroundSet::Neutral,
      SchemeMode::Mixed,
    );

    self::assertNotNull($result);
    self::assertArrayHasKey('header', $result);
    self::assertSame('#cccccc', $result['header']['background']);
  }

  /**
   * Engine intent survives the wrappers a model puts around its JSON.
   *
   * Three extraction routes: bare JSON, a fenced markdown block, and JSON in
   * prose (the reason `extractJson()` exists).
   */
  public function testEngineIntentIsFoundInsideMarkdownAndProse(): void {
    $fenced = "Here's your color scheme:\n\n```json\n"
      . $this->intent() . "\n```\n\nEnjoy!";
    $prose = 'I created this scheme for you: '
      . $this->intent() . ' — hope you like it!';

    foreach ([$this->intent(), $fenced, $prose] as $response) {
      $result = $this->parser->parse(
        $response,
        GroundSet::Neutral,
        SchemeMode::Mixed,
      );
      self::assertNotNull($result, 'JSON was not extracted from: ' . $response);
      self::assertArrayHasKey('header', $result);
    }
  }

  /**
   * The ground set reaches the engine unchanged.
   *
   * The editor chooses the ground set; the model only supplies five colors
   * and a mode. If the argument were dropped between the form and the engine,
   * the AI path would silently use the default.
   */
  public function testTheGroundSetIsHandedToTheEngine(): void {
    foreach (GroundSet::cases() as $set) {
      $this->seenGroundSet = NULL;
      $this->parser->parse($this->intent(), $set, SchemeMode::Mixed);
      self::assertSame(
        $set,
        $this->seenGroundSet,
        'The ground set did not reach the engine.',
      );
    }
  }

  /**
   * A reply that is not engine intent is refused.
   *
   * A full scheme from a model would bypass the engine, so it is refused.
   */
  public function testAFullSchemeReplyIsRefused(): void {
    $fullScheme = json_encode([
      'apex_page' => ['background' => '#ffffff', 'text' => '#1a1a1a'],
      'header' => ['background' => '#2c3e50'],
    ]);

    self::assertNull(
      $this->parser->parse(
        (string) $fullScheme,
        GroundSet::Neutral,
        SchemeMode::Mixed,
      ),
      'A non-engine reply was accepted; the bypass is back.',
    );
  }

  /**
   * Unparseable responses return NULL.
   */
  public function testUnparseableReturnsNull(): void {
    foreach (['This is not JSON at all.', '', '{"incomplete json'] as $reply) {
      self::assertNull(
        $this->parser->parse($reply, GroundSet::Neutral, SchemeMode::Mixed),
      );
    }
  }

  /**
   * A mode the vocabulary does not know costs the editor nothing.
   *
   * The reply's `mode` is read for shape, not value: the editor answered the
   * Page mode dropdown and the model only echoes it, so refusing a typo would
   * fail the editor over a field they cannot correct.
   */
  public function testAModeTheVocabularyDoesNotKnowIsIgnored(): void {
    self::assertNotNull(
      $this->parser->parse(
        $this->intent('twilight'),
        GroundSet::Neutral,
        SchemeMode::Mixed,
      ),
    );
  }

  /**
   * Engine intent with a non-hex palette value returns NULL.
   */
  public function testEngineIntentBadPaletteReturnsNull(): void {
    $json = json_encode([
      'palette' => ['primary' => 'not-a-hex'] + self::PALETTE,
      'mode' => 'mixed',
    ]);

    self::assertNull(
      $this->parser->parse((string) $json, GroundSet::Neutral, SchemeMode::Mixed),
    );
  }

  /**
   * IsValidColor delegates to the sanitizer.
   */
  public function testIsValidColor(): void {
    self::assertTrue($this->parser->isValidColor('#ff0000'));
    self::assertTrue($this->parser->isValidColor('rgb(255, 0, 0)'));
    self::assertFalse($this->parser->isValidColor('not-a-color'));
    self::assertFalse($this->parser->isValidColor(42));
    self::assertFalse($this->parser->isValidColor(NULL));
  }

  /**
   * Validate() returns the expected structure.
   */
  public function testValidateStructure(): void {
    $scheme = ['apex_page' => ['background' => '#ffffff']];
    $result = $this->parser->validate($scheme);

    self::assertArrayHasKey('valid', $result);
    self::assertArrayHasKey('errors', $result);
    self::assertArrayHasKey('warnings', $result);
    self::assertTrue($result['valid']);
  }

  /**
   * A well-formed engine-intent payload.
   *
   * @param string $mode
   *   The mode to claim.
   *
   * @return string
   *   The JSON.
   */
  private function intent(string $mode = 'mixed'): string {
    return (string) json_encode([
      'palette' => self::PALETTE,
      'mode' => $mode,
    ]);
  }

}
