<?php

namespace Drupal\Tests\citation_select\Kernel;

use Drupal\citation_select\Entity\CslStyle;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests rendering CSL-JSON data with the installed citation styles.
 *
 * @group citation_select
 */
#[RunTestsInSeparateProcesses]
class CitationStylerTest extends CitationSelectKernelTestBase {

  /**
   * CSL-JSON data of a book.
   *
   * @var array
   */
  protected array $book = [
    'type' => 'book',
    'title' => 'A History of Things',
    'author' => [
      ['given' => 'John', 'family' => 'Smith'],
      ['given' => 'Jane', 'family' => 'Doe'],
    ],
    'publisher' => 'UTSC Press',
    'publisher-place' => 'Toronto',
    'issued' => ['date-parts' => [[2001, 2, 3]]],
  ];

  /**
   * Renders data with a style.
   *
   * @param string $style_id
   *   The style ID.
   * @param array $data
   *   CSL-JSON data.
   *
   * @return string
   *   The text of the citation.
   */
  protected function renderText(string $style_id, array $data): string {
    $styler = $this->container->get('citation_select.citation_styler');
    $html = $styler->setStyleById($style_id)->render($data);
    $this->assertStringContainsString('<div class="csl-bib-body">', $html);
    return trim(html_entity_decode(strip_tags($html)));
  }

  /**
   * Each installed style renders a citation.
   */
  public function testInstalledStyles(): void {
    $expected = [
      'american_medical_association' => 'Smith J, Doe J. A History of Things. Toronto: UTSC Press; 2001.',
      'apa' => 'Smith, J., & Doe, J. (2001). A History of Things. Toronto: UTSC Press.',
      'chicago_author_date' => 'Smith, John, and Jane Doe. 2001. A History of Things. Toronto: UTSC Press.',
      'modern_language_association' => 'Smith, John, and Jane Doe. A History of Things. Toronto: UTSC Press, 2001. Print.',
      'modern_language_association_8th_edition' => 'Smith, John, and Jane Doe. A History of Things. UTSC Press, 2001.',
    ];
    foreach ($expected as $style_id => $citation) {
      $this->assertSame($citation, $this->renderText($style_id, $this->book), $style_id);
    }
  }

  /**
   * The styler picks the default, an enabled or a given style.
   */
  public function testStyles(): void {
    $styler = $this->container->get('citation_select.citation_styler');
    $this->assertSame('apa', $styler->getStyle()->id());
    $this->assertSame('en', $styler->getLanguageCode());
    $this->assertSame('fr', $styler->setLanguageCode('fr')->getLanguageCode());

    $all = [
      'american_medical_association',
      'apa',
      'chicago_author_date',
      'modern_language_association',
      'modern_language_association_8th_edition',
    ];
    $this->assertEqualsCanonicalizing($all, array_keys($styler->getAvailableStyles()));
    $this->assertEqualsCanonicalizing($all, array_keys($styler->getEnabledStyles()));

    CslStyle::load('chicago_author_date')->setStatus(FALSE)->save();
    $this->assertEqualsCanonicalizing($all, array_keys($styler->getAvailableStyles()));
    $enabled = array_diff($all, ['chicago_author_date']);
    $this->assertEqualsCanonicalizing($enabled, array_keys($styler->getEnabledStyles()));

    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage("CSL style 'missing' does not exist.");
    $styler->setStyleById('missing');
  }

  /**
   * Literal names, such as organizations, are cited.
   */
  public function testLiteralNames(): void {
    $data = [
      'type' => 'book',
      'title' => 'Annual Report',
      'author' => [
        ['literal' => 'Acme Corporation'],
        ['given' => 'John', 'family' => 'Smith'],
      ],
      'issued' => ['date-parts' => [[2001]]],
    ];
    $this->assertSame('Acme Corporation, & Smith, J. (2001). Annual Report.', $this->renderText('apa', $data));

    $data['author'] = [['literal' => 'Acme Corporation']];
    $this->assertSame('Acme Corporation. (2001). Annual Report.', $this->renderText('apa', $data));
  }

  /**
   * A date without parts is left out of the citation.
   */
  public function testEmptyDates(): void {
    $data = [
      'type' => 'book',
      'title' => 'Undated',
      'issued' => ['date-parts' => []],
    ];
    $this->assertSame('Undated.', $this->renderText('apa', $data));
  }

}
