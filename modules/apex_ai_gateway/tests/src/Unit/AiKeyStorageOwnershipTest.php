<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Unit;

use Drupal\apex_ai_gateway\Form\AiSettingsForm;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The API-key fields store a REFERENCE, never key material. Structural pin.
 *
 * `apex_ai_gateway.settings` holds a Key module key ID; the secret is resolved
 * at runtime by `ApiKeyManager::getApiKey()`. A plain `textfield`, `password`
 * or `textarea` would still work but would write the key into config, where
 * `drush cex` exports it to config/sync and git.
 *
 * Unit, not Functional (`AiSettingsFormTest` needs a web server and the `key`
 * module). It reads the form's source text because `buildForm()` returns early
 * when the Key module is absent, so the built array would say nothing.
 *
 * @see \Drupal\Tests\apex_ai_gateway\Functional\AiSettingsFormTest
 * @see \Drupal\apex_ai_gateway\Service\Key\ApiKeyManager
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_ai_gateway')]
final class AiKeyStorageOwnershipTest extends UnitTestCase {

  /**
   * Element types that would put key material into config.
   *
   * `password` is included: it masks the value in the browser but stores it as
   * plainly as a textfield.
   *
   * @var list<string>
   */
  private const PLAINTEXT_TYPES = [
    'textfield',
    'password',
    'textarea',
    'value',
  ];

  /**
   * The form's source.
   */
  private string $source;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $file = (new \ReflectionClass(AiSettingsForm::class))->getFileName();
    self::assertIsString($file, 'Could not locate AiSettingsForm.');
    $this->source = (string) file_get_contents($file);
  }

  /**
   * The source was read and the parser can find a type it should find.
   *
   * Positive control on a different field (a plain `select`), so the `#type`
   * pattern is proved without the declarations under test.
   */
  public function testTheParserFindsAKnownElementType(): void {
    self::assertNotEmpty($this->source, 'AiSettingsForm read as empty.');
    self::assertSame(
      'select',
      $this->declaredType('claude_model'),
      'The #type parser could not read a field whose type is not in doubt, '
      . 'so its answers about the key fields below mean nothing.',
    );
  }

  /**
   * Each API-key field is declared as key_select.
   *
   * @param string $field
   *   The form field name.
   */
  #[DataProvider('keyFieldProvider')]
  public function testTheKeyFieldUsesKeySelect(string $field): void {
    self::assertSame(
      'key_select',
      $this->declaredType($field),
      sprintf(
        '%s is no longer a key_select. Whatever it is now, the value it '
        . 'stores goes into apex_ai_gateway.settings, which drush cex writes to '
        . 'config/sync and a site commits to git. Store a key REFERENCE.',
        $field,
      ),
    );
  }

  /**
   * No API-key field uses an element that would store the secret itself.
   *
   * Separate from the assertion above: that says what the field must be, this
   * says what it must never be, and names the reason.
   *
   * @param string $field
   *   The form field name.
   */
  #[DataProvider('keyFieldProvider')]
  public function testTheKeyFieldIsNotAPlaintextElement(string $field): void {
    $type = $this->declaredType($field);
    self::assertNotContains(
      $type,
      self::PLAINTEXT_TYPES,
      sprintf(
        '%s is declared as "%s", which stores the secret in config. Note that '
        . '"password" is on this list too: it masks the value in the browser '
        . 'and stores it exactly as plainly as a textfield.',
        $field,
        $type,
      ),
    );
  }

  /**
   * The schema still describes these keys as references, not secrets.
   *
   * The label is the only warning a human reading an exported config file gets.
   */
  public function testTheSchemaLabelsSayReference(): void {
    $schema = (string) file_get_contents(
      __DIR__ . '/../../../config/schema/apex_ai_gateway.schema.yml',
    );
    self::assertStringContainsString('claude_api_key', $schema, 'Schema unread.');

    foreach (['claude_api_key', 'openai_api_key'] as $field) {
      self::assertMatchesRegularExpression(
        '/' . preg_quote($field, '/') . ':\s*\n\s*type:\s*string\s*\n\s*label:[^\n]*reference/i',
        $schema,
        sprintf(
          'The schema label for %s no longer says the value is a reference. '
          . 'That label is the only warning a human gets when reading an '
          . 'exported config file.',
          $field,
        ),
      );
    }
  }

  /**
   * The two fields whose value must never be the secret.
   *
   * @return list<array{string}>
   *   Field names.
   */
  public static function keyFieldProvider(): array {
    return [['claude_api_key'], ['openai_api_key']];
  }

  /**
   * Returns the `#type` declared for a field in the form source.
   *
   * @param string $field
   *   The form field name.
   *
   * @return string
   *   The declared type, or '' when the field or its type is not found.
   */
  private function declaredType(string $field): string {
    $pattern = "/\['" . preg_quote($field, '/')
      . "'\]\s*=\s*\[\s*'#type'\s*=>\s*'([a-z_]+)'/";
    if (preg_match($pattern, $this->source, $matches) === 1) {
      return $matches[1];
    }
    return '';
  }

}
