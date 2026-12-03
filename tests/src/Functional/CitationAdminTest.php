<?php

namespace Drupal\Tests\citation_select\Functional;

use Drupal\citation_select\Csl;
use Drupal\citation_select\Entity\CslStyle;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\citation_select\Traits\CitationSelectTestTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the settings, CSL map and CSL style admin pages.
 *
 * @group citation_select
 */
#[RunTestsInSeparateProcesses]
class CitationAdminTest extends BrowserTestBase {

  use CitationSelectTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['citation_select', 'node', 'field'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
  }

  /**
   * Returns the CSL of a style that depends on another one.
   *
   * @param string $parent_url
   *   The URL ID of the parent style.
   *
   * @return string
   *   CSL XML.
   */
  protected function dependentCsl(string $parent_url): string {
    return <<<XML
<?xml version="1.0" encoding="utf-8"?>
<style xmlns="http://purl.org/net/xbiblio/csl" version="1.0" default-locale="en-US">
  <info>
    <title>Dependent style</title>
    <id>http://www.zotero.org/styles/dependent-style</id>
    <link href="$parent_url" rel="independent-parent"/>
    <updated>2020-01-01T00:00:00+00:00</updated>
  </info>
</style>
XML;
  }

  /**
   * Reloads a style from storage.
   *
   * @param string $id
   *   The style ID.
   *
   * @return \Drupal\citation_select\Entity\CslStyle|null
   *   The style, or NULL if it doesn't exist.
   */
  protected function loadStyle(string $id): ?CslStyle {
    \Drupal::entityTypeManager()->getStorage('citation_select_csl_style')->resetCache();
    return CslStyle::load($id);
  }

  /**
   * The admin pages need "administer site configuration".
   */
  public function testAccess(): void {
    $paths = [
      'admin/config/citation-select',
      'admin/config/citation-select/csl_map',
      'admin/config/citation-select/csl_style',
    ];
    foreach ($paths as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(200);
    }
    $this->drupalLogin($this->drupalCreateUser(['access content']));
    foreach ($paths as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(403);
    }
    $this->drupalLogout();
    foreach ($paths as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(403);
    }
  }

