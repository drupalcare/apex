<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_injector\Unit\Service\Injector;

use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex_injector\Service\Injector\InjectorAttacher;
use Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface;
use Drupal\apex_injector\Service\Injector\InjectorOptionsProviderInterface;
use Drupal\apex_injector\Service\Injector\InjectorSanitizerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Each gate in front of an injection stops it on its own.
 *
 * Every gate test leaves exactly one gate closed and every collaborator
 * behind it willing: the file "exists", the read returns CSS, the sanitizer
 * returns CSS. So the closed gate is the only reason nothing is attached,
 * and removing or inverting it attaches something. Each group has a control
 * where every gate is open and the injection happens.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(InjectorAttacher::class)]
#[Group('apex_injector')]
final class InjectorAttacherTest extends UnitTestCase {

  /**
   * The theme every call is made for.
   */
  private const THEME = 'apex_theme';

  /**
   * CSS as stored in the file.
   */
  private const RAW_CSS = '.a { color: red; }';

  /**
   * CSS as the sanitizer returns it.
   */
  private const PROCESSED_CSS = '.a{color:red}';

  /**
   * Builds an attacher over the given collaborators.
   *
   * @param array<string, bool> $settings
   *   Enable flags by setting name; a missing one reads as NULL.
   * @param \Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface $fileManager
   *   The file manager.
   * @param \Drupal\apex_injector\Service\Injector\InjectorSanitizerInterface|null $sanitizer
   *   The sanitizer, or NULL for one that is never expected to matter.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface|null $inlineCssInjector
   *   The inline injector, or NULL for one that is never expected to matter.
   *
   * @return \Drupal\apex_injector\Service\Injector\InjectorAttacher
   *   The service under test.
   */
  private function attacher(
    array $settings,
    InjectorFileManagerInterface $fileManager,
    ?InjectorSanitizerInterface $sanitizer = NULL,
    ?ApexInlineCssInjectorInterface $inlineCssInjector = NULL,
  ): InjectorAttacher {
    $themeSettings = $this->createMock(ThemeSettingsProvider::class);
    $themeSettings->method('getSetting')->willReturnCallback(
      static fn (string $name, ?string $theme = NULL): ?bool => $theme === self::THEME
        ? ($settings[$name] ?? NULL)
        : NULL,
    );

    return new InjectorAttacher(
      $fileManager,
      $sanitizer ?? $this->createMock(InjectorSanitizerInterface::class),
      $inlineCssInjector ?? $this->createMock(ApexInlineCssInjectorInterface::class),
      $themeSettings,
    );
  }

  /**
   * A file manager where the inline file exists and holds the given content.
   *
   * @param bool $exists
   *   What inlineCssFileExists() answers.
   * @param string $content
   *   What readInlineCssFile() returns.
   *
   * @return \Drupal\apex_injector\Service\Injector\InjectorFileManagerInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The mock.
   */
  private function inlineFileManager(bool $exists, string $content = self::RAW_CSS): InjectorFileManagerInterface {
    $fileManager = $this->createMock(InjectorFileManagerInterface::class);
    $fileManager->method('inlineCssFileExists')->with(self::THEME)->willReturn($exists);
    $fileManager->method('readInlineCssFile')->with(self::THEME)->willReturn($content);

    return $fileManager;
  }

  /**
   * A sanitizer that turns the stored CSS into the given output.
   *
   * @param string $output
   *   What processCss() returns.
   *
   * @return \Drupal\apex_injector\Service\Injector\InjectorSanitizerInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The mock.
   */
  private function sanitizer(string $output): InjectorSanitizerInterface {
    $sanitizer = $this->createMock(InjectorSanitizerInterface::class);
    $sanitizer->method('processCss')->willReturn($output);

    return $sanitizer;
  }

  /**
   * An inline injector that must never be called.
   *
   * @return \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface
   *   The mock.
   */
  private function injectorNeverCalled(): ApexInlineCssInjectorInterface {
    $injector = $this->createMock(ApexInlineCssInjectorInterface::class);
    $injector->expects($this->never())->method('inject');

    return $injector;
  }

  /**
   * Control: every gate open, the sanitized CSS is injected once.
   */
  public function testInlineCssIsInjectedWhenEveryGateIsOpen(): void {
    $injector = $this->createMock(ApexInlineCssInjectorInterface::class);
    $injector->expects($this->once())
      ->method('inject')
      ->with($this->anything(), self::PROCESSED_CSS, 'apex_injector', 'inline');

    $attachments = [];
    $this->attacher(
      [InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON => TRUE],
      $this->inlineFileManager(TRUE),
      $this->sanitizer(self::PROCESSED_CSS),
      $injector,
    )->attachInlineCss($attachments, self::THEME);
  }

  /**
   * The enable flag off: nothing is read or injected.
   */
  public function testInlineCssIsNotInjectedWhenDisabled(): void {
    $attachments = [];
    $this->attacher(
      [InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON => FALSE],
      $this->inlineFileManager(TRUE),
      $this->sanitizer(self::PROCESSED_CSS),
      $this->injectorNeverCalled(),
    )->attachInlineCss($attachments, self::THEME);
  }

