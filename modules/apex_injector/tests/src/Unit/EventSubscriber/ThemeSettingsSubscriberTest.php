<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_injector\Unit\EventSubscriber;

use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex_injector\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface;
use Drupal\apex_injector\Service\Injector\InjectorOptionsProviderInterface;
use Drupal\apex_injector\Service\Injector\InjectorSanitizerInterface;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the code-injection permission gate on the theme-settings form.
 *
 * Arbitrary site-wide JS/CSS injection must be gated by the dedicated
 * 'administer apex code injection' permission: the section is hidden
 * without it, and the submit handler refuses to write files.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ThemeSettingsSubscriber::class)]
#[Group('apex_injector')]
final class ThemeSettingsSubscriberTest extends UnitTestCase {

  /**
   * The permission the section is gated by.
   */
  private const PERMISSION = 'administer apex code injection';

  /**
   * Builds a subscriber whose current user has (or lacks) the permission.
   *
   * @param bool $hasPermission
   *   Whether the current user holds the injection permission.
   * @param \Drupal\Core\Config\ConfigFactoryInterface|null $configFactory
   *   Optional config factory (to assert submit behavior).
   * @param \Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface|null $fileManager
   *   Optional file manager (to assert which files submit writes).
   * @param \Drupal\apex_injector\Service\Injector\InjectorSanitizerInterface|null $sanitizer
   *   Optional sanitizer (to decide what submit is left to write).
   *
   * @return \Drupal\apex_injector\EventSubscriber\ThemeSettingsSubscriber
   *   The subscriber under test.
   */
  private function subscriber(
    bool $hasPermission,
    ?ConfigFactoryInterface $configFactory = NULL,
    ?InjectorFileManagerInterface $fileManager = NULL,
    ?InjectorSanitizerInterface $sanitizer = NULL,
  ): ThemeSettingsSubscriber {
    $currentUser = $this->createMock(AccountProxyInterface::class);
    $currentUser->method('hasPermission')->willReturnCallback(
      static fn(string $perm): bool => $perm === self::PERMISSION
        && $hasPermission,
    );

    if ($configFactory === NULL) {
      $configFactory = $this->createMock(ConfigFactoryInterface::class);
      $configFactory->method('getEditable')
        ->willReturn($this->createMock(Config::class));
    }

    $subscriber = new ThemeSettingsSubscriber(
      $fileManager ?? $this->createMock(InjectorFileManagerInterface::class),
      $sanitizer ?? $this->createMock(InjectorSanitizerInterface::class),
      $configFactory,
      $currentUser,
    );
    $subscriber->setStringTranslation($this->getStringTranslationStub());
    $subscriber->setThemeSettingsProvider(
      $this->createMock(ThemeSettingsProvider::class),
    );
    return $subscriber;
  }

  /**
   * Runs the form-alter and returns the resulting form array.
   *
   * @param \Drupal\apex_injector\EventSubscriber\ThemeSettingsSubscriber $subscriber
   *   The subscriber.
   *
   * @return array<string, mixed>
   *   The altered form.
   */
  private function alteredForm(ThemeSettingsSubscriber $subscriber): array {
    // FormBuilder::prepareForm() gives every form object with a submitForm()
    // the '::submitForm' handler before any alter runs.
    $event = new ThemeSettingsFormEvent(
      ['apex_settings' => [], '#submit' => ['::submitForm']],
      $this->createMock(FormStateInterface::class),
      'apex_theme',
    );
    $subscriber->onThemeSettingsFormAlter($event);
    return $event->getForm();
  }

  /**
   * With the permission, the Code Injection section is accessible.
   */
  public function testSectionVisibleWithPermission(): void {
    $form = $this->alteredForm($this->subscriber(TRUE));

    $this->assertTrue(
      $form['apex_settings']['code_fusion']['#access'],
    );
  }

  /**
   * Without the permission, the whole section is hidden via #access.
   */
  public function testSectionHiddenWithoutPermission(): void {
    $form = $this->alteredForm($this->subscriber(FALSE));

    $this->assertFalse(
      $form['apex_settings']['code_fusion']['#access'],
    );
  }

