<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_overlay_login\Unit\Plugin\Block;

use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\block\BlockInterface;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\apex_overlay_login\Plugin\Block\OverlayLoginBlock;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * Tests the OverlayLoginBlock feature-toggle reset and the form warning.
 *
 * `use_menu_login_link` gates `trigger_text`; #states hides the input without
 * stopping it POSTing, so blockSubmit() has to clear it when the toggle is off.
 *
 * The warning cases cover `anotherEnabledInstanceExists()`; the render side
 * (`ApexOverlayLoginHooks::blockBuildAlter()`) is proved in
 * `OverlayLoginMultipleInstancesTest` (Functional).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(OverlayLoginBlock::class)]
#[Group('apex_overlay_login')]
final class OverlayLoginBlockTest extends UnitTestCase {

  /**
   * Builds an OverlayLoginBlock over the given configuration.
   *
   * @param array<string, mixed> $config
   *   Block configuration overrides.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface|null $entityTypeManager
   *   The entity type manager to inject, or NULL for a bare mock.
   *
   * @return \Drupal\apex_overlay_login\Plugin\Block\OverlayLoginBlock
   *   The block under test.
   */
  private function block(
    array $config,
    ?EntityTypeManagerInterface $entityTypeManager = NULL,
  ): OverlayLoginBlock {
    $block = new OverlayLoginBlock(
      $config,
      'apex_overlay_login',
      ['provider' => 'apex_overlay_login'],
      $this->createMock(BlockManagerInterface::class),
      $this->createMock(AccountProxyInterface::class),
      // Only blockAccess() reads the route.
      $this->createMock(RouteMatchInterface::class),
      // An unconfigured mock returns [] from build(), which is harmless.
      $this->createMock(ColorFieldBuilderInterface::class),
      $this->createMock(LoggerInterface::class),
      $entityTypeManager ?? $this->createMock(EntityTypeManagerInterface::class),
    );

    // blockForm() calls $this->t(), which otherwise needs the container.
    $block->setStringTranslation($this->getStringTranslationStub());

    return $block;
  }

  /**
   * Returns the plugin's own defaults — the config blockForm() needs.
   *
   * `PluginBase::__construct()` does not merge defaults, and an undefined
   * array key is a warning that fails this suite.
   *
   * @return array<string, mixed>
   *   The default block configuration.
   */
  private function defaultConfig(): array {
    return $this->block([])->defaultConfiguration();
  }

  /**
   * Builds a FormState carrying the given block entity as its form object.
   *
   * A bare `FormState` has no form object, so any `blockForm()` call needs
   * `setFormObject()` first.
   *
   * @param \Drupal\block\BlockInterface|null $entity
   *   The entity the (mocked) form object should return, or NULL to exercise
   *   the "not an entity form" branch.
   *
   * @return \Drupal\Core\Form\FormState
   *   The prepared form state.
   */
  private function formStateFor(?BlockInterface $entity): FormState {
    $formState = new FormState();

    if ($entity === NULL) {
      $formState->setFormObject($this->createMock(FormInterface::class));
      return $formState;
    }

    $formObject = $this->createMock(EntityFormInterface::class);
    $formObject->method('getEntity')->willReturn($entity);
    $formState->setFormObject($formObject);

    return $formState;
  }

  /**
   * Builds a mock entity_type.manager returning the given blocks.
   *
   * @param array<string, mixed> $blocksById
   *   The blocks `loadByProperties()` should return, keyed by id. Only the
   *   keys matter.
   *
   * @return \Drupal\Core\Entity\EntityTypeManagerInterface
   *   The mocked service.
   */
  private function entityTypeManagerReturning(array $blocksById): EntityTypeManagerInterface {
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('loadByProperties')
      ->with(['plugin' => 'apex_overlay_login', 'status' => TRUE])
      ->willReturn($blocksById);

    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')
      ->with('block')
      ->willReturn($storage);

    return $entityTypeManager;
  }

  /**
   * Submits the block form with the given values and returns the config.
   *
   * The values carry the hidden branch's leftovers, as a browser POSTs them.
   *
   * @param array<string, mixed> $values
   *   The submitted form values, keyed by tab.
   *
   * @return array<string, mixed>
   *   The resulting block configuration.
   */
  private function submit(array $values): array {
    $block = $this->block([]);
    $formState = new FormState();
    $formState->setValues($values);
    $form = [];

    $block->blockSubmit($form, $formState);

    return $block->getConfiguration();
  }

