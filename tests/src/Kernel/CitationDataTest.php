<?php

namespace Drupal\Tests\citation_select\Kernel;

use Drupal\Core\Messenger\MessengerInterface;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the CSL-JSON data built from node fields.
 *
 * Uses the real name parser and EDTF parser, and stand-ins for the
 * controlled_access_terms field types (typed_relation, edtf).
 *
 * @group citation_select
 */
#[RunTestsInSeparateProcesses]
class CitationDataTest extends CitationSelectKernelTestBase {

  /**
   * Maps a node field to CSL fields, replacing the installed map.
   *
   * @param array $map
   *   CSL fields by node field name.
   */
  protected function setMap(array $map): void {
    $this->setCitationSettings(['csl_map' => $map]);
  }

  /**
   * The installed map cites the title and page URL of any node.
   */
  public function testInstalledMap(): void {
    $node = $this->createObject(['title' => 'A title']);
    $this->assertSame([
      'title' => 'A title',
      'URL' => $node->toUrl()->setAbsolute()->toString(),
      'type' => 'document',
    ], $this->citationData($node));
  }

  /**
   * Values of the common field types reach their CSL fields.
   */
  public function testFieldTypes(): void {
    $this->addNodeField('field_creator', 'string');
    $this->addNodeField('field_description', 'string_long', 1);
    $this->addNodeField('field_volume', 'integer', 1);
    $this->addNodeField('field_date', 'string', 1);
    $this->addNodeField('field_location_url', 'link', 1);
    $this->addNodeField('field_genre', 'entity_reference', -1, ['target_type' => 'taxonomy_term']);
    $this->setMap([
      'title' => ['title', 'title-short'],
      'field_creator' => ['author'],
      'field_description' => ['abstract'],
      'field_volume' => ['volume'],
      'field_date' => ['issued'],
      'field_location_url' => ['DOI'],
      'field_genre' => ['genre'],
    ]);
    $genre = $this->createTerm('genre', 'Photographs');
    $node = $this->createObject([
      'title' => 'A title',
      'field_creator' => ['John Smith', 'Jane Doe'],
      'field_description' => 'About it.',
      'field_volume' => 3,
      'field_date' => '2022-01-31',
      'field_location_url' => ['uri' => 'https://doi.org/10.1000/xyz', 'title' => 'DOI'],
      'field_genre' => [$genre->id(), $this->createTerm('genre', 'Maps')->id()],
    ]);

    $this->assertEquals([
      'title' => 'A title',
      'title-short' => 'A title',
      'author' => [
        ['given' => 'John', 'family' => 'Smith'],
        ['given' => 'Jane', 'family' => 'Doe'],
      ],
      'abstract' => 'About it.',
      'volume' => '3',
      'issued' => ['date-parts' => [[2022, 1, 31]]],
      'DOI' => 'https://doi.org/10.1000/xyz',
      // The first value of a multi-value field.
      'genre' => 'Photographs',
      'type' => 'document',
    ], $this->citationData($node));
  }

  /**
   * Empty and missing fields are left out.
   */
  public function testEmptyAndMissingFields(): void {
    $this->addNodeField('field_creator', 'string');
    $this->addNodeField('field_date', 'string', 1);
    $this->addNodeField('field_genre', 'entity_reference', -1, ['target_type' => 'taxonomy_term']);
    $this->setMap([
      'title' => ['title'],
      'field_creator' => ['author'],
      'field_date' => ['issued'],
      'field_genre' => ['genre', 'type'],
      // A field that no content type has.
      'field_missing' => ['note'],
    ]);
    $node = $this->createObject(['title' => 'Bare']);

    $this->assertSame(['title' => 'Bare', 'type' => 'document'], $this->citationData($node));
  }

  /**
   * Names are split into CSL name parts.
   */
  public function testNames(): void {
    $this->addNodeField('field_creator', 'string');
    $this->setMap(['field_creator' => ['author', 'editor']]);
    $node = $this->createObject([
      'field_creator' => [
        'Dr. John A. Smith Jr.',
        'Smith, Jane',
        'Ludwig van Beethoven',
        // A single word can't be split: it is kept as a literal name.
        'Madonna',
      ],
    ]);

    $names = [
      [
        'prefix' => 'Dr.',
        'given' => 'John',
        'family' => 'Smith',
        'suffix' => 'Jr.',
      ],
      ['given' => 'Jane', 'family' => 'Smith'],
      ['given' => 'Ludwig', 'family' => 'van Beethoven'],
      ['literal' => 'Madonna'],
    ];
    $data = $this->citationData($node);
    $this->assertSame($names, $data['author']);
    $this->assertSame($names, $data['editor']);
  }

