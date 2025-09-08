<?php

namespace Drupal\glossary_tooltip\Plugin\Filter;

use Drupal\Component\Utility\Html;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\filter\Annotation\Filter;
use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Drupal\taxonomy\TermInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reemplaza términos del vocabulario "glossary" por contenedores con tooltip.
 *
 * @Filter(
 *   id = "glossary_tooltip",
 *   title = @Translation("Glossary Tooltip"),
 *   description = @Translation("Wraps glossary terms from the 'glossary' vocabulary with an accessible tooltip."),
 *   type = \Drupal\filter\Plugin\FilterInterface::TYPE_TRANSFORM_IRREVERSIBLE
 * )
 */
class GlossaryTooltipFilter extends FilterBase implements ContainerFactoryPluginInterface {

  /**
   * Vocabulario definido donde están los términos.
   */
  private const VOCABULARY = 'glossary';

  /**
   * Campos que son los candidatos que podrían contener la descripción (priorizados).
   *
   * @var string[]
   */
  private const DESCRIPTION_FIELDS = [
    'field_glossary_description',
    'field_description',
    'description', 
  ];

  /**
   * Umbral o limites de caracteres para incluir el enlace "Read more" dentro del tooltip.
   */
  private const READ_MORE_THRESHOLD = 100;

  protected EntityTypeManagerInterface $entityTypeManager;
  protected EntityRepositoryInterface $entityRepository;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
      $container->get('entity.repository')
    );
  }

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    EntityTypeManagerInterface $entity_type_manager,
    EntityRepositoryInterface $entity_repository
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->entityTypeManager = $entity_type_manager;
    $this->entityRepository = $entity_repository;
  }

  /**
   * {@inheritdoc}
   */
  public function process($text, $langcode) {
    if (!is_string($text) || trim($text) === '') {
      return new FilterProcessResult($text);
    }

    // 1) Términos del vocabulario establecido en "glossary" .
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $tids = $storage->getQuery()
      ->condition('vid', self::VOCABULARY)
      ->condition('status', 1)
      ->accessCheck(FALSE)
      ->execute();

    if (empty($tids)) {
      return new FilterProcessResult($text);
    }

    /** @var \Drupal\taxonomy\TermInterface[] $terms */
    $terms = $storage->loadMultiple($tids);

    // 2) Mapa detallado de términos con [nombre lower => [TermInterface, name, desc]].
    $map = [];
    foreach ($terms as $term) {
      $term = $this->entityRepository->getTranslationFromContext($term);
      $name = trim($term->label() ?? '');
      if ($name === '') {
        continue;
      }
      $desc = $this->getGlossaryDescription($term);
      $map[mb_strtolower($name)] = [
        'term' => $term,
        'name' => $name,
        'desc' => $desc,
      ];
    }

    if (!$map) {
      return new FilterProcessResult($text);
    }

    // 3) Regex para reemplazar con todos los nombres (ordenados por longitud desc).
    $names = array_column($map, 'name');
    usort($names, static fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    $quoted = array_map(static fn($n) => preg_quote($n, '/'), $names);
    $pattern = '/(*UTF8)(?<!\pL)(' . implode('|', $quoted) . ')(?!\pL)/iu';

    // 4) Reemplazar unicamente solo en nodos de texto.
    $dom = Html::load($text);
    $xpath = new \DOMXPath($dom);
    $text_nodes = $xpath->query('//text()');

    // Secuencia definida para IDs únicos por ocurrencia (ARIA).
    $seq = 0;

    foreach ($text_nodes as $node) {
      $original = $node->nodeValue;
      if ($original === '' || !preg_match($pattern, $original)) {
        continue;
      }

      $replaced = preg_replace_callback($pattern, function ($m) use ($map, &$seq) {
        $matched = $m[0];
        $key = mb_strtolower($matched);

        if (!isset($map[$key])) {
          foreach ($map as $k => $data) {
            if (mb_strtolower($data['name']) === $key) {
              $key = $k; break;
            }
          }
          if (!isset($map[$key])) {
            return $matched;
          }
        }

        $data   = $map[$key];
        $desc   = $data['desc'];
        $tid    = $data['term']->id();
        $url    = $data['term']->toUrl()->toString();
        $seq++;
        $id     = 'gt-' . $tid . '-' . $seq;

        // Texto que es escapado para atributo y para el contenido del tooltip.
        $descAttr = Html::escape($desc);
        $descText = Html::escape($desc);

        // Marcup accesible:
        // - Contenedor .glossary (inline-block, mantiene :hover al entrar al tooltip)
        // - Palabra .glossary-term con tabindex y aria-describedby
        // - Tooltip .glossary-tooltip con flecha y link "Read more" dentro
        $out  = '<span class="glossary has-tooltip" role="group">';
        $out .=   '<span class="glossary-term" tabindex="0" data-desc="' . $descAttr . '" aria-describedby="' . $id . '">'
                . Html::escape($matched)
                . '</span>';

        $out .=   '<span class="glossary-tooltip" id="' . $id . '" role="tooltip" aria-hidden="true">'
                .   '<span class="glossary-tooltip__inner">' . $descText;

        if (mb_strlen($desc) > self::READ_MORE_THRESHOLD) {
          $out .= ' <a class="glossary-tooltip__more" href="' . $url . '">Read more</a>';
        }

        $out .=   '</span>'
                .   '<span class="glossary-tooltip__arrow" aria-hidden="true"></span>'
                . '</span>';

        $out .= '</span>';

        return $out;
      }, $original);

      if ($replaced !== null && $replaced !== $original) {
        $frag = $dom->createDocumentFragment();
        @$frag->appendXML($replaced);
        $node->parentNode->replaceChild($frag, $node);
      }
    }

    $processed = Html::serialize($dom);

    $result = new FilterProcessResult($processed);
    // Adjuntar la librería CSS (Drupal deduplica si ya está adjunta en otro lugar).
    $result->setAttachments([
      'library' => ['glossary_tooltip/glossary'],
    ]);

    // Definir  Cache tags de los términos para invalidar cuando cambien.
    $cache_tags = [];
    foreach ($terms as $t) {
      $cache_tags = array_merge($cache_tags, $t->getCacheTags());
    }
    $result->addCacheTags(array_unique($cache_tags));

    return $result;
  }

  /**
   * Aqui se obtiene la descripción del término (acepta varios tipos de campo).
   */
  private function getGlossaryDescription(TermInterface $term): string {
    foreach (self::DESCRIPTION_FIELDS as $field) {
      if ($term->hasField($field) && !$term->get($field)->isEmpty()) {
        $item = $term->get($field)->first();
        $raw  = $item->value ?? $item->processed ?? '';
        $txt  = trim(Html::decodeEntities(strip_tags((string) $raw)));
        if ($txt !== '') {
          return $txt;
        }
      }
    }
    return '';
  }

}
