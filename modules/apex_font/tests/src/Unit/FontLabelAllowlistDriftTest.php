<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit;

use Drupal\apex_font\Service\Font\FontDataProvider;
use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * Every shipped font definition passes FontDataProvider::invalidField().
 *
 * The label, letter-spacing, metric overrides, generic family and Google
 * Fonts URL are written unescaped into generated CSS or attached as a
 * stylesheet (sinks listed on invalidField()). FontDataProvider drops any
 * font that fails, so a bad value in `data/fonts/` would not break the CSS:
 * it would silently remove a font from every settings form. This test turns
 * that silence into a red, naming the file and the field.
 *
 * The scanner is proved on planted fixtures first, one bad value per field
 * type next to a clean definition, because an empty result and a broken
 * scanner look the same.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_font')]
#[CoversClass(FontDataProvider::class)]
final class FontLabelAllowlistDriftTest extends TestCase {

  /**
   * The shipped font definitions.
   */
  private const DATA = __DIR__ . '/../../../data/fonts';

  /**
   * A fixture holding one planted bad value per field type, and one clean.
   */
  private const PLANTED = __DIR__ . '/../../fixtures/font-label-planted';

  /**
   * Fewer shipped files than this means the scan read the wrong directory.
   *
   * 133 were shipped when this was written; the floor leaves room to remove
   * fonts without tripping it.
   */
  private const MIN_SHIPPED = 100;

  /**
   * Every shipped definition is allowed.
   */
  public function testEveryShippedDefinitionIsAllowed(): void {
    $files = glob(self::DATA . '/*/*.yml') ?: [];
    $this->assertGreaterThanOrEqual(self::MIN_SHIPPED, count($files), sprintf(
      'Only %d font YAML files were found under %s; the scan is reading the '
      . 'wrong place, so a clean result would mean nothing.',
      count($files),
      self::DATA,
    ));

    $this->assertSame([], $this->invalidFields($files), 'These shipped font '
      . 'definitions carry a value FontDataProvider::invalidField() rejects '
      . '(file => field). FontDataProvider skips such fonts, so each one has '
      . 'vanished from the settings forms.');
  }

  /**
   * The scanner flags each planted value, by field, and passes the clean one.
   */
  public function testScannerFlagsEveryPlantedValue(): void {
    $files = glob(self::PLANTED . '/*.yml') ?: [];
    $this->assertCount(7, $files, 'The fixture must hold exactly seven files.');

    $flagged = [];
    foreach ($this->invalidFields($files) as $file => $field) {
      $flagged[basename($file)] = $field;
    }
    ksort($flagged);

    $this->assertSame(
      [
        'planted-generic.yml' => 'generic',
        'planted-google-url.yml' => 'google_url',
        'planted-label.yml' => 'label',
        'planted-letter-spacing.yml' => 'letter_spacing.heading',
        'planted-metric.yml' => 'metric_overrides.ascent_override',
        'planted-x-height.yml' => 'x_height_ratio',
      ],
      $flagged,
      'The scanner must flag each planted field and pass clean.yml. If it '
      . 'flags nothing, the shipped-definition test above is green by '
      . 'construction.',
    );
  }

  /**
   * The loader keeps every shipped font and logs nothing.
   *
   * The same rule as above, but through FontDataProvider itself: a skip is
   * the observable effect of a bad label, and the log is its only trace.
   */
  public function testLoaderKeepsEveryShippedFont(): void {
    $logger = new class() extends AbstractLogger {

      /**
       * The messages logged.
       *
       * @var list<string>
       */
      public array $messages = [];

      /**
       * {@inheritdoc}
       *
       * @param mixed $level
       *   The log level.
       * @param string|\Stringable $message
       *   The message.
       * @param array<string, mixed> $context
       *   The placeholders.
       */
      public function log($level, string|\Stringable $message, array $context = []): void {
        $this->messages[] = strtr((string) $message, $context);
      }

    };
    $provider = new FontDataProvider($logger);

    $loaded = count($provider->getGlobalFonts())
      + count($provider->getHeadingFonts())
      + count($provider->getSiteNameFonts())
      + count($provider->getSpecialFonts());

    $this->assertSame([], $logger->messages);
    $this->assertSame(count(glob(self::DATA . '/*/*.yml') ?: []), $loaded);
  }

  /**
   * Labels the pattern must reject, and ones it must keep.
   *
   * @return array<string, array{mixed, bool}>
   *   The label and whether it is allowed.
   */
  public static function labels(): array {
    return [
      'plain' => ['Open Sans', TRUE],
      'digit' => ['Source Sans 3', TRUE],
      'hyphen' => ['Some-Font', TRUE],
      'single quote' => ["Evil'", FALSE],
      'double quote' => ['Evil"', FALSE],
      'brace' => ['Evil}', FALSE],
      'semicolon' => ['Evil;', FALSE],
      'backslash' => ['Evil\\27', FALSE],
      'trailing newline' => ["Evil\n", FALSE],
      'empty' => ['', FALSE],
      'missing' => [NULL, FALSE],
      'not a string' => [['Open Sans'], FALSE],
    ];
  }