  /**
   * The submit handler runs before core's save, not after it.
   *
   * Appended, it ran after ThemeSettingsForm::submitForm() had already saved
   * the code values into config.
   */
  public function testSubmitHandlerRunsBeforeCoreSave(): void {
    $subscriber = $this->subscriber(FALSE);
    $form = $this->alteredForm($subscriber);

    $this->assertSame(
      [[$subscriber, 'submitForm'], '::submitForm'],
      $form['#submit'],
    );
  }

  /**
   * Builds a form state the submit handler will run all the way through.
   *
   * The handler returns early on an empty theme name read from the build
   * info, which would make the assertion below hold with the permission guard
   * deleted. Naming the theme makes the permission the only remaining reason
   * no file is written.
   *
   * @return \Drupal\Core\Form\FormStateInterface
   *   A form state carrying a theme name in its build info.
   */
  private function formStateWithTheme(): FormStateInterface {
    $formState = $this->createMock(FormStateInterface::class);
    $formState->method('getBuildInfo')->willReturn(
      ['args' => ['apex_theme']],
    );
    return $formState;
  }

  /**
   * The file-manager methods the submit handler writes or deletes through.
   */
  private const FILE_METHODS = [
    'writeInlineCssFile',
    'deleteInlineCssFile',
    'writeDynamicCssFile',
    'deleteDynamicCssFile',
    'writeDynamicJsFile',
    'deleteDynamicJsFile',
  ];

  /**
   * The submit handler refuses to write or delete files without permission.
   */
  public function testSubmitGuardBlocksWithoutPermission(): void {
    $fileManager = $this->createMock(InjectorFileManagerInterface::class);
    foreach (self::FILE_METHODS as $method) {
      $fileManager->expects($this->never())->method($method);
    }

    $subscriber = $this->subscriber(FALSE, NULL, $fileManager);

    $form = [];
    $subscriber->submitForm($form, $this->formStateWithTheme());
  }

  /**
   * Stale code copies are cleared from config for every account.
   *
   * Clearing writes no code, so it does not wait for the permission: a copy
   * an earlier save left in config would otherwise ride every config export
   * until a permitted account happened to save.
   *
   * @param bool $hasPermission
   *   Whether the current user holds the injection permission.
   */
  #[DataProvider('permissionProvider')]
  public function testSubmitClearsStaleCodeKeysForEveryAccount(bool $hasPermission): void {
    $cleared = [];
    $config = $this->createMock(Config::class);
    $config->method('clear')->willReturnCallback(
      function (string $key) use (&$cleared, $config): Config {
        $cleared[] = $key;
        return $config;
      },
    );
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('getEditable')
      ->with('apex_theme.settings')
      ->willReturn($config);

    $form = [];
    $this->subscriber($hasPermission, $configFactory)
      ->submitForm($form, $this->formStateWithTheme());

    sort($cleared);
    $this->assertSame(
      [
        'css_dynamic_content',
        'css_inline_content',
        'injector__css_dynamic',
        'injector__css_inline',
        'injector__js_dynamic',
        'injector__last_updated',
        'js_dynamic_content',
      ],
      $cleared,
    );
  }

  /**
   * The code values leave the form state for every account.
   *
   * Without the permission the form builder fills the hidden textareas from
   * the files, and core saves whatever is left in the form state. The values
   * must be gone for both accounts, before the permission decides anything.
   *
   * @param bool $hasPermission
   *   Whether the current user holds the injection permission.
   */
  #[DataProvider('permissionProvider')]
  public function testSubmitRemovesTheCodeValuesForEveryAccount(bool $hasPermission): void {
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('getEditable')
      ->willReturn($this->createMock(Config::class));

    $formState = new FormState();
    $formState->setBuildInfo(['args' => ['apex_theme']]);
    $formState->setValues([
      'css_inline_content' => '.a{}',
      'css_dynamic_content' => '.b{}',
      'js_dynamic_content' => 'window.c = 1;',
      'injector__css_inline_on' => 1,
    ]);

    $form = [];
    $this->subscriber($hasPermission, $configFactory)
      ->submitForm($form, $formState);

    $this->assertSame(
      ['injector__css_inline_on' => 1],
      $formState->getValues(),
    );
  }

