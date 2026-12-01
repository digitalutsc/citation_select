<?php

namespace Drupal\citation_select\Plugin\CitationFieldFormatter;

use Drupal\citation_select\CitationFieldFormatterBase;
use EDTF\EdtfFactory;

/**
 * Plugin to format edtf field type.
 *
 * @CitationFieldFormatter(
 *    id = "edtf",
 *    field_type = "edtf",
 * )
 */
class EdtfDateFormatter extends CitationFieldFormatterBase {

  /**
   * {@inheritdoc}
   */
  protected function parseDate($string) {
    $parser = EdtfFactory::newParser();
    $parsing_result = $parser->parse($string);

    try {
      // Check if parsing was successful before calling getEdtfValue().
      if (!$parsing_result->isValid()) {
        \Drupal::logger('citation_select')->warning('Failed to parse EDTF date: @date. Error: @error', [
          '@date' => $string,
          '@error' => $parsing_result->getErrorMessage(),
        ]);
        throw new \InvalidArgumentException($parsing_result->getErrorMessage());
      }

      $edtf_value = $parsing_result->getEdtfValue();
    }
    catch (\Exception $e) {
      // phpcs:ignore -- t() calls should be avoided in classes.
      \Drupal::messenger()->addWarning(t('The date "@date" is not a valid EDTF format. Please enter a valid date.', ['@date' => $string]));
      return [
        'date-parts' => [],
      ];
    }
    try {
      // The parser may return either an EDTF Set or an ExtDate object.
      if (method_exists($edtf_value, 'getStartDate') && method_exists($edtf_value, 'getEndDate')) {
        // Parser returned an interval.
        $startDate = $edtf_value->getStartDate();
        $endDate = $edtf_value->getEndDate();
        $start_parts = [
          $startDate->getYear(),
          $startDate->getMonth(),
          $startDate->getDay(),
        ];
        $end_parts = [
          $endDate->getYear(),
          $endDate->getMonth(),
          $endDate->getDay(),
        ];
        $date_parts = [
          $start_parts,
          $end_parts,
        ];
      }
      elseif (method_exists($edtf_value, 'getDates')) {
        // Parser returned a Set.
        $date_set = $edtf_value->getElements()[0];
        if (method_exists($date_set, 'getStart') && method_exists($date_set, 'getEnd')) {
          $startDate = $date_set->getStart();
          $endDate = $date_set->getEnd();
          $start_parts = [
            $startDate->getYear(),
            $startDate->getMonth(),
            $startDate->getDay(),
          ];
          $end_parts = [
            $endDate->getYear(),
            $endDate->getMonth(),
            $endDate->getDay(),
          ];
          $date_parts = [
            $start_parts,
            $end_parts,
          ];
        }
        else {
          // Parser returned a Set with no start or no end.
          $date_parts = [];
        }
      }
      elseif (method_exists($edtf_value, 'getStartMonth') && method_exists($edtf_value, 'getEndMonth')) {
        $date_parts = [
          [
            $edtf_value->getYear(),
            $edtf_value->getStartMonth(),
          ],
          [
            $edtf_value->getYear(),
            $edtf_value->getEndMonth(),
          ],
        ];
      }
      else {
        // Parser returned an ExtDate object.
        $date_parts = [
          [
            $edtf_value->getYear(),
            $edtf_value->getMonth(),
            $edtf_value->getDay(),
          ],
        ];
      }
      // Each date runs from the year down to its first unknown part. A date
      // without a year, or a range without a start, has no date parts.
      $date_parts = array_map([$this, 'leadingParts'], $date_parts);
      if (empty($date_parts[0])) {
        $date_parts = [];
      }
      return [
        'date-parts' => array_values(array_filter($date_parts)),
      ];
    }
    catch (\RuntimeException $e) {
      return [
        'date-parts' => [],
      ];
    }
  }

  /**
   * Returns the leading known parts of a date.
   *
   * @param array $parts
   *   Year, month and day; unknown ones are NULL or 0.
   *
   * @return array
   *   The parts before the first unknown one.
   */
  protected function leadingParts(array $parts) {
    $leading = [];
    foreach ($parts as $part) {
      if (empty($part)) {
        break;
      }
      $leading[] = $part;
    }
    return $leading;
  }

}
