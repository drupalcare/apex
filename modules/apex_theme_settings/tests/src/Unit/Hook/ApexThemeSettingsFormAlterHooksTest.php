<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_settings\Unit\Hook;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;
use Drupal\apex\Service\Feature\FeatureFormOrderResolverInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_theme_settings\Hook\ApexThemeSettingsFormAlterHooks;
use Drupal\apex_theme_settings\Service\Settings\ThemeSettingsBuilderInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\ElementInfoManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Coordinator flow: guard, build, register, dispatch, weights, submit order.
 *
 * Backlog TS-1. The Functional pipeline test proves the real form; this pins
 * the decisions inside formAlter() without a site install.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ApexThemeSettingsFormAlterHooks::class)]
#[Group('apex_theme_settings')]
final class ApexThemeSettingsFormAlterHooksTest extends UnitTestCase {

  /**
   * A form that already has apex_settings is left alone (double alter).
   */
  public function testDoubleExecutionIsGuarded(): void {
    $builder = $this->createMock(ThemeSettingsBuilderInterface::class);
    $builder->expects($this->never())->method('buildForm');
    $dispatcher = $this->createMock(EventDispatcherInterface::class);
    $dispatcher->expects($this->never())->method('dispatch');

    $form = ['apex_settings' => ['x' => []], '#submit' => []];
    $this->hooks($builder, TRUE, $dispatcher)->formAlter($form, $this->formState('apex_theme'));

    $this->assertSame([], $form['#submit']);
  }

  /**
   * Non-APEX and nameless themes get no build, no event and no handlers.
   */
  public function testNonApexThemeIsUntouched(): void {
    foreach (['stark' => FALSE, '' => TRUE] as $theme => $isApex) {
      $builder = $this->createMock(ThemeSettingsBuilderInterface::class);
      $builder->expects($this->never())->method('buildForm');
      $dispatcher = $this->createMock(EventDispatcherInterface::class);
      $dispatcher->expects($this->never())->method('dispatch');

      $form = ['#submit' => ['core_submit']];
      $this->hooks($builder, $isApex, $dispatcher)->formAlter($form, $this->formState((string) $theme));

      $this->assertSame(['core_submit'], $form['#submit'], "theme '$theme'");
      $this->assertArrayNotHasKey('apex_settings', $form);
    }
  }

  /**
   * Full flow: registration, subscriber sections, weights, handler order.
   */
  public function testApexThemeFlowRegistersDispatchesWeightsAndOrdersHandlers(): void {
    $builder = new class () extends StubBuilder {

      /**
       * {@inheritdoc}
       */
      public function buildForm(array &$form, FormStateInterface $form_state, string $themeName): array {
        $form['apex_settings'] = [
          'global' => ['#type' => 'details', 'tab' => ['#type' => 'details']],
          'hero' => ['#type' => 'details'],
          'unplanned_key' => [],
        ];
        return $form;
      }

      /**
       * {@inheritdoc}
       */
      public function getCoordinatorSectionKeysInOrder(string $themeName): array {
        // 'missing' is planned but was not built, so it must not register.
        return ['global', 'hero', 'missing'];
      }

    };

    $event = NULL;
    $dispatcher = $this->createMock(EventDispatcherInterface::class);
    $dispatcher->expects($this->once())->method('dispatch')->willReturnCallback(
      function (object $e, ?string $name = NULL) use (&$event) {
        $this->assertSame(ApexThemeSettingsEvents::FORM_ALTER, $name);
        $event = $e;
        // A sub-module adds and registers its own section.
        $e->setSection('animation', []);
        $e->registerSection('animation', 'apex_animation', 3);
        return $e;
      }
    );

    $form = ['#submit' => ['core_submit']];
    $this->hooks($builder, TRUE, $dispatcher, ['apex_theme_settings', 'apex_animation'])
      ->formAlter($form, $this->formState('apex_theme'));

    $this->assertInstanceOf(ThemeSettingsFormEvent::class, $event);
    $this->assertSame(
      [
        'global' => ['apex_theme_settings', 0],
        'hero' => ['apex_theme_settings', 1],
        'animation' => ['apex_animation', 3],
      ],
      $event->getSectionOrderMap(),
    );
    // Weight = registry index * 100 + sub index; unregistered = count * 100 +
    // 50.
    $this->assertSame(0, $form['apex_settings']['global']['#weight']);
    $this->assertSame(1, $form['apex_settings']['hero']['#weight']);
    $this->assertSame(103, $form['apex_settings']['animation']['#weight']);
    $this->assertSame(250, $form['apex_settings']['unplanned_key']['#weight']);
    $this->assertSame(
      [
        'apex_theme_settings_normalize_values_submit',
        'core_submit',
        'apex_theme_settings_remove_disabled_module_settings_submit',
        'apex_theme_settings_reset_disabled_features_submit',
      ],
      $form['#submit'],
    );
    $this->assertSame(['apex_theme_settings/admin-form'], $form['#attached']['library']);

    // Each tab, or a section without tabs, keeps its type's own callbacks.
    $callbacks = ['core_callback', 'apex_theme_settings.field_layout:preRender'];
    $this->assertSame($callbacks, $form['apex_settings']['global']['tab']['#pre_render']);
    $this->assertArrayNotHasKey('#pre_render', $form['apex_settings']['global']);
    $this->assertSame($callbacks, $form['apex_settings']['hero']['#pre_render']);
  }

