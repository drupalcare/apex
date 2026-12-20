<?php

/**
 * @file
 * Twig CS Fixer configuration for the APEX templates.
 */

declare(strict_types=1);

use TwigCsFixer\Config\Config;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Standard\Twig;

$ruleset = new Ruleset();
// Use standard rules but disable some that conflict with Drupal conventions.
$ruleset->addStandard(new Twig());

$config = new Config();
$config->setRuleset($ruleset);

return $config;
