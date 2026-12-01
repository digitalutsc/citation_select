<?php

namespace Drupal\citation_select_test;

use Drupal\citation_select\HumanNameParser;

/**
 * The module's name parser, with its library loaded quietly.
 *
 * @see \Drupal\citation_select_test\VendorClassLoader
 */
class TestHumanNameParser extends HumanNameParser {

  /**
   * {@inheritdoc}
   */
  public function __construct() {
    VendorClassLoader::load();
    parent::__construct();
  }

}
