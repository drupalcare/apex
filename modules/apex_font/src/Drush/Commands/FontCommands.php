<?php

declare(strict_types=1);

namespace Drupal\apex_font\Drush\Commands;

use Drupal\apex_font\Service\Font\FontDataProviderInterface;
use Drupal\apex_font\Service\Font\FontLibraryBuilderInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush commands for testing and validating fonts.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class FontCommands extends DrushCommands {

  /**
   * Constructs a FontCommands object.
   *
   * @param \Drupal\apex_font\Service\Font\FontDataProviderInterface $dataProvider
   *   The font data provider.
   * @param \Drupal\apex_font\Service\Font\FontLibraryBuilderInterface $libraryBuilder
   *   The font library builder.
   * @param \Drupal\Core\Extension\ExtensionPathResolver $extensionPathResolver
   *   The extension path resolver.
   */
  public function __construct(
    private readonly FontDataProviderInterface $dataProvider,
    private readonly FontLibraryBuilderInterface $libraryBuilder,
    private readonly ExtensionPathResolver $extensionPathResolver,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('apex_font.data_provider'),
      $container->get('apex_font.library_builder'),
      $container->get('extension.path.resolver'),
    );
  }

  /**
   * Test all font libraries and validate CSS file existence.
   */
  #[CLI\Command(name: 'apex:font:test', aliases: ['aft'])]
  #[CLI\Usage(name: 'drush apex:font:test', description: 'Test all font libraries')]
  public function testFonts(): void {
    $this->io()->title('Testing APEX Font Libraries');

    $categories = [
      FontDataProviderInterface::CATEGORY_GLOBAL => 'Global',
      FontDataProviderInterface::CATEGORY_HEADING => 'Heading',
      FontDataProviderInterface::CATEGORY_SITE_NAME => 'Site Name',
      FontDataProviderInterface::CATEGORY_SPECIAL => 'Special',
    ];

    $allFonts = $this->dataProvider->getAllFonts();
    $assetsPath = $this->extensionPathResolver->getPath('module', 'apex_font') . '/assets';

    $totalFonts = 0;
    $missingFiles = [];
    $validFonts = 0;

    foreach ($categories as $category => $label) {
      if (!is_string($category)) {
        continue;
      }
      $fonts = $allFonts[$category] ?? [];
      $this->io()->section("$label Fonts (" . count($fonts) . ")");

      foreach ($fonts as $fontId => $fontData) {
        if (!is_string($fontId)) {
          continue;
        }
        $totalFonts++;

        // Build library to check structure (validates font ID and category
        // wiring).
        $this->libraryBuilder->buildGoogleFontLibrary($fontId, $category, TRUE);

        // Check CSS file exists.
        $cssSubfolder = match ($category) {
          FontDataProviderInterface::CATEGORY_GLOBAL => 'global',
          FontDataProviderInterface::CATEGORY_HEADING => 'head',
          FontDataProviderInterface::CATEGORY_SITE_NAME => 'site-name',
          FontDataProviderInterface::CATEGORY_SPECIAL => 'special',
          default => 'global',
        };

        $cssFile = "$assetsPath/css/$cssSubfolder/apex-$fontId.css";
        $cssExists = is_file($cssFile);

        // Check local font-face if available.
        $localExists = TRUE;
        if ($fontData['local_available']) {
          $localFile = "$assetsPath/font-face/google-font-$fontId.css";
          $localExists = is_file($localFile);
        }

        if ($cssExists && $localExists) {
          $validFonts++;
          $this->io()->writeln("  <info>✓</info> $fontId - {$fontData['label']}");
        }
        else {
          $issues = [];
          if (!$cssExists) {
            $issues[] = "missing CSS";
            $missingFiles[] = $cssFile;
          }
          if (!$localExists) {
            $issues[] = "missing local font-face";
            $missingFiles[] = "$assetsPath/font-face/google-font-$fontId.css";
          }
          $this->io()->writeln("  <error>✗</error> $fontId - " . implode(', ', $issues));
        }
      }
    }

    // Summary.
    $this->io()->newLine();
    $this->io()->section('Summary');
    $this->io()->writeln("Total fonts: $totalFonts");
    $this->io()->writeln("Valid fonts: <info>$validFonts</info>");
    $this->io()->writeln("Missing files: <error>" . count($missingFiles) . "</error>");

    if (!empty($missingFiles)) {
      $this->io()->newLine();
      $this->io()->writeln("<comment>Missing files:</comment>");
      foreach (array_slice($missingFiles, 0, 10) as $file) {
        $this->io()->writeln("  - $file");
      }
      if (count($missingFiles) > 10) {
        $this->io()->writeln("  ... and " . (count($missingFiles) - 10) . " more");
      }
    }

    // Test library structure.
    $this->io()->newLine();
    $this->io()->section('Library Structure Test');
    $testLibrary = $this->libraryBuilder->buildGoogleFontLibrary('roboto', FontDataProviderInterface::CATEGORY_GLOBAL, TRUE);

    $this->io()->writeln("Sample library (roboto):");
    $this->io()->writeln("  Base CSS (font loading): weight " . ($testLibrary['css']['base'][array_key_first($testLibrary['css']['base'])]['weight'] ?? 'N/A'));
    $this->io()->writeln("  Theme CSS (application): weight " . ($testLibrary['css']['theme'][array_key_first($testLibrary['css']['theme'])]['weight'] ?? 'N/A'));

    // Font Awesome test.
    $this->io()->newLine();
    $this->io()->section('Font Awesome Libraries');
    foreach ($this->dataProvider->getFontAwesomeVersions() as $version => $versionData) {
      $this->io()->writeln("  Version $version: {$versionData['label']}");
    }

    $this->io()->newLine();
    $this->io()->success('Font test complete!');
  }

  /**
   * List all available font libraries.
   */
  #[CLI\Command(name: 'apex:font:list', aliases: ['afl'])]
  #[CLI\Usage(name: 'drush apex:font:list', description: 'List all font libraries')]
  public function listFonts(): void {
    $libraries = $this->libraryBuilder->buildAllLibraries();
    $this->io()->title('Available Font Libraries (' . count($libraries) . ')');

    foreach ($libraries as $name => $library) {
      $this->io()->writeln("  apex_font/$name");
    }
  }

}