  /**
   * The settings form saves the default style and "show on load".
   */
  public function testSettingsForm(): void {
    $this->drupalGet('admin/config/citation-select');
    $this->assertSession()->fieldValueEquals('default_style', 'apa');
    $this->assertSession()->checkboxNotChecked('show_on_load');

    $this->submitForm([
      'default_style' => 'chicago_author_date',
      'show_on_load' => TRUE,
    ], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $config = $this->config('citation_select.settings');
    $this->assertSame('chicago_author_date', $config->get('default_style'));
    $this->assertTrue($config->get('show_on_load'));
    $this->assertSession()->fieldValueEquals('default_style', 'chicago_author_date');
    $this->assertSession()->checkboxChecked('show_on_load');
  }

  /**
   * The CSL map form saves the field map and the two value maps.
   */
  public function testCslMapForm(): void {
    $this->createRepositoryObjectType();
    $this->addNodeField('field_creator', 'string');

    $this->drupalGet('admin/config/citation-select/csl_map');
    $this->assertSession()->fieldValueEquals('csl_map_table[title][node_field]', 'title');
    $this->assertSession()->fieldValueEquals('csl_map_table[URL][node_field]', 'current url');
    $this->assertSession()->fieldValueEquals('csl_map_table[author][node_field]', '');
    $this->assertSession()->optionExists('csl_map_table[author][node_field]', 'field_creator');
    $this->assertSession()->fieldValueEquals('typed_relation_map', "relators:aut|author\nrelators:ctb|contributor\nrelators:edt|editor\nrelators:pbl|publisher\n");

    $this->submitForm([
      'csl_map_table[author][node_field]' => 'field_creator',
      'csl_map_table[editor][node_field]' => 'field_creator',
      'csl_map_table[URL][node_field]' => '',
      'typed_relation_map' => "relators:aut|author\n relators:edt | editor \n\n",
      'reference_type_field_map' => "Paged Content|book\nthesis",
    ], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    $config = $this->config('citation_select.settings');
    $this->assertSame([
      'title' => ['title'],
      'field_creator' => ['author', 'editor'],
    ], $config->get('csl_map'));
    $this->assertSame([
      'relators:aut' => 'author',
      'relators:edt' => 'editor',
    ], $config->get('typed_relation_map'));
    $this->assertSame([
      'Paged Content' => 'book',
      'thesis' => 'thesis',
    ], $config->get('reference_type_field_map'));

    $this->assertSession()->fieldValueEquals('csl_map_table[editor][node_field]', 'field_creator');
    $this->assertSession()->fieldValueEquals('csl_map_table[URL][node_field]', '');
    $this->assertSession()->fieldValueEquals('reference_type_field_map', "Paged Content|book\nthesis|thesis\n");
  }

  /**
   * Styles can be added from text or a file, once each.
   */
  public function testAddStyle(): void {
    $bmj = file_get_contents(__DIR__ . '/../../styles/bmj.csl');

    $this->drupalGet('admin/config/citation-select/csl_style/add');
    $this->submitForm(['label' => 'BMJ', 'id' => 'bmj', 'csl' => $bmj], 'Save');
    $this->assertSession()->addressEquals('admin/config/citation-select/csl_style');
    $this->assertSession()->pageTextContains('Created the BMJ CSL style.');
    $style = $this->loadStyle('bmj');
    $this->assertSame('http://www.zotero.org/styles/bmj', $style->getUrlId());
    $this->assertTrue($style->status());

    // The same style can't be installed twice.
    $this->drupalGet('admin/config/citation-select/csl_style/add');
    $this->submitForm(['label' => 'BMJ again', 'id' => 'bmj_again', 'csl' => $bmj], 'Save');
    $this->assertSession()->pageTextContains('You are trying to save existing style. Check out style with this id: bmj');
    $this->assertNull($this->loadStyle('bmj_again'));

    // A dependent style needs its parent.
    $this->submitForm([
      'label' => 'Dependent',
      'id' => 'dependent',
      'csl' => $this->dependentCsl('http://www.zotero.org/styles/not-installed'),
    ], 'Save');
    $this->assertSession()->pageTextContains('You are trying to save dependent style without installed parent.');
    $this->assertNull($this->loadStyle('dependent'));

    // Text that isn't CSL is refused.
    $this->submitForm(['label' => 'Broken', 'id' => 'broken', 'csl' => 'not a style'], 'Save');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('The CSL text is not valid XML.');
    $this->assertNull($this->loadStyle('broken'));

    // From a file.
    $this->loadStyle('bmj')->delete();
    $this->drupalGet('admin/config/citation-select/csl_style/add-file');
    $this->submitForm([
      'label' => 'BMJ',
      'id' => 'bmj_file',
      'files[file]' => __DIR__ . '/../../styles/bmj.csl',
    ], 'Save');
    $this->assertSession()->pageTextContains('Created the BMJ CSL style.');
    $this->assertSame('http://www.zotero.org/styles/bmj', $this->loadStyle('bmj_file')->getUrlId());

    $invalid = sys_get_temp_dir() . '/citation_select_invalid.csl';
    file_put_contents($invalid, 'not a style');
    $this->drupalGet('admin/config/citation-select/csl_style/add-file');
    $this->submitForm([
      'label' => 'Invalid',
      'id' => 'invalid',
      'files[file]' => $invalid,
    ], 'Save');
    unlink($invalid);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('The uploaded file does not contain valid CSL.');
    $this->assertNull($this->loadStyle('invalid'));
  }

  /**
   * The edit form checks the submitted style, not the saved one.
   */
  public function testEditStyle(): void {
    // Any other style can be disabled.
    $this->drupalGet('admin/config/citation-select/csl_style/chicago_author_date');
    $this->submitForm(['status' => FALSE], 'Save');
    $this->assertSession()->pageTextContains('Saved the Chicago Manual of Style 16th edition (author-date) CSL style.');
    $this->assertFalse($this->loadStyle('chicago_author_date')->status());
    $this->assertSession()->elementTextContains('xpath', '//tr[td[text()="chicago_author_date"]]', 'Disabled');
    $this->assertSession()->elementTextContains('xpath', '//tr[td[text()="apa"]]', 'Enabled');

    // The default style can't be disabled.
    $this->drupalGet('admin/config/citation-select/csl_style/apa');
    $this->submitForm(['status' => FALSE], 'Save');
    $this->assertSession()->pageTextContains('You can not disable default style.');
    $this->assertTrue($this->loadStyle('apa')->status());

    // A style can't take the CSL of another installed style.
    $apa_csl = $this->loadStyle('apa')->getCslText();
    $this->drupalGet('admin/config/citation-select/csl_style/modern_language_association');
    $this->submitForm(['csl' => $apa_csl], 'Save');
    $this->assertSession()->pageTextContains('You are trying to save existing style. Check out style with this id: apa');
    $mla = $this->loadStyle('modern_language_association');
    $this->assertNotSame($apa_csl, $mla->getCslText());

    // A dependent style needs its parent.
    $this->submitForm([
      'csl' => $this->dependentCsl('http://www.zotero.org/styles/not-installed'),
    ], 'Save');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('You are trying to save dependent style without installed parent.');
    $this->assertSame($mla->getCslText(), $this->loadStyle('modern_language_association')->getCslText());

    // Its own CSL, changed, is fine.
    $changed = str_replace('<title>Modern Language Association 7th edition</title>', '<title>MLA 7</title>', $mla->getCslText());
    $this->assertNotSame($changed, $mla->getCslText());
    $this->submitForm(['label' => 'MLA 7', 'csl' => $changed], 'Save');
    $this->assertSession()->pageTextContains('Saved the MLA 7 CSL style.');
    $this->assertSame('MLA 7', (new Csl($this->loadStyle('modern_language_association')->getCslText()))->getTitle());
  }

  /**
   * Any style but the default one can be deleted.
   */
  public function testDeleteStyle(): void {
    $this->drupalGet('admin/config/citation-select/csl_style/apa/delete');
    $this->assertSession()->pageTextContains('Are you sure you want to delete American Psychological Association 6th edition?');
    $this->submitForm([], 'Delete');
    $this->assertSession()->pageTextContains('You can not delete default style.');
    $this->assertNotNull($this->loadStyle('apa'));

    $this->drupalGet('admin/config/citation-select/csl_style/chicago_author_date/delete');
    $this->submitForm([], 'Delete');
    $this->assertSession()->addressEquals('admin/config/citation-select/csl_style');
    $this->assertNull($this->loadStyle('chicago_author_date'));
    $this->assertSession()->elementNotExists('xpath', '//tr[td[text()="chicago_author_date"]]');
    $this->assertSession()->elementExists('xpath', '//tr[td[text()="apa"]]');
  }

}
