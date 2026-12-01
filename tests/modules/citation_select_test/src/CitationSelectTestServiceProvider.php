<?php

namespace Drupal\citation_select_test;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;

/**
 * Swaps in services that load the module's libraries quietly.
 *
 * @see \Drupal\citation_select_test\VendorClassLoader
 */
class CitationSelectTestServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container) {
    $classes = [
      'citation_select.human_name_parser' => TestHumanNameParser::class,
      'citation_select.citation_styler' => TestCitationStyler::class,
    ];
    foreach ($classes as $id => $class) {
      if ($container->hasDefinition($id)) {
        $container->getDefinition($id)->setClass($class);
      }
    }
  }

}