  /**
   * No file: it is not read, and nothing is injected.
   *
   * The read is primed with CSS, as a stale cache or a racing write could
   * leave it, so only the existence gate stands between it and the page.
   */
  public function testInlineCssIsNotInjectedWhenTheFileIsMissing(): void {
    $fileManager = $this->inlineFileManager(FALSE);
    $fileManager->expects($this->never())->method('readInlineCssFile');

    $attachments = [];
    $this->attacher(
      [InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON => TRUE],
      $fileManager,
      $this->sanitizer(self::PROCESSED_CSS),
      $this->injectorNeverCalled(),
    )->attachInlineCss($attachments, self::THEME);
  }

  /**
   * An empty file is not sent to the sanitizer or injected.
   */
  public function testInlineCssIsNotInjectedWhenTheFileIsEmpty(): void {
    $sanitizer = $this->sanitizer(self::PROCESSED_CSS);
    $sanitizer->expects($this->never())->method('processCss');

    $attachments = [];
    $this->attacher(
      [InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON => TRUE],
      $this->inlineFileManager(TRUE, ''),
      $sanitizer,
      $this->injectorNeverCalled(),
    )->attachInlineCss($attachments, self::THEME);
  }

  /**
   * CSS the sanitizer strips to nothing is not injected as an empty tag.
   */
  public function testInlineCssIsNotInjectedWhenEmptyAfterSanitizing(): void {
    $attachments = [];
    $this->attacher(
      [InjectorOptionsProviderInterface::SETTING_CSS_INLINE_ON => TRUE],
      $this->inlineFileManager(TRUE),
      $this->sanitizer(''),
      $this->injectorNeverCalled(),
    )->attachInlineCss($attachments, self::THEME);
  }

  /**
   * The two file-backed libraries and what gates each.
   *
   * @return array<string, array{string, string, string, string}>
   *   Enable setting, existence method, library, attach method.
   */
  public static function libraries(): array {
    return [
      'dynamic CSS' => [
        InjectorOptionsProviderInterface::SETTING_CSS_DYNAMIC_ON,
        'dynamicCssFileExists',
        'apex_injector/css-dynamic',
        'attachDynamicCss',
      ],
      'dynamic JS' => [
        InjectorOptionsProviderInterface::SETTING_JS_DYNAMIC_ON,
        'dynamicJsFileExists',
        'apex_injector/js-dynamic',
        'attachDynamicJs',
      ],
    ];
  }

  /**
   * Control: enabled with a file, the library is attached.
   *
   * @param string $setting
   *   The enable flag.
   * @param string $existsMethod
   *   The file manager's existence check.
   * @param string $library
   *   The library that must be attached.
   * @param string $attachMethod
   *   The attacher method under test.
   */
  #[DataProvider('libraries')]
  public function testTheLibraryIsAttachedWhenEnabledWithAFile(string $setting, string $existsMethod, string $library, string $attachMethod): void {
    $attachments = $this->attachLibrary([$setting => TRUE], $existsMethod, TRUE, $attachMethod);

    $this->assertSame([$library], $attachments['#attached']['library'] ?? []);
  }

  /**
   * Disabled, the library is not attached even though the file exists.
   *
   * @param string $setting
   *   The enable flag.
   * @param string $existsMethod
   *   The file manager's existence check.
   * @param string $library
   *   The library that must not be attached.
   * @param string $attachMethod
   *   The attacher method under test.
   */
  #[DataProvider('libraries')]
  public function testTheLibraryIsNotAttachedWhenDisabled(string $setting, string $existsMethod, string $library, string $attachMethod): void {
    $attachments = $this->attachLibrary([$setting => FALSE], $existsMethod, TRUE, $attachMethod);

    $this->assertSame([], $attachments, $library . ' was attached while disabled.');
  }

  /**
   * Enabled without a file, the library is not attached.
   *
   * The library points at the file; attached without it, the page requests
   * a missing asset.
   *
   * @param string $setting
   *   The enable flag.
   * @param string $existsMethod
   *   The file manager's existence check.
   * @param string $library
   *   The library that must not be attached.
   * @param string $attachMethod
   *   The attacher method under test.
   */
  #[DataProvider('libraries')]
  public function testTheLibraryIsNotAttachedWhenTheFileIsMissing(string $setting, string $existsMethod, string $library, string $attachMethod): void {
    $attachments = $this->attachLibrary([$setting => TRUE], $existsMethod, FALSE, $attachMethod);

    $this->assertSame([], $attachments, $library . ' was attached with no file.');
  }

  /**
   * Runs one library attach method and returns the attachments.
   *
   * @param array<string, bool> $settings
   *   Enable flags by setting name.
   * @param string $existsMethod
   *   The file manager's existence check.
   * @param bool $exists
   *   What the existence check answers.
   * @param string $attachMethod
   *   The attacher method to run.
   *
   * @return array<string, mixed>
   *   The attachments after the call.
   */
  private function attachLibrary(array $settings, string $existsMethod, bool $exists, string $attachMethod): array {
    $fileManager = $this->createMock(InjectorFileManagerInterface::class);
    $fileManager->method($existsMethod)->with(self::THEME)->willReturn($exists);

    $attachments = [];
    $this->attacher($settings, $fileManager, NULL, $this->injectorNeverCalled())
      ->$attachMethod($attachments, self::THEME);

    return $attachments;
  }

}
