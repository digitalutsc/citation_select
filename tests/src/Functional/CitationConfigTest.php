<?php

namespace Drupal\Tests\citation_select\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

/**
 * Test for config form functionality.
 *
 * @group citation_select
 */
class CitationConfigTest extends BrowserTestBase {
  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'citation_select',
    'citation_select_test',
    'node',
    'block',
    'system',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   *
   * @var \Drupal\user\UserInterface
   */
  protected $user;

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    parent::setUp();

    // Create a demo node type and user.
    NodeType::create([
      'type' => 'islandora_object',
      'name' => 'Repository Item',
    ])->save();

    $this->user = $this->drupalCreateUser([
      'administer site configuration',
      'create islandora_object content',
      'access content',
    ]);
  }

  /**
   * Verifies whether selection in config matches default style on page load.
   */
  public function testAllCitationStylesOnPageLoad() {
    // Log in, place a citation block and make a node for testing.
    $this->drupalLogin($this->user);

    $this->drupalPlaceBlock('citation_select_block');

    $node = Node::create([
      'type' => 'islandora_object',
      'title' => 'Test Repository Item',
    ]);
    $node->save();

    // Every installed style. There is no "styles" setting: styles are
    // citation_select_csl_style config entities.
    $styles = \Drupal::entityTypeManager()
      ->getStorage('citation_select_csl_style')
      ->loadMultiple();
    $this->assertCount(5, $styles);

    // Loop over every style.
    foreach (array_keys($styles) as $key) {
      // Set default style.
      $this->config('citation_select.settings')
        ->set('default_style', $key)
        ->set('show_on_load', TRUE)
        ->save();

      // Verify with config and load the page.
      $this->assertEquals($key, $this->config('citation_select.settings')->get('default_style'));
      $this->drupalGet($node->toUrl()->toString());

      // Check that the default style from config is selected in the node,
      // and that its citation of the node is shown.
      $this->assertSession()
        ->fieldValueEquals('edit-citation-style', $key);
      $this->assertSession()
        ->elementTextContains('css', '#formatted-bibliography .csl-entry', 'Test Repository Item');
    }
  }

}