  /**
   * Builds the hooks object.
   *
   * @param \Drupal\apex_theme_settings\Service\Settings\ThemeSettingsBuilderInterface $builder
   *   The builder.
   * @param bool $isApex
   *   Whether the theme counts as APEX-based.
   * @param \Symfony\Contracts\EventDispatcher\EventDispatcherInterface $dispatcher
   *   The dispatcher.
   * @param list<string> $order
   *   Provider module names in registry order.
   */
  private function hooks(ThemeSettingsBuilderInterface $builder, bool $isApex, EventDispatcherInterface $dispatcher, array $order = []): ApexThemeSettingsFormAlterHooks {
    $detection = $this->createStub(ThemeDetectionServiceInterface::class);
    $detection->method('isApexBasedTheme')->willReturn($isApex);

    $providers = [];
    foreach ($order as $module) {
      $provider = $this->createStub(ApexFeatureProviderInterface::class);
      $provider->method('getModuleName')->willReturn($module);
      $providers[] = $provider;
    }
    $resolver = $this->createStub(FeatureFormOrderResolverInterface::class);
    $resolver->method('resolveFormOrder')->willReturn($providers);

    $elementInfo = $this->createStub(ElementInfoManagerInterface::class);
    $elementInfo->method('getInfoProperty')->willReturn(['core_callback']);

    return new ApexThemeSettingsFormAlterHooks($builder, $detection, $dispatcher, $resolver, $elementInfo);
  }

  /**
   * A form state whose build args name the theme.
   */
  private function formState(string $theme): FormStateInterface {
    $state = $this->createStub(FormStateInterface::class);
    $state->method('getBuildInfo')->willReturn(['args' => [$theme]]);

    return $state;
  }

}

/**
 * Builder stub with inert methods, so a test overrides only what it needs.
 */
abstract class StubBuilder implements ThemeSettingsBuilderInterface {

  /**
   * {@inheritdoc}
   */
  public function buildForm(array &$form, FormStateInterface $form_state, string $themeName): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildGlobalSettings(array &$form, string $themeName = ''): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildCommentsSettings(array &$form): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildBackToTopSettings(array &$form): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildPreloaderSettings(array &$form): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildPerformanceSettings(array &$form): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildBlueprintSettings(array &$form): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildPageWrapperSettings(array &$form): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeaderSettings(array &$form): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getCoordinatorSectionKeysInOrder(string $themeName): array {
    return [];
  }

}
