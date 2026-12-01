<?php

namespace Drupal\Tests\citation_select\Traits;

use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;

/**
 * Helpers to build a content type whose fields are mapped to CSL fields.
 */
trait CitationSelectTestTrait {

  /**
   * Creates the "repository_object" content type, without a body field.
   */
  protected function createRepositoryObjectType(): void {
    NodeType::create([
      'type' => 'repository_object',
      'name' => 'Repository object',
    ])->save();
  }

  /**
   * Adds a field to the "repository_object" content type.
   *
   * @param string $field_name
   *   The field name.
   * @param string $type
   *   The field type.
   * @param int $cardinality
   *   The field cardinality.
   * @param array $storage_settings
   *   The field storage settings.
   */
  protected function addNodeField(string $field_name, string $type, int $cardinality = FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED, array $storage_settings = []): void {
    FieldStorageConfig::create([
      'field_name' => $field_name,
      'entity_type' => 'node',
      'type' => $type,
      'cardinality' => $cardinality,
      'settings' => $storage_settings,
    ])->save();
    FieldConfig::create([
      'field_name' => $field_name,
      'entity_type' => 'node',
      'bundle' => 'repository_object',
      'label' => $field_name,
    ])->save();
  }

  /**
   * Sets the module settings.
   *
   * @param array $values
   *   Values of citation_select.settings to set, by key.
   */
  protected function setCitationSettings(array $values): void {
    $config = \Drupal::configFactory()->getEditable('citation_select.settings');
    foreach ($values as $key => $value) {
      $config->set($key, $value);
    }
    $config->save();
  }

}
