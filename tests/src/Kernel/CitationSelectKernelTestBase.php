<?php

namespace Drupal\Tests\citation_select\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\TermInterface;
use Drupal\Tests\citation_select\Traits\CitationSelectTestTrait;

/**
 * Base class for kernel tests that build citations from nodes.
 */
abstract class CitationSelectKernelTestBase extends KernelTestBase {

  use CitationSelectTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'citation_select',
    'citation_select_test',
    'node',
    'user',
    'field',
    'text',
    'filter',
    'link',
    'taxonomy',
    'system',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['citation_select']);
    $this->createRepositoryObjectType();
  }

  /**
   * Creates a repository object.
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
      'title' => 'An object',
    ]);
    $node->save();
    return $node;
  }

  /**
   * Creates a taxonomy term, and its vocabulary if needed.
   *
   * @param string $vid
   *   The vocabulary ID.
   * @param string $name
   *   The term name.
   *
   * @return \Drupal\taxonomy\TermInterface
   *   The saved term.
   */
  protected function createTerm(string $vid, string $name): TermInterface {
    if (!Vocabulary::load($vid)) {
      Vocabulary::create(['vid' => $vid, 'name' => $vid])->save();
    }
    $term = Term::create(['vid' => $vid, 'name' => $name]);
    $term->save();
    return $term;
  }

  /**
   * Returns the CSL-JSON data the module builds for a node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param string $langcode
   *   The language code.
   *
   * @return array
   *   The citation data.
   */
  protected function citationData(NodeInterface $node, string $langcode = 'en'): array {
    return $this->container->get('citation_select.citation_processor')
      ->getCitationArray($node->id(), $langcode);
  }

}
