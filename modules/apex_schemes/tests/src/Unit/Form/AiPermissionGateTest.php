<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Form;

use Drupal\apex_schemes\Form\ColorSchemeEditForm;
use Drupal\apex_schemes\Service\Ai\AiColorServiceInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The scheme form's AI panel and callbacks honour 'use ai color generation'.
 *
 * The two AI routes check the permission, but the panel and its two Ajax
 * buttons live on the create/edit form, whose route checks only the scheme
 * permissions; without this gate a user who could create schemes could spend
 * the site's AI provider quota.
 */
#[Group('apex_schemes')]
final class AiPermissionGateTest extends UnitTestCase {

  /**
   * The form's regions element, which each callback returns.
   */
  private const REGIONS = ['#markup' => 'regions'];

  /**
   * Neither callback reaches the AI service without the permission.
   */
  public function testCallbacksRefuseWithoutThePermission(): void {
    $ai = $this->createMock(AiColorServiceInterface::class);
    $ai->expects(self::never())->method('generateFromPrompt');
    $ai->expects(self::never())->method('generateFromImage');
    $messenger = $this->createMock(MessengerInterface::class);
    $messenger->expects(self::exactly(2))->method('addError');

    $form = $this->form($ai, FALSE, $messenger);
    $build = ['regions_section' => ['regions' => self::REGIONS]];
    $state = new FormState();
    $state->setValue(
      ['generation_section', 'ai_wrapper', 'prompt_tab', 'ai_prompt'],
      'A calm coastal palette',
    );

    self::assertSame(self::REGIONS, $form->ajaxGenerateFromPrompt($build, $state));
    self::assertSame(self::REGIONS, $form->ajaxGenerateFromImage($build, $state));
  }

  /**
   * The panel shows the refusal, not the controls, without the permission.
   */
  public function testPanelOffersNoControlsWithoutThePermission(): void {
    $panel = $this->panel(FALSE);
    self::assertArrayHasKey('unavailable', $panel);
    self::assertArrayNotHasKey('ai_provider', $panel);
  }

  /**
   * The control: with the permission the same call builds the controls.
   */
  public function testPanelOffersControlsWithThePermission(): void {
    $panel = $this->panel(TRUE);
    self::assertArrayNotHasKey('unavailable', $panel);
    self::assertArrayHasKey('ai_provider', $panel);
  }

  /**
   * Builds the AI panel for a user with or without the permission.
   *
   * @return array<string, mixed>
   *   The panel render array.
   */
  private function panel(bool $allowed): array {
    $form = $this->form(
      $this->createMock(AiColorServiceInterface::class),
      $allowed,
      $this->createMock(MessengerInterface::class),
    );
    $method = new \ReflectionMethod($form, 'buildAiPanel');

    return $method->invoke($form, NULL, ['anthropic' => 'Anthropic'], NULL);
  }

  /**
   * Returns the form with only what the AI paths read.
   */
  private function form(
    AiColorServiceInterface $ai,
    bool $allowed,
    MessengerInterface $messenger,
  ): ColorSchemeEditForm {
    $account = $this->createMock(AccountInterface::class);
    $account->method('hasPermission')
      ->with('use ai color generation')
      ->willReturn($allowed);

    $form = (new \ReflectionClass(ColorSchemeEditForm::class))
      ->newInstanceWithoutConstructor();
    $form->setStringTranslation($this->getStringTranslationStub());
    $form->setMessenger($messenger);
    foreach (['aiColorService' => $ai, 'currentUserAccount' => $account] as $name => $value) {
      $property = new \ReflectionProperty($form, $name);
      $property->setValue($form, $value);
    }

    return $form;
  }

}
