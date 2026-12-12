<?php

declare(strict_types=1);

namespace Drupal\apex_subtheme_helper\Subtheme;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\apex_theme\Hook\ApexThemeHooks;

/**
 * Code moved from apex_publication.theme.
 *
 * Owner rule 2026-11-03: no APEX theme carries a .theme file.
 */
final class ApexPublication implements SubthemeInterface {

  /**
   * The theme this class serves; equals its service id suffix.
   */
  public const THEME = 'apex_publication';

  public function __construct(
    private readonly TimeInterface $time,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountProxyInterface $currentUser,
    private readonly TranslationInterface $translation,
  ) {}

  /**
   * {@inheritdoc}
   *
   * Supplies the data behind the masthead strip that opens every
   * apex_publication page. It passes variables only and attaches no
   * libraries; the masthead is chrome, so there is no is_front
   * short-circuit.
   *
   * @param array<mixed> $variables
   *   The preprocess variables array. Typed wider than the interface because
   *   ApexThemeHooks::applyCacheability() declares `@param-out array<mixed>`.
   */
  public function preprocessPage(array &$variables): void {
    $metadata = CacheableMetadata::createFromRenderArray($variables);

    $variables['apex_publication_masthead'] =
      $this->dateline($metadata)
      + $this->nameplate($metadata)
      + $this->signin($metadata);

    // The base theme's one implementation (apex_theme is installed: this
    // code only runs on an APEX theme).
    ApexThemeHooks::applyCacheability($variables, $metadata);
  }

  /**
   * Builds the masthead's dateline.
   *
   * Returns a machine-readable date for the `<time>` element and a display
   * string from Drupal's date formatter (not Twig's `date` filter), so it
   * honors the site's timezone and language. The pattern is translated
   * because date component order is locale-specific.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $metadata
   *   Collects the cacheability of the generated dateline.
   *
   * @return array{date_iso: string, date_text: string}
   *   The masthead's date props.
   */
  private function dateline(CacheableMetadata $metadata): array {
    $request_time = $this->time->getRequestTime();

    // Drupal sets the default timezone per user, so the calendar date -
    // and therefore the render - varies by timezone.
    $timezone = new \DateTimeZone(date_default_timezone_get());
    $now = (new \DateTimeImmutable('@' . $request_time))
      ->setTimezone($timezone);
    $metadata->addCacheContexts(['timezone']);

    // A printed calendar date is only valid until the reader's local midnight.
    $metadata->mergeCacheMaxAge(
      $now->modify('tomorrow midnight')->getTimestamp() - $request_time
    );

    return [
      'date_iso' => $now->format('Y-m-d'),
      'date_text' => (string) $this->dateFormatter
        ->format($request_time, 'custom', (string) $this->translation->translate('l, F j, Y')),
    ];
  }

  /**
   * Builds the masthead's nameplate and tagline.
   *
   * The site name and slogan. Whether they render is decided in Twig: the
   * masthead offers a nameplate only when the `header` region is empty, so a
   * site with its own branding block is never branded twice.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $metadata
   *   Collects the cacheability of the site config and the front-page URL.
   *
   * @return array{nameplate_text: string, nameplate_url: string, tagline: string}
   *   The masthead's brand props.
   */
  private function nameplate(CacheableMetadata $metadata): array {
    $site = $this->configFactory->get('system.site');
    $metadata->addCacheableDependency($site);

    $generated = Url::fromRoute('<front>')->toString(TRUE);
    $metadata->addCacheableDependency($generated);

    return [
      'nameplate_text' => (string) $site->get('name'),
      'nameplate_url' => $generated->getGeneratedUrl(),
      'tagline' => (string) $site->get('slogan'),
    ];
  }

  /**
   * Builds the masthead's reader-account link.
   *
   * The strip always offers the account door: sign-in for anonymous readers,
   * the account page for signed-in ones. Only the flag is returned; the
   * labels are chosen in Twig so they stay lazily translatable.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $metadata
   *   Collects the cacheability of the generated URL.
   *
   * @return array{signin_authenticated: bool, signin_url: string}
   *   The masthead's account props.
   */
  private function signin(CacheableMetadata $metadata): array {
    $authenticated = $this->currentUser->isAuthenticated();

    // The link differs for authenticated readers - a role-level split,
    // not a per-user one, so the cheaper context is the right one.
    $metadata->addCacheContexts(['user.roles:authenticated']);

    $generated = Url::fromRoute($authenticated ? 'user.page' : 'user.login')
      ->toString(TRUE);
    $metadata->addCacheableDependency($generated);

    return [
      'signin_authenticated' => $authenticated,
      'signin_url' => $generated->getGeneratedUrl(),
    ];
  }

}
