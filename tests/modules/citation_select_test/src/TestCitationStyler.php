<?php

namespace Drupal\citation_select_test;

use Drupal\citation_select\CitationStyler;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;

/**
 * The module's citation styler, with its libraries loaded quietly.
 *
 * @see \Drupal\citation_select_test\VendorClassLoader
 */
class TestCitationStyler extends CitationStyler {

  /**
   * {@inheritdoc}
   */
  public function __construct(ConfigFactoryInterface $config_factory, LanguageManagerInterface $language_manager, EntityTypeManagerInterface $entity_type_manager) {
    VendorClassLoader::load();
    parent::__construct($config_factory, $language_manager, $entity_type_manager);
  }

}
