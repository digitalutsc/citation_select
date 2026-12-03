<?php

namespace Drupal\citation_select_test\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\Plugin\Field\FieldType\StringItem;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * An EDTF date field, as controlled_access_terms provides.
 *
 * It stores the EDTF string ("1999/2003") in a "value" property.
 */
#[FieldType(
  id: "edtf",
  label: new TranslatableMarkup("EDTF (test)"),
  default_widget: "string_textfield",
  default_formatter: "string",
)]
class EdtfItem extends StringItem {

}
