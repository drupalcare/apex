<?php

declare(strict_types=1);

use TwigCsFixer\Config\Config;
use TwigCsFixer\Ruleset\Ruleset;

$ruleset = new Ruleset();
// Use standard rules but disable some that conflict with Drupal conventions
$ruleset->addStandard(new TwigCsFixer\Standard\Twig());

$config = new Config();
$config->setRuleset($ruleset);

return $config;
