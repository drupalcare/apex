<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies the generated per-content-type layout keys have schema.
 *
 * The layout form writes `layout__{region}_{n}col_{typeId}` for every node
 * type; the static schema cannot name them, so
 * `ApexLayoutConfigSchema::configSchemaInfoAlter()` generates them.
 */
#[Group('apex_layout')]
#[RunTestsInSeparateProcesses]
final class PerTypeLayoutSchemaTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'node',
    'apex',
    'apex_theme_settings',
    'apex_layout',
  ];

  /**
   * Returns the typed apex_theme.settings mapping definition for a key.
   *
   * @return array<string, mixed>|null
   *   The definition, or NULL when the key is not declared.
   */
  private function mappingFor(string $key): ?array {
    $definition = $this->container->get('config.typed')
      ->getDefinition('apex_theme.settings');
    return $definition['mapping'][$key] ?? NULL;
  }

  /**
   * Validates one value against apex_theme.settings through typed config.
   *
   * @return list<string>
   *   The violation messages.
   */
  private function violationsFor(string $key, mixed $value): array {
    $typed = $this->container->get('config.typed')
      ->createFromNameAndData('apex_theme.settings', [$key => $value]);
    $messages = [];
    foreach ($typed->validate() as $violation) {
      $messages[] = (string) $violation->getMessage();
    }
    return $messages;
  }

  /**
   * A node type gets a per-type key that mirrors the global key's choices.
   */
  public function testPerTypeKeyIsDeclaredWithTheGlobalChoices(): void {
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    $perType = $this->mappingFor('layout__main_2col_article');
    $global = $this->mappingFor('layout__main_2col');
    $this->assertNotNull($perType, 'The per-type key is declared.');
    $this->assertNotNull($global);
    $this->assertSame($global['constraints']['Choice'], $perType['constraints']['Choice']);
    $this->assertArrayNotHasKey('default_value', $perType);
    $this->assertNotNull($this->mappingFor('layout__bottom_4col_article'));
  }

  /**
   * A valid value validates clean, an invalid one reports one violation.
   */
  public function testPerTypeValueIsValidated(): void {
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    $this->assertSame([], $this->violationsFor('layout__main_2col_article', 'apex-grid-3-1'));
    $this->assertCount(1, $this->violationsFor('layout__main_2col_article', 'not-a-layout'));
  }

  /**
   * Control: a key for a type that does not exist stays unsupported.
   */
  public function testUnknownTypeKeyIsStillRejected(): void {
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    $this->assertNull($this->mappingFor('layout__main_2col_zzz'));
    $this->assertNotSame([], $this->violationsFor('layout__main_2col_zzz', 'apex-grid-3-1'));
    $this->assertStringContainsString(
      'not a supported key',
      implode(' ', $this->violationsFor('layout__main_2col_zzz', 'apex-grid-3-1')),
    );
  }

}
