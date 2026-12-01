<?php

namespace Drupal\Tests\citation_select\Functional;

use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\citation_select\Traits\CitationSelectTestTrait;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the citation block that visitors see on content pages.
 *
 * @group citation_select
 */
#[RunTestsInSeparateProcesses]
class CitationBlockTest extends BrowserTestBase {

  use CitationSelectTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'citation_select',
    'node',
    'block',
    'field',
    'taxonomy',
    'citation_select_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->createRepositoryObjectType();
    $this->addNodeField('field_creator', 'string');
    $this->addNodeField('field_date', 'string', 1);
    $this->addNodeField('field_publisher', 'string', 1);
    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    $this->addNodeField('field_genre', 'entity_reference', FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED, [
      'target_type' => 'taxonomy_term',
    ]);

    $this->setCitationSettings([
      'csl_map' => [
        'title' => ['title'],
        'current url' => ['URL'],
        'field_creator' => ['author'],
        'field_date' => ['issued'],
        'field_publisher' => ['publisher'],
        'field_genre' => ['genre'],
      ],
      'default_style' => 'apa',
      'show_on_load' => TRUE,
    ]);

    // Shown on every page, as a block placed without visibility conditions.
    $this->drupalPlaceBlock('citation_select_block', ['id' => 'citation']);
  }

  /**
   * Creates a published repository object.
   *
   * @param array $values
   *   Field values.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function createObject(array $values): NodeInterface {
    $node = Node::create($values + [
      'type' => 'repository_object',
      'status' => NodeInterface::PUBLISHED,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Returns the text of the rendered citation, or NULL if there is none.
   *
   * @return string|null
   *   The citation text.
   */
  protected function citationText(): ?string {
    $entry = $this->getSession()->getPage()->find('css', '#formatted-bibliography .csl-entry');
    return $entry ? $entry->getText() : NULL;
  }

  /**
   * The default style's citation of the page's node shows on load.
   */
  public function testCitationOnNodePage(): void {
    $node = $this->createObject([
      'title' => 'A History of Things',
      'field_creator' => ['John Smith', 'Jane Doe'],
      'field_date' => '2001-02-03',
      'field_publisher' => 'UTSC Press',
    ]);

    $this->drupalGet($node->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldValueEquals('citation_style', 'apa');
    $url = $node->toUrl()->setAbsolute()->toString();
    $this->assertSame("Smith, J., & Doe, J. (2001). A History of Things. UTSC Press. Retrieved from $url", $this->citationText());
    $this->assertSession()->pageTextContains('Review all citations for accuracy.');
    $this->assertSession()->buttonExists('Copy Citation');

    // Every enabled style is offered.
    $options = [];
    foreach ($this->getSession()->getPage()->findAll('css', '#edit-citation-style option') as $option) {
      $options[] = $option->getValue();
    }
    sort($options);
    $this->assertSame([
      '',
      'american_medical_association',
      'apa',
      'chicago_author_date',
      'modern_language_association',
      'modern_language_association_8th_edition',
    ], $options);
  }

  /**
   * Without "show on load", the visitor picks a style first.
   */
  public function testVisitorChoosesStyle(): void {
    $this->setCitationSettings(['show_on_load' => FALSE]);
    $node = $this->createObject([
      'title' => 'A History of Things',
      'field_creator' => 'John Smith',
      'field_date' => '2001-02-03',
    ]);

    $this->drupalGet($node->toUrl());
    $this->assertSession()->fieldValueEquals('citation_style', '');
    $this->assertNull($this->citationText());
    $this->assertSession()->pageTextNotContains('Review all citations for accuracy.');

    // Without JavaScript, the button rebuilds the form with the chosen style,
    // as the dropdown's AJAX request does.
    $this->submitForm(['citation_style' => 'modern_language_association'], 'Copy Citation');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldValueEquals('citation_style', 'modern_language_association');
    $this->assertSame('Smith, John. “A History of Things.” 3 Feb. 2001.', $this->citationText());
  }

  /**
   * Each content page shows the citation of its own node.
   */
  public function testEachPageCitesItsOwnNode(): void {
    $first = $this->createObject(['title' => 'First object']);
    $second = $this->createObject(['title' => 'Second object']);

    $this->drupalGet($first->toUrl());
    $this->assertStringContainsString('First object', $this->citationText());
    $this->drupalGet($second->toUrl());
    $this->assertStringContainsString('Second object', $this->citationText());
    $this->assertStringNotContainsString('First object', $this->citationText());
  }

  /**
   * Characters that are special in HTML are shown as they are, once escaped.
   */
  public function testSpecialCharactersInFields(): void {
    $node = $this->createObject([
      'title' => 'Arts & Letters: 3 < 5 > 2',
      'field_creator' => 'John Smith',
      'field_publisher' => 'Smith & Sons',
    ]);

    $this->drupalGet($node->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertStringStartsWith('Smith, J. Arts & Letters: 3 < 5 > 2. Smith & Sons. Retrieved from', $this->citationText());
  }

  /**
   * Markup in field values doesn't reach the page.
   */
  public function testMarkupIsFiltered(): void {
    $term = Term::create([
      'vid' => 'tags',
      'name' => 'Genre<script>alert("genre")</script>',
    ]);
    $term->save();
    $node = $this->createObject([
      'title' => 'Title<script>alert("title")</script>',
      'field_creator' => [
        'John Smith<img/src=x/onerror=alert`1`>',
        'Jane Doe<script>alert`2`</script>',
      ],
      'field_publisher' => 'Press<img src=x onerror=alert(3)>',
      'field_genre' => $term->id(),
    ]);

    $this->drupalGet($node->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertNotNull($this->citationText());
    $html = $this->getSession()->getPage()->find('css', '#formatted-bibliography')->getHtml();
    $this->assertStringNotContainsString('<script', $html);
    $this->assertStringNotContainsString('<img', $html);
    $this->assertStringNotContainsString('onerror', $this->stripEscaped($html));
  }

  /**
   * Removes HTML-escaped text, which the browser shows as text.
   *
   * @param string $html
   *   HTML.
   *
   * @return string
   *   The HTML with every escaped "<...>" sequence removed.
   */
  protected function stripEscaped(string $html): string {
    return preg_replace('/&lt;.*?&gt;/s', '', $html);
  }

  /**
   * A page that isn't a node page doesn't fail and shows no citation.
   */
  public function testPageWithoutNode(): void {
    $this->createObject(['title' => 'Some object']);

    $this->drupalGet('user/login');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('citation_style');
    $this->assertNull($this->citationText());

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertNull($this->citationText());
  }

  /**
   * The block doesn't cite a node the visitor can't view.
   *
   * The node ID comes from the second part of the page path, so on another
   * page (here /user/{uid}) it can name an unrelated node.
   */
  public function testInaccessibleNodeIsNotCited(): void {
    $this->grantPermissions(Role::load(RoleInterface::ANONYMOUS_ID), ['access user profiles']);
    $account = $this->drupalCreateUser();
    $node = $this->createObject([
      'nid' => $account->id(),
      'title' => 'Unpublished secret',
      'status' => NodeInterface::NOT_PUBLISHED,
    ]);

    $this->drupalGet($account->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextNotContains('Unpublished secret');
    $this->assertNull($this->citationText());

    // An editor who can view it gets its citation on its page.
    $this->drupalLogin($this->drupalCreateUser(['bypass node access']));
    $this->drupalGet($node->toUrl());
    $this->assertStringContainsString('Unpublished secret', $this->citationText());
  }

  /**
   * The citation and the dropdown follow changes to content and settings.
   */
  public function testCitationFollowsChanges(): void {
    $node = $this->createObject(['title' => 'Old title']);
    $this->drupalGet($node->toUrl());
    $this->assertStringContainsString('Old title', $this->citationText());
    $this->assertSession()->optionExists('citation_style', 'american_medical_association');

    $node->setTitle('New title')->save();
    $this->drupalGet($node->toUrl());
    $this->assertStringContainsString('New title', $this->citationText());

    \Drupal::entityTypeManager()
      ->getStorage('citation_select_csl_style')
      ->load('american_medical_association')
      ->setStatus(FALSE)
      ->save();
    $this->drupalGet($node->toUrl());
    $this->assertSession()->optionNotExists('citation_style', 'american_medical_association');

    $this->setCitationSettings(['default_style' => 'modern_language_association']);
    $this->drupalGet($node->toUrl());
    $this->assertSession()->fieldValueEquals('citation_style', 'modern_language_association');
    $this->assertStringStartsWith('“New Title.', $this->citationText());

    $this->setCitationSettings(['show_on_load' => FALSE]);
    $this->drupalGet($node->toUrl());
    $this->assertNull($this->citationText());
  }

  /**
   * Partial dates and text that isn't a date don't break the page.
   */
  public function testPartialDates(): void {
    $expected = [
      '2001-02-03' => 'Smith, J. (2001). Dated 2001-02-03.',
      '1999-05' => 'Smith, J. (1999). Dated 1999-05.',
      '1999' => 'Smith, J. (1999). Dated 1999.',
      // Not a date: left out.
      'circa 1900' => 'Smith, J. Dated circa 1900.',
    ];
    foreach ($expected as $date => $citation) {
      $node = $this->createObject([
        'title' => "Dated $date",
        'field_creator' => 'John Smith',
        'field_date' => $date,
      ]);
      $this->drupalGet($node->toUrl());
      $this->assertSession()->statusCodeEquals(200);
      $this->assertStringStartsWith($citation, (string) $this->citationText(), $date);
    }
  }

}
