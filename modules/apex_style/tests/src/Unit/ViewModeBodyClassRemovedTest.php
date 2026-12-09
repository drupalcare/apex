<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_style\Unit;

use Drupal\apex_style\ApexStyleDefaults;
use Drupal\apex_style\Feature\ApexStyleFeatureProvider;
use Drupal\apex_style\Service\Style\BodyClassBuilder;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The `view-mode-{MODE}` body class was deleted; it could only ever be full.
 *
 * The canonical route's `_entity_view` default is hardcoded to
 * `"{entity_type_id}.full"` by `DefaultHtmlRouteProvider::getCanonicalRoute()`
 * (`core/lib/Drupal/Core/Entity/Routing/DefaultHtmlRouteProvider.php:219`),
 * so the class could only ever be `view-mode-full`. Removed: the
 * `style__body_class_view_mode_on` setting (schema key, form field, constant,
 * `SCHEMA_DEFAULTS` entry, feature-provider key) and
 * `BodyClassBuilder::addViewModeClass()`.
 *
 * Every assertion is a negative, so each carries a positive control: a
 * sibling setting/method still present is checked first.
 *
 * @group apex_style
 */
#[Group('apex_style')]
final class ViewModeBodyClassRemovedTest extends UnitTestCase {

  /**
   * The control: a sibling constant, method and schema key still exist.
   */
  public function testControlsStillExist(): void {
    self::assertTrue(
      defined(ApexStyleDefaults::class . '::BODY_CLASS_USER_ID'),
      'The control constant is missing, so the constant check below cannot '
      . 'be trusted to distinguish "deleted" from "lookup is broken".',
    );
    self::assertTrue(method_exists(BodyClassBuilder::class, 'buildClasses'));
    self::assertArrayHasKey(
      'style__body_class_user_id_on',
      ApexStyleDefaults::SCHEMA_DEFAULTS,
    );
  }

  /**
   * The owner constant and its SCHEMA_DEFAULTS entry are gone.
   */
  public function testOwnerConstantDoesNotExist(): void {
    self::assertFalse(
      defined(ApexStyleDefaults::class . '::BODY_CLASS_VIEW_MODE'),
      'ApexStyleDefaults::BODY_CLASS_VIEW_MODE was deleted under B9-A. If it '
      . 'has reappeared, the setting needs a real route that can emit more '
      . 'than one view mode, or it is a leftover to delete again.',
    );
    self::assertArrayNotHasKey(
      'style__body_class_view_mode_on',
      ApexStyleDefaults::SCHEMA_DEFAULTS,
    );
  }

  /**
   * The BodyClassBuilder::addViewModeClass() method is gone.
   */
  public function testBuilderMethodDoesNotExist(): void {
    self::assertFalse(
      method_exists(BodyClassBuilder::class, 'addViewModeClass'),
      'BodyClassBuilder::addViewModeClass() was deleted under B9-A (it could '
      . 'only ever emit view-mode-full).',
    );
  }

  /**
   * The config schema no longer declares the key.
   */
  public function testSchemaKeyDoesNotExist(): void {
    $path = __DIR__ . '/../../../config/schema/apex_style.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    $schema = $decoded['apex_apex_style.theme_settings']['mapping'];

    self::assertArrayHasKey(
      'style__body_class_user_id_on',
      $schema,
      'The control key is missing from schema, so the check below cannot be '
      . 'trusted.',
    );
    self::assertArrayNotHasKey('style__body_class_view_mode_on', $schema);
  }

  /**
   * The feature provider no longer advertises the deleted key.
   */
  public function testFeatureProviderDoesNotListTheKey(): void {
    $keys = (new ApexStyleFeatureProvider())->getSettingsKeys();

    self::assertContains(
      'style__body_class_user_id_on',
      $keys,
      'The control key is missing from the feature provider, so the check '
      . 'below cannot be trusted.',
    );
    self::assertNotContains('style__body_class_view_mode_on', $keys);
  }

}