  /**
   * Definitions invalidField() must reject or keep, one field at a time.
   *
   * @return array<string, array{array<string, mixed>, string|null}>
   *   Fields merged over a valid base, and the field expected to fail.
   */
  public static function definitions(): array {
    return [
      'valid' => [[], NULL],
      'spacing em' => [['letter_spacing' => ['body' => '0.02em']], NULL],
      'spacing negative' => [['letter_spacing' => ['heading' => '-0.01em']], NULL],
      'spacing px' => [['letter_spacing' => ['body' => '1px']], 'letter_spacing.body'],
      'spacing bare number' => [['letter_spacing' => ['body' => 1]], 'letter_spacing.body'],
      'spacing not a map' => [['letter_spacing' => 'normal'], 'letter_spacing'],
      'metric string' => [['metric_overrides' => ['size_adjust' => '100']], 'metric_overrides.size_adjust'],
      'metric infinite' => [['metric_overrides' => ['descent_override' => INF]], 'metric_overrides.descent_override'],
      'metric int' => [['metric_overrides' => ['ascent_override' => 90]], NULL],
      'generic system-ui' => [['generic' => 'system-ui'], NULL],
      'generic unknown' => [['generic' => 'emoji'], 'generic'],
      'url http' => [['google_url' => 'http://fonts.googleapis.com/css2?family=A'], 'google_url'],
      'url protocol-relative' => [['google_url' => '//fonts.googleapis.com/css2?family=A'], 'google_url'],
      'url lookalike host' => [['google_url' => 'https://fonts.googleapis.com.evil.example/x'], 'google_url'],
      'url userinfo trick' => [['google_url' => 'https://fonts.googleapis.com@evil.example/x'], 'google_url'],
      'url backslash bypass' => [['google_url' => 'https://evil.example\\@fonts.googleapis.com/css'], 'google_url'],
      'url prefix: lookalike host' => [
        ['google_url' => 'https://fonts.googleapis.com.evil.example/css'],
        'google_url',
      ],
      'url prefix: host in path' => [
        ['google_url' => 'https://evil.example/fonts.googleapis.com/'],
        'google_url',
      ],
      'url prefix: userinfo before real host' => [
        ['google_url' => 'https://user@fonts.googleapis.com/css'],
        'google_url',
      ],
      'url prefix: explicit port' => [
        ['google_url' => 'https://fonts.googleapis.com:443/css'],
        'google_url',
      ],
      'url prefix: no path slash' => [
        ['google_url' => 'https://fonts.googleapis.com'],
        'google_url',
      ],
      'url control character' => [
        ['google_url' => "https://fonts.googleapis.com/css2?family=A\x0D\x0AX:y"],
        'google_url',
      ],
      'url at sign in query' => [
        ['google_url' => 'https://fonts.googleapis.com/css2?family=A:wght@400'],
        NULL,
      ],
    ];
  }

  /**
   * Tests invalidField() one field at a time over a valid base definition.
   *
   * @param array<string, mixed> $override
   *   Fields to merge over the valid base.
   * @param string|null $expected
   *   The field expected to fail, or NULL.
   */
  #[DataProvider('definitions')]
  public function testInvalidField(array $override, ?string $expected): void {
    $base = [
      'label' => 'Open Sans',
      'generic' => 'sans-serif',
      'google_url' => 'https://fonts.googleapis.com/css2?family=Open+Sans',
      'metric_overrides' => [
        'size_adjust' => 121.9,
        'ascent_override' => 106.9,
        'descent_override' => 29.3,
      ],
      'letter_spacing' => ['body' => 'normal', 'heading' => 'normal'],
    ];
    $this->assertSame(
      $expected,
      FontDataProvider::invalidField(array_replace_recursive($base, $override)),
    );
  }

  /**
   * The predicate the loader uses agrees with the documented allowlist.
   *
   * @param mixed $label
   *   The label under test.
   * @param bool $allowed
   *   Whether it must be allowed.
   */
  #[DataProvider('labels')]
  public function testIsAllowedLabel(mixed $label, bool $allowed): void {
    $this->assertSame($allowed, FontDataProvider::isAllowedLabel($label));
  }

  /**
   * Returns the files the provider would reject, with the failing field.
   *
   * @param list<string> $files
   *   Absolute paths to font YAML files.
   *
   * @return array<string, string>
   *   The first invalid field, keyed by file path.
   */
  private function invalidFields(array $files): array {
    $invalid = [];
    foreach ($files as $file) {
      $data = Yaml::decode((string) file_get_contents($file));
      $field = is_array($data) ? FontDataProvider::invalidField($data) : 'yaml';
      if ($field !== NULL) {
        $invalid[$file] = $field;
      }
    }
    return $invalid;
  }

}
