<?php

namespace Drupal\Tests\citation_select\Kernel;

use Drupal\citation_select\Csl;
use Drupal\citation_select\Entity\CslStyle;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the CSL style config entity and the CSL wrapper.
 *
 * @group citation_select
 */
#[RunTestsInSeparateProcesses]
class CslStyleTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['citation_select', 'system', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['citation_select']);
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
    <link href="http://www.zotero.org/styles/dependent-style" rel="self"/>
    <link href="$parent_url" rel="independent-parent"/>
    <updated>2020-01-01T00:00:00+00:00</updated>
  </info>
</style>
XML;
  }

  /**
   * The module installs five enabled styles and its settings.
   */
  public function testInstalledConfig(): void {
    $styles = CslStyle::loadMultiple();
    $this->assertSame([
      'american_medical_association' => 'American Medical Association 10th edition',
      'apa' => 'American Psychological Association 6th edition',
      'chicago_author_date' => 'Chicago Manual of Style 16th edition (author-date)',
      'modern_language_association' => 'Modern Language Association 7th edition',
      'modern_language_association_8th_edition' => 'Modern Language Association 8th edition',
    ], array_map(fn ($style) => $style->label(), $styles));
    foreach ($styles as $style) {
      $this->assertTrue($style->status());
      $this->assertFalse($style->hasParent());
      $this->assertNull($style->getParent());
      $csl = new Csl($style->getCslText());
      $this->assertTrue($csl->validate());
      $this->assertSame($csl->getTitle(), $style->label());
    }

    $settings = $this->config('citation_select.settings');
    $this->assertSame('apa', $settings->get('default_style'));
    $this->assertSame([
      'title' => ['title'],
      'current url' => ['URL'],
    ], $settings->get('csl_map'));
    $this->assertSame('author', $settings->get('typed_relation_map')['relators:aut']);
  }

  /**
   * Saving a style takes its URL ID and parent from the CSL.
   */
  public function testDependentStyle(): void {
    $apa = CslStyle::load('apa');
    $apa_csl = new Csl($apa->getCslText());

    $style = CslStyle::create([
      'id' => 'dependent',
      'label' => 'Dependent',
      'csl' => $this->dependentCsl($apa_csl->getId()),
    ]);
    $style->save();
    $this->assertSame('http://www.zotero.org/styles/dependent-style', $style->getUrlId());
    $this->assertTrue($style->hasParent());
    $this->assertSame('apa', $style->getParent()->id());
    $this->assertTrue($style->isCustom());

    $orphan = CslStyle::create([
      'id' => 'orphan',
      'label' => 'Orphan',
      'csl' => $this->dependentCsl('http://www.zotero.org/styles/not-installed'),
    ]);
    $this->expectExceptionMessage('CSL style cannot be saved without installed parent style.');
    $orphan->save();
  }

  /**
   * The CSL wrapper reads a style's info, and rejects what isn't XML.
   */
  public function testCslWrapper(): void {
    $csl = new Csl($this->dependentCsl('http://www.zotero.org/styles/apa'));
    $this->assertTrue($csl->validate());
    $this->assertSame('http://www.zotero.org/styles/dependent-style', $csl->getId());
    $this->assertSame('Dependent style', $csl->getTitle());
    $this->assertSame('http://www.zotero.org/styles/apa', $csl->getParent());
    $this->assertStringContainsString('<title>Dependent style</title>', (string) $csl);

    $bmj = new Csl(file_get_contents(__DIR__ . '/../../styles/bmj.csl'));
    $this->assertNull($bmj->getParent());

    foreach (['', 'not XML', '<style><info>'] as $text) {
      $invalid = new Csl($text);
      $this->assertFalse($invalid->validate(), $text);
    }
  }

}