  /**
   * Both sides of the permission.
   *
   * @return array<string, array{bool}>
   *   Whether the account holds the permission.
   */
  public static function permissionProvider(): array {
    return [
      'without the permission' => [FALSE],
      'with the permission' => [TRUE],
    ];
  }

  /**
   * The control for the guard: with the permission, the files ARE managed.
   *
   * Without this, testSubmitGuardBlocksWithoutPermission cannot tell a
   * working guard from a handler that never reached the file manager. The
   * form state enables nothing, so each of the three files is deleted.
   */
  public function testSubmitManagesFilesWithPermission(): void {
    $fileManager = $this->createMock(InjectorFileManagerInterface::class);
    foreach (self::FILE_METHODS as $method) {
      $fileManager->expects(
        str_starts_with($method, 'delete') ? $this->once() : $this->never(),
      )->method($method)->with('apex_theme');
    }

    $subscriber = $this->subscriber(TRUE, NULL, $fileManager);

    $form = [];
    $subscriber->submitForm($form, $this->formStateWithTheme());
  }

  /**
   * Without a theme name in the build info, nothing is cleared or written.
   *
   * The account holds the permission, so the empty-name guard is the only
   * reason the handler stops before config and the file manager.
   */
  public function testSubmitWithoutAThemeNameTouchesNothing(): void {
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->expects($this->never())->method('getEditable');

    $fileManager = $this->createMock(InjectorFileManagerInterface::class);
    foreach (self::FILE_METHODS as $method) {
      $fileManager->expects($this->never())->method($method);
    }

    $formState = $this->createMock(FormStateInterface::class);
    $formState->method('getBuildInfo')->willReturn([]);

    $form = [];
    $this->subscriber(TRUE, $configFactory, $fileManager)
      ->submitForm($form, $formState);
  }

  /**
   * A disabled toggle deletes its file even when its textarea holds code.
   *
   * Deleting is what makes the toggle reset what it gates: the file is the
   * stored value, so writing it would keep the code live.
   */
  public function testADisabledToggleDeletesItsFileDespiteContent(): void {
    $fileManager = $this->createMock(InjectorFileManagerInterface::class);
    foreach (self::FILE_METHODS as $method) {
      $fileManager->expects(
        str_starts_with($method, 'delete') ? $this->once() : $this->never(),
      )->method($method)->with('apex_theme');
    }

    $sanitizer = $this->createMock(InjectorSanitizerInterface::class);
    $sanitizer->method('processCss')->willReturnArgument(0);

    $formState = new FormState();
    $formState->setBuildInfo(['args' => ['apex_theme']]);
    $formState->setValues([
      InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON => 0,
      InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON => 0,
      InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON => 0,
      'css_inline_content' => '.a{color:red}',
      'css_dynamic_content' => '.b{color:red}',
      'js_dynamic_content' => 'window.c = 1;',
    ]);

    $form = [];
    $this->subscriber(TRUE, NULL, $fileManager, $sanitizer)
      ->submitForm($form, $formState);
  }

  /**
   * JavaScript is written verbatim, never run through the CSS sanitizer.
   */
  public function testJavascriptIsWrittenVerbatim(): void {
    $fileManager = $this->createMock(InjectorFileManagerInterface::class);
    $fileManager->expects($this->once())
      ->method('writeDynamicJsFile')
      ->with('apex_theme', "// c\nalert(1)");
    $fileManager->expects($this->never())->method('deleteDynamicJsFile');

    $sanitizer = $this->createMock(InjectorSanitizerInterface::class);
    $sanitizer->expects($this->never())->method('processCss');

    $form = [];
    $this->subscriber(TRUE, NULL, $fileManager, $sanitizer)
      ->submitForm($form, $this->formStateEnabling(
        InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON,
        'js_dynamic_content',
        "// c\nalert(1)",
      ));
  }