  /**
   * The reference type map applies whatever the case of its keys.
   *
   * The CSL map form saves keys as typed ("Paged Content"), and the README
   * tells admins to enter the term name.
   */
  public function testReferenceTypeMap(): void {
    $this->addNodeField('field_model', 'entity_reference', 1, ['target_type' => 'taxonomy_term']);
    $this->setMap(['field_model' => ['type']]);
    $this->setCitationSettings([
      'reference_type_field_map' => [
        'Paged Content' => 'book',
        'Image' => 'figure',
        'lowercase key' => 'map',
      ],
    ]);

    $expected = [
      'Paged Content' => 'book',
      'Image' => 'figure',
      'Lowercase Key' => 'map',
      // A valid CSL type without a mapping is used as is.
      'Thesis' => 'thesis',
      // Anything else is a document.
      'Binary' => 'document',
    ];
    foreach ($expected as $model => $type) {
      $node = $this->createObject(['field_model' => $this->createTerm('models', $model)->id()]);
      $this->assertSame($type, $this->citationData($node)['type'], $model);
    }
  }

  /**
   * A reference to a deleted term is left out.
   */
  public function testDeletedReference(): void {
    $this->addNodeField('field_genre', 'entity_reference', -1, ['target_type' => 'taxonomy_term']);
    $this->addNodeField('field_subject', 'entity_reference', -1, ['target_type' => 'taxonomy_term']);
    $this->setMap([
      'title' => ['title'],
      'field_genre' => ['genre'],
      'field_subject' => ['author'],
    ]);
    $deleted = $this->createTerm('genre', 'Deleted');
    $kept = $this->createTerm('genre', 'John Smith');
    $node = $this->createObject([
      'title' => 'Refers to a deleted term',
      'field_genre' => [$deleted->id()],
      'field_subject' => [$deleted->id(), $kept->id()],
    ]);
    $deleted->delete();

    $data = $this->citationData($node);
    $this->assertSame('Refers to a deleted term', $data['title']);
    $this->assertEmpty($data['genre'] ?? NULL);
    $this->assertSame([['given' => 'John', 'family' => 'Smith']], $data['author']);
  }

  /**
   * Referenced nodes and users can be cited as names.
   */
  public function testReferencedEntityNames(): void {
    $this->addNodeField('field_related', 'entity_reference', -1, ['target_type' => 'node']);
    $this->setMap(['field_related' => ['author', 'container-title']]);
    $person = $this->createObject(['title' => 'Jane Doe']);
    $node = $this->createObject(['field_related' => [$person->id()]]);

    $data = $this->citationData($node);
    $this->assertSame([['given' => 'Jane', 'family' => 'Doe']], $data['author']);
    $this->assertSame('Jane Doe', $data['container-title']);
  }

