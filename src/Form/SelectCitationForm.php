<?php

namespace Drupal\citation_select\Form;

use Drupal\citation_select\CitationStylerInterface;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Utility\Token;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a Citation Select form.
 */
class SelectCitationForm extends FormBase {

  /**
   * The HTML tags citeproc-php puts in a citation.
   */
  const CITATION_TAGS = ['div', 'span', 'i', 'b', 'sup', 'sub'];

  /**
   * Citation styler service.
   *
   * @var \Drupal\citation_select\CitationStylerInterface
   */
  protected $styler;

  /**
   * Token service.
   *
   * @var \Drupal\Core\Utility\Token
   */
  protected $tokenService;

  /**
   * Citation processor service.
   *
   * @var \Drupal\citation_select\CitationProcessorService
   */
  protected $citationProcessor;

  /**
   * The renderer service.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public function __construct(CitationStylerInterface $styler, Token $token_service, $citation_processor, RendererInterface $renderer, EntityTypeManagerInterface $entity_type_manager) {
    $this->styler = $styler;
    $this->tokenService = $token_service;
    $this->citationProcessor = $citation_processor;
    $this->renderer = $renderer;
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
          $container->get('citation_select.citation_styler'),
          $container->get('token'),
          $container->get('citation_select.citation_processor'),
          $container->get('renderer'),
          $container->get('entity_type.manager')
      );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'citation_select_select_citation';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    /** @var \Drupal\citation_select\CitationStylerInterface $styler */
    $config = $this->config('citation_select.settings');
    $show_on_load = $config->get('show_on_load');
    $default_style = $config->get('default_style');
    $citation_styler = $this->styler;
    $citation_styles = $citation_styler->getEnabledStyles();
    $csl_options = array_map(function ($cs) {
        // phpcs:ignore -- Only string literals should be passed to t().
        return $this->t($cs->label());
    }, $citation_styles);

    $form['#attached']['library'][] = 'citation_select/citation_select_form';
    $form['container-citation'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['citation-container'],
      ],
    ];
    $form['container-citation']['citation-info'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['left-col'],
      ],
    ];

    // Determine which citation style should be selected by default.
    $user_selected_style = $form_state->getValue('citation_style');
    if ($show_on_load) {
      $citation_style = $user_selected_style ?? $default_style;
    }
    else {
      $citation_style = $user_selected_style ?? '';
    }

    $form['container-citation']['citation-info']['citation_style'] = [
      '#type' => 'select',
      '#options' => $csl_options,
      '#empty_option' => $this->t('- Select citation style -'),
      '#ajax' => [
        'callback' => '::getBibliography',
        'wrapper' => 'formatted-bibliography',
        'method' => 'html',
        'event' => 'change',
      ],
      '#attributes' => ['aria-label' => $this->t('Select style of citation')],
      '#theme_wrappers' => [],
      '#default_value' => $citation_style,
    ];

    $nid = $this->getNodeId();
    $form['container-citation']['citation-info']['nid'] = [
      '#type' => 'hidden',
      '#value' => $nid,
      '#theme_wrappers' => [],
    ];

    $form['container-citation']['citation-info']['formatted-bibliography'] = [
      '#type' => 'item',
      '#prefix' => '<div id="formatted-bibliography">',
      '#suffix' => '</div>',
      '#theme_wrappers' => [],
    ];

    // The second part of the path names a node on node pages only: on other
    // pages it is something else, or another entity's ID.
    $node = is_numeric($nid) ? $this->entityTypeManager->getStorage('node')->load($nid) : NULL;
    $access = $node ? $node->access('view', NULL, TRUE) : AccessResult::neutral();
    // The form shows the enabled styles and, by default, a citation of the
    // node built with the module settings.
    $cacheability = CacheableMetadata::createFromRenderArray($form)
      ->addCacheableDependency($config)
      ->addCacheTags($this->entityTypeManager->getDefinition('citation_select_csl_style')->getListCacheTags())
      ->addCacheableDependency($access);
    if ($node) {
      $cacheability->addCacheableDependency($node);
    }
    $cacheability->applyTo($form);

    if (!empty($citation_style) && $access->isAllowed()) {
      $citation_styler->setStyleById($citation_style);
      $langcode = $citation_styler->getLanguageCode();
      $data = $this->citationProcessor->getCitationArray($nid, $langcode);
      // The data is plain text. citeproc-php escapes most of it, but not
      // names or numbers, so filter the markup it returns.
      $citation = Xss::filter($citation_styler->render($data), static::CITATION_TAGS);

      $form['container-citation']['citation-info']['formatted-bibliography']['#children'] = $citation . "<br>Review all citations for accuracy.";
    }

    $form['container-citation']['actions'] = [
      '#type' => 'actions',
      '#attributes' => [
        'class' => ['right-col'],
      ],
    ];
    $form['container-citation']['actions']['submit'] = [
      '#type' => 'button',
      '#value' => $this->t('Copy Citation'),
      '#attributes' => [
        'onclick' => 'return false;',
        'class' => ['clipboard-button'],
        'data-clipboard-target' => '#formatted-bibliography',
      ],
      '#attached' => [
        'library' => [
          'citation_select/clipboard_attach',
        ],
      ],
    ];
    return $form;
  }

  /**
   * Callback for getting formatted bibliography.
   *
   * @param array $form
   *   Form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Form state.
   *
   * @return array
   *   Render array.
   */
  public function getBibliography(array $form, FormStateInterface $form_state) {
    return $form['container-citation']['citation-info']['formatted-bibliography'];
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
  }

  /**
   * Gets nid of current page.
   *
   * @return string
   *   Node id of current page.
   */
  public function getNodeId() {
    $nid = $this->tokenService->replace('[current-page:url:unaliased:args:value:1]');
    return $nid;
  }

}