  /**
   * JavaScript enabled with empty content deletes its file and writes nothing.
   *
   * H24 I11: the enabled-but-empty branch of processFileContent() had a pin
   * for the CSS files only.
   */
  public function testEnabledJavascriptWithEmptyContentDeletesItsFile(): void {
    $fileManager = $this->createMock(InjectorFileManagerInterface::class);
    $fileManager->expects($this->once())
      ->method('deleteDynamicJsFile')
      ->with('apex_theme');
    $fileManager->expects($this->never())->method('writeDynamicJsFile');

    $form = [];
    $this->subscriber(TRUE, NULL, $fileManager)
      ->submitForm($form, $this->formStateEnabling(
        InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON,
        'js_dynamic_content',
        '',
      ));
  }

  /**
   * The two sanitized CSS files and the methods that manage each.
   *
   * @return array<string, array{string, string, string, string}>
   *   Enable setting, content field, write method, delete method.
   */
  public static function sanitizedFileProvider(): array {
    return [
      'inline CSS' => [
        InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON,
        'css_inline_content',
        'writeInlineCssFile',
        'deleteInlineCssFile',
      ],
      'dynamic CSS' => [
        InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON,
        'css_dynamic_content',
        'writeDynamicCssFile',
        'deleteDynamicCssFile',
      ],
    ];
  }

  /**
   * CSS that is empty after sanitizing deletes the file instead of writing.
   *
   * The account holds the permission, the file is enabled and the submitted
   * content is not empty, so the sanitizer's empty answer is the only reason
   * not to write. Writing it would leave an empty file that the attacher
   * still finds and links.
   *
   * @param string $setting
   *   The enable flag.
   * @param string $field
   *   The content field.
   * @param string $writeMethod
   *   The file manager write method.
   * @param string $deleteMethod
   *   The file manager delete method.
   */
  #[DataProvider('sanitizedFileProvider')]
  public function testContentEmptyAfterSanitizingDeletesTheFile(string $setting, string $field, string $writeMethod, string $deleteMethod): void {
    $fileManager = $this->createMock(InjectorFileManagerInterface::class);
    $fileManager->expects($this->never())->method($writeMethod);
    $fileManager->expects($this->once())->method($deleteMethod)->with('apex_theme');

    $sanitizer = $this->createMock(InjectorSanitizerInterface::class);
    $sanitizer->expects($this->once())
      ->method('processCss')
      ->with('.a{behavior:url(x.htc)}')
      ->willReturn('');

    $form = [];
    $this->subscriber(TRUE, NULL, $fileManager, $sanitizer)
      ->submitForm($form, $this->formStateEnabling($setting, $field, '.a{behavior:url(x.htc)}'));
  }

  /**
   * Control: CSS that survives sanitizing is written, sanitized.
   *
   * @param string $setting
   *   The enable flag.
   * @param string $field
   *   The content field.
   * @param string $writeMethod
   *   The file manager write method.
   * @param string $deleteMethod
   *   The file manager delete method.
   */
  #[DataProvider('sanitizedFileProvider')]
  public function testContentLeftAfterSanitizingIsWritten(string $setting, string $field, string $writeMethod, string $deleteMethod): void {
    $fileManager = $this->createMock(InjectorFileManagerInterface::class);
    $fileManager->expects($this->once())->method($writeMethod)->with('apex_theme', '.a{color:red}');
    $fileManager->expects($this->never())->method($deleteMethod);

    $sanitizer = $this->createMock(InjectorSanitizerInterface::class);
    $sanitizer->method('processCss')->willReturn('.a{color:red}');

    $form = [];
    $this->subscriber(TRUE, NULL, $fileManager, $sanitizer)
      ->submitForm($form, $this->formStateEnabling($setting, $field, '.a { color: red; }'));
  }

  /**
   * A form state for apex_theme with one injection enabled and filled.
   *
   * @param string $setting
   *   The enable flag to switch on.
   * @param string $field
   *   The content field to fill.
   * @param string $content
   *   The submitted content.
   *
   * @return \Drupal\Core\Form\FormStateInterface
   *   The form state.
   */
  private function formStateEnabling(string $setting, string $field, string $content): FormStateInterface {
    $formState = new FormState();
    $formState->setBuildInfo(['args' => ['apex_theme']]);
    $formState->setValues([
      $setting => 1,
      $field => $content,
    ]);

    return $formState;
  }

}
