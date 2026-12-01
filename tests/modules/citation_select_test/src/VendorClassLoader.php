<?php

namespace Drupal\citation_select_test;

/**
 * Loads the module's libraries with PHP deprecations off.
 *
 * The last releases of seboettg/citeproc-php (2.7.1), adci/full-name-parser
 * (0.2.4) and professional-wiki/edtf (3.1.0) use syntax that PHP 8.4 and 8.5
 * deprecate when they compile a file: implicitly nullable parameters,
 * "(boolean)" casts, "case ...;". A test site reports such a deprecation as
 * an error on the first page that loads the class, whatever the module does.
 * Loading these classes first, with E_DEPRECATED off, keeps them out of the
 * test results; everything else is still reported.
 */
class VendorClassLoader {

  /**
   * The classes whose files PHP 8.5 deprecates.
   */
  const CLASSES = [
    'ADCI\FullNameParser\Exception\FirstNameNotFoundException',
    'ADCI\FullNameParser\Exception\FlipStringException',
    'ADCI\FullNameParser\Exception\IncorrectInputException',
    'ADCI\FullNameParser\Exception\LastNameNotFoundException',
    'ADCI\FullNameParser\Exception\ManyMiddleNamesException',
    'ADCI\FullNameParser\Exception\MultipleMatchesException',
    'ADCI\FullNameParser\Exception\NameParsingException',
    'ADCI\FullNameParser\Parser',
    'EDTF\Model\Season',
    'Seboettg\CiteProc\Constraint\AbstractConstraint',
    'Seboettg\CiteProc\Constraint\Constraint',
    'Seboettg\CiteProc\Constraint\Jurisdiction',
    'Seboettg\CiteProc\Exception\ClassNotFoundException',
    'Seboettg\CiteProc\Rendering\Choose\ChooseIf',
    'Seboettg\CiteProc\Rendering\Date\DatePart',
  ];

  /**
   * Loads the classes, once per request.
   */
  public static function load(): void {
    static $loaded = FALSE;
    if ($loaded) {
      return;
    }
    $loaded = TRUE;
    $level = error_reporting();
    error_reporting($level & ~E_DEPRECATED);
    foreach (static::CLASSES as $class) {
      // Autoloads classes and interfaces alike.
      class_exists($class);
    }
    error_reporting($level);
  }

}
