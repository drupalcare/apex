<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A custom scheme cannot take a machine name another scheme already has.
 *
 * The picker and the theme setting carry a custom scheme by its bare id, and
 * ColorSchemeRegistry::getScheme() resolves a bare id by walking the
 * categories, so a custom scheme named like a predefined or signature one
 * would resolve to the other kind. The custom-scheme form's machine name
 * therefore refuses every id the registry already knows, not only other
 * custom schemes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class CustomSchemeIdCollisionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_color',
    'apex_schemes',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
  }

  /**
   * Every id the registry or storage knows is taken; a fresh one is not.
   */
  public function testTheMachineNameRefusesEveryKnownId(): void {
    ColorScheme::create(['id' => 'harbor', 'label' => 'Harbor'])->save();
    // Disabled, so the registry does not list it; storage still has it.
    ColorScheme::create(['id' => 'resting', 'label' => 'Resting', 'status' => FALSE])->save();
    $this->container->get('apex_schemes.registry')->clearCache();

    $formObject = $this->container->get('entity_type.manager')
      ->getFormObject('color_scheme', 'add')
      ->setEntity(ColorScheme::create());
    $form = $formObject->buildForm([], new FormState());
    $exists = $form['basic']['id']['#machine_name']['exists'] ?? NULL;
    self::assertIsCallable($exists, 'The machine name has no exists check.');

    self::assertTrue($exists($this->firstOfType('predefined')), 'predefined');
    self::assertTrue($exists($this->firstOfType('signature')), 'signature');
    self::assertTrue($exists('harbor'), 'custom');
    self::assertTrue($exists('resting'), 'disabled custom');
    self::assertFalse($exists('a_fresh_name'), 'control: a free id');
  }

  /**
   * The id of the first scheme of a kind in the registry.
   *
   * @param string $type
   *   The scheme type.
   *
   * @return string
   *   The scheme id.
   */
  private function firstOfType(string $type): string {
    foreach ($this->container->get('apex_schemes.registry')->getAllSchemesByCategory() as $schemes) {
      foreach ($schemes as $id => $scheme) {
        if (($scheme['type'] ?? NULL) === $type) {
          return (string) $id;
        }
      }
    }
    self::fail('The registry has no ' . $type . ' scheme.');
  }

}
