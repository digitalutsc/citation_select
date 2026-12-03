<?php

namespace Drupal\citation_select_test\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\EntityReferenceFieldItemList;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;

/**
 * A typed relation field, as controlled_access_terms provides.
 *
 * An entity reference with a relationship type ("relators:aut"), used for
 * the linked agents of Islandora objects.
 */
#[FieldType(
  id: "typed_relation",
  label: new TranslatableMarkup("Typed relation (test)"),
  default_widget: "entity_reference_autocomplete",
  default_formatter: "entity_reference_label",
  list_class: EntityReferenceFieldItemList::class,
)]
class TypedRelationItem extends EntityReferenceItem {

  /**
   * {@inheritdoc}
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition) {
    $properties = parent::propertyDefinitions($field_definition);
    $properties['rel_type'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Relationship type'));
    return $properties;
  }

  /**
   * {@inheritdoc}
   */
  public static function schema(FieldStorageDefinitionInterface $field_definition) {
    $schema = parent::schema($field_definition);
    $schema['columns']['rel_type'] = [
      'type' => 'varchar',
      'length' => 255,
    ];
    return $schema;
  }

}