  /**
   * Turning the menu-login-link toggle off restores the default trigger text.
   */
  public function testMenuLoginLinkToggleOffResetsTriggerText(): void {
    $default = $this->block([])->defaultConfiguration()['trigger_text'];

    $config = $this->submit([
      'trigger_settings' => [
        'use_menu_login_link' => 0,
        'trigger_text' => 'Members area',
        'custom_triggers' => '.my-login-link',
      ],
    ]);

    $this->assertFalse($config['use_menu_login_link']);
    $this->assertSame($default, $config['trigger_text']);
  }

  /**
   * Custom triggers survive the toggle — the JS binds them either way.
   */
  public function testCustomTriggersSurviveToggleOff(): void {
    $config = $this->submit([
      'trigger_settings' => [
        'use_menu_login_link' => 0,
        'trigger_text' => 'Members area',
        'custom_triggers' => '.my-login-link',
      ],
    ]);

    $this->assertSame('.my-login-link', $config['custom_triggers']);
  }

  /**
   * Turning the toggle on stores the trigger text.
   */
  public function testMenuLoginLinkToggleOnStoresTriggerText(): void {
    $config = $this->submit([
      'trigger_settings' => [
        'use_menu_login_link' => 1,
        'trigger_text' => 'Sign In',
        'custom_triggers' => '',
      ],
    ]);

    $this->assertTrue($config['use_menu_login_link']);
    $this->assertSame('Sign In', $config['trigger_text']);
  }

  /**
   * No warning when no `apex_overlay_login` placement exists at all.
   *
   * Built with a real, empty storage mock, so the check runs and finds
   * nothing rather than being bypassed.
   */
  public function testNoWarningWhenNoInstanceIsPlacedAtAll(): void {
    $block = $this->block(
      $this->defaultConfig(),
      $this->entityTypeManagerReturning([]),
    );

    $form = $block->blockForm([], $this->formStateFor(NULL));

    $this->assertArrayNotHasKey('multiple_instance_warning', $form);
  }

  /**
   * Editing the only enabled instance does not warn about itself.
   *
   * `anotherEnabledInstanceExists()` must exclude the entity being edited.
   */
  public function testNoWarningWhenTheOnlyPlacementIsTheOneBeingEdited(): void {
    $self = $this->createMock(BlockInterface::class);
    $self->method('isNew')->willReturn(FALSE);
    $self->method('id')->willReturn('self_id');

    $block = $this->block(
      $this->defaultConfig(),
      $this->entityTypeManagerReturning(['self_id' => $self]),
    );

    $form = $block->blockForm([], $this->formStateFor($self));

    $this->assertArrayNotHasKey('multiple_instance_warning', $form);
  }

  /**
   * A second enabled placement produces the warning element.
   *
   * The form-side half; the render side is proved in
   * `OverlayLoginMultipleInstancesTest` (Functional).
   */
  public function testWarnsWhenAnotherEnabledInstanceExists(): void {
    $self = $this->createMock(BlockInterface::class);
    $self->method('isNew')->willReturn(FALSE);
    $self->method('id')->willReturn('self_id');

    $block = $this->block(
      $this->defaultConfig(),
      $this->entityTypeManagerReturning([
        'self_id' => $self,
        'other_id' => $this->createMock(BlockInterface::class),
      ]),
    );

    $form = $block->blockForm([], $this->formStateFor($self));

    $this->assertArrayHasKey('multiple_instance_warning', $form);
    $this->assertSame(
      'inline_template',
      $form['multiple_instance_warning']['#type'],
    );
  }

  /**
   * A brand-new (unsaved) placement warns too, with no self to exclude.
   *
   * `isNew()` keeps the exclusion from applying.
   */
  public function testANewUnsavedPlacementWarnsAboutExistingOnes(): void {
    $new = $this->createMock(BlockInterface::class);
    $new->method('isNew')->willReturn(TRUE);
    $new->expects($this->never())->method('id');

    $block = $this->block(
      $this->defaultConfig(),
      $this->entityTypeManagerReturning([
        'other_id' => $this->createMock(BlockInterface::class),
      ]),
    );

    $form = $block->blockForm([], $this->formStateFor($new));

    $this->assertArrayHasKey('multiple_instance_warning', $form);
  }

}