  /**
   * The citation uses the requested translation when there is one.
   */
  public function testTranslation(): void {
    $this->enableModules(['language']);
    $this->installConfig(['language']);
    $this->installSchema('node', ['node_access']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $this->setMap(['title' => ['title']]);
    $node = $this->createObject(['title' => 'English title']);
    $node->addTranslation('fr', ['title' => 'Titre français'])->save();

    $this->assertSame('English title', $this->citationData($node)['title']);
    $this->assertSame('Titre français', $this->citationData($node, 'fr')['title']);
    $this->assertSame('English title', $this->citationData($node, 'de')['title']);
  }

  /**
   * Linked agents are cited by their relationship type.
   */
  public function testTypedRelation(): void {
    $this->addNodeField('field_linked_agent', 'typed_relation', -1, ['target_type' => 'taxonomy_term']);
    $this->addNodeField('field_contributors', 'typed_relation', -1, ['target_type' => 'taxonomy_term']);
    $this->setMap([
      'field_linked_agent' => ['author', 'editor', 'publisher'],
      'field_contributors' => ['translator'],
    ]);
    $this->setCitationSettings([
      'typed_relation_map' => [
        'relators:aut' => 'author',
        'relators:cre' => 'author',
        'relators:edt' => 'editor',
        'relators:pbl' => 'publisher',
        'relators:trl' => 'translator',
        // Mapped, but not to a CSL field of the CSL map.
        'relators:pht' => 'photographer',
      ],
    ]);
    $smith = $this->createTerm('person', 'John Smith');
    $doe = $this->createTerm('person', 'Jane Doe');
    $acme = $this->createTerm('corporate_body', 'Acme Corporation');
    $press = $this->createTerm('corporate_body', 'UTSC Press');
    $other_press = $this->createTerm('corporate_body', 'Other Press');
    $deleted = $this->createTerm('person', 'Deleted Person');
    $node = $this->createObject([
      'field_linked_agent' => [
        ['target_id' => $smith->id(), 'rel_type' => 'relators:aut'],
        ['target_id' => $deleted->id(), 'rel_type' => 'relators:aut'],
        ['target_id' => $acme->id(), 'rel_type' => 'relators:cre'],
        ['target_id' => $press->id(), 'rel_type' => 'relators:pbl'],
        ['target_id' => $other_press->id(), 'rel_type' => 'relators:pbl'],
        ['target_id' => $doe->id(), 'rel_type' => 'relators:edt'],
        ['target_id' => $doe->id(), 'rel_type' => 'relators:pht'],
        ['target_id' => $doe->id(), 'rel_type' => 'relators:xyz'],
      ],
      'field_contributors' => [
        ['target_id' => $acme->id(), 'rel_type' => 'relators:trl'],
        ['target_id' => $doe->id(), 'rel_type' => 'relators:aut'],
      ],
    ]);
    $deleted->delete();

    $this->assertSame([
      'author' => [
        ['given' => 'John', 'family' => 'Smith'],
        // Agents other than persons are literal names.
        ['literal' => 'Acme Corporation'],
      ],
      // The first publisher.
      'publisher' => 'UTSC Press',
      'editor' => [
        ['given' => 'Jane', 'family' => 'Doe'],
      ],
      // Only field_linked_agent knows persons from other agents.
      'translator' => [
        ['given' => 'Acme', 'family' => 'Corporation'],
      ],
      'type' => 'document',
    ], $this->citationData($node));
  }

  /**
   * EDTF dates become CSL date parts.
   */
  public function testEdtfDates(): void {
    $this->addNodeField('field_edtf_date_created', 'edtf', -1);
    $this->setMap(['field_edtf_date_created' => ['issued']]);

    $expected = [
      '2003-02-01' => [[2003, 2, 1]],
      '2003-02' => [[2003, 2]],
      '2003?' => [[2003]],
      '19XX' => [[1900]],
      '1985-04-12T23:20:30' => [[1985, 4, 12]],
      // Intervals, closed sets and seasons are ranges.
      '1999/2003' => [[1999], [2003]],
      '1999-01/2003-02' => [[1999, 1], [2003, 2]],
      '[1999-01..2003-02]' => [[1999, 1], [2003, 2]],
      '2003-21' => [[2003, 3], [2003, 5]],
      // Open intervals and sets are left out (see README.md).
      '../2003' => [],
      '2003/..' => [],
      '[..2003]' => [],
      // Date parts run from the year down to the first unknown part.
      '2003-XX-05' => [[2003]],
      'XXXX-12' => [],
      'XXXX' => [],
    ];
    foreach ($expected as $edtf => $parts) {
      $node = $this->createObject(['field_edtf_date_created' => $edtf]);
      $this->assertSame(['date-parts' => $parts], $this->citationData($node)['issued'], $edtf);
    }

    // An invalid date is left out, with a warning.
    $node = $this->createObject(['field_edtf_date_created' => 'not a date']);
    $this->assertSame(['date-parts' => []], $this->citationData($node)['issued']);
    $warnings = $this->container->get('messenger')->messagesByType(MessengerInterface::TYPE_WARNING);
    $this->assertEquals(['The date "not a date" is not a valid EDTF format. Please enter a valid date.'], $warnings);
  }

  /**
   * Dates in text fields become CSL date parts as far as they are known.
   */
  public function testTextDates(): void {
    $this->addNodeField('field_date', 'string', 1);
    $this->setMap(['field_date' => ['issued']]);

    $expected = [
      '2022-01-31' => [[2022, 1, 31]],
      '2022/01/31' => [[2022, 1, 31]],
      'January 31, 2022' => [[2022, 1, 31]],
      '1999-05' => [[1999, 5, 1]],
      '1999' => [[1999]],
      'circa 1900' => [],
    ];
    foreach ($expected as $date => $parts) {
      $node = $this->createObject(['field_date' => $date]);
      $this->assertSame(['date-parts' => $parts], $this->citationData($node)['issued'], $date);
    }
  }

}
