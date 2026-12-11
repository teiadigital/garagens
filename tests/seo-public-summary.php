<?php

/** Regression checks runnable without a Drupal database: php tests/seo-public-summary.php */
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/web/themes/armazens_theme/armazens_theme.theme';
require dirname(__DIR__) . '/web/modules/custom/garagem_pesquisa/garagem_pesquisa.module';

use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

function check(bool $condition, string $message): void {
  if (!$condition) {
    throw new RuntimeException($message);
  }
}

$container = new ContainerBuilder();
$container->set('current_user', new AnonymousUserSession());
$container->set('config.factory', new class {
  public function get($name) { return $name === 'page.front' ? '/node/1' : $this; }
});
Drupal::setContainer($container);
$node = new class {
  public function getType() { return 'armazem'; }
  public function bundle() { return 'armazem'; }
  public function isPublished() { return TRUE; }
  public function id() { return 42; }
  public function getOwner() { return new class { public function id() { return 7; } }; }
  public function get($field) {
    return new class {
      public function first() { return (object) ['locality' => 'Lisboa', 'address_line1' => 'PRIVATE ADDRESS']; }
    };
  }
};
$variables = ['node' => $node, 'view_mode' => 'full'];
armazens_theme_preprocess_node($variables);
check($variables['public_summary'] === TRUE, 'Anonymous details should render, without throwing 403.');
check($variables['public_locality'] === 'Lisboa', 'Only the locality should be extracted.');

$twig = new Environment(new FilesystemLoader(dirname(__DIR__) . '/web/themes/armazens_theme/templates/partials/content'), ['autoescape' => 'html']);
$twig->addFilter(new TwigFilter('clean_class', fn($value) => $value));
$twig->addFilter(new TwigFilter('t', fn($value, $args = []) => strtr($value, $args)));
$twig->addFunction(new TwigFunction('attach_library', fn() => ''));
$twig->addFunction(new TwigFunction('path', fn($route, $params = [], $options = []) => $route === 'user.login' ? '/pt/entrar' : '/pt/garagens/test'));
$twig->addFunction(new TwigFunction('drupal_block', fn() => 'PRIVATE RESERVATION FORM'));
$twig->addFunction(new TwigFunction('drupal_view', fn() => 'PRIVATE OWNER'));
$variables += [
  'attributes' => new Attribute(), 'content_attributes' => new Attribute(),
  'label' => 'PRIVATE TITLE',
  'user' => new class { public function getroles($exclude = FALSE) { return []; } public function id() { return 0; } },
  'content' => [
    'field_fotos' => 'PUBLIC PHOTO', 'field_espaco' => 'PUBLIC TYPE',
    'field_area_individual' => 'PUBLIC AREA', 'field_localidade' => 'PRIVATE ADDRESS',
    'field_descricao' => 'PRIVATE DESCRIPTION', 'field_desc_controlo_acesso' => 'PRIVATE ACCESS CODE',
    'garagem_reviews' => 'PRIVATE REVIEW',
  ],
];
$html = $twig->render('node--armazem--full.html.twig', $variables);
check(substr_count($html, '<h1 ') === 1, 'Public detail must have exactly one H1.');
check(str_contains($html, 'Lisboa') && str_contains($html, 'PUBLIC PHOTO') && str_contains($html, 'PUBLIC TYPE'), 'Public summary must be server-rendered.');
check(str_contains($html, 'href="/pt/entrar"'), 'Public summary needs a crawlable login CTA.');
check(!str_contains($html, 'PRIVATE'), 'Public HTML must not contain protected details.');
$variables['public_summary'] = FALSE;
$html = $twig->render('node--armazem--full.html.twig', $variables);
check(str_contains($html, 'PRIVATE RESERVATION FORM'), 'Authenticated reservation view must remain available.');

$container->set('path.validator', new class {
  public function getUrlIfValidWithoutAccessCheck($path) {
    return match ($path) {
      '/pt/entrar', '/en/login' => Url::fromRoute('user.login'),
      '/pt/conta' => Url::fromRoute('entity.user.canonical', ['user' => 7]),
      '/pt/garagens', '/garagens', '/pt/garagens/' => Url::fromRoute('garagem_pesquisa.list'),
      '/pt/pesquisa/ajax' => Url::fromRoute('garagem_pesquisa.ajax'),
      '/pt/search/node' => Url::fromRoute('search.view_node_search'),
      '/pt/garagens/public', '/pt/garagens/old' => Url::fromRoute('entity.node.canonical', ['node' => 42]),
      default => FALSE,
    };
  }
});
$container->set('url_generator', new class {
  public function generateFromRoute($name, $parameters, $options, $metadata) {
    return '/pt/garagens';
  }
});
$container->set('access_manager', new class {
  public function checkNamedRoute($name, $parameters, $account, $return_as_object) {
    return $account->isAnonymous();
  }
});
check(_garagem_pesquisa_indexable_url('https://garagens.pt/pt/garagens'), 'Canonical public listing must remain indexable.');
foreach (['/garagens', '/pt/garagens/', '/pt/pesquisa/ajax', '/pt/search/node'] as $path) {
  check(!_garagem_pesquisa_indexable_url('https://garagens.pt' . $path), 'Redirecting paths and internal search must stay out of sitemap: ' . $path);
}
$public_node = new class {
  public function bundle() { return 'armazem'; }
  public function hasField($name) { return TRUE; }
  public int $state = 3;
  public function get($name) { return (object) ['value' => $this->state]; }
  public bool $published = TRUE;
  public bool $allowed = TRUE;
  public function id() { return 42; }
  public function hasTranslation($language) { return $language === 'pt-pt'; }
  public function getTranslation($language) { return $this; }
  public function language() { return NULL; }
  public function isPublished() { return $this->published; }
  public function access($op, $account) { return $this->allowed && $account->isAnonymous(); }
  public function toUrl($rel, $options) {
    return new class('<none>') extends Url {
      public function toString($collect_bubbleable_metadata = FALSE) { return '/pt/garagens/public'; }
    };
  }
};
$container->set('entity_type.manager', new class($public_node) {
  public function __construct(public $node) {}
  public function getStorage($type) { return $this; }
  public function load($id) { return $this->node; }
});
$public_url = 'https://garagens.pt/pt/garagens/public';
check(_garagem_pesquisa_indexable_url($public_url, 'pt-pt'), 'Published accessible canonical must remain indexable.');
check(!_garagem_pesquisa_indexable_url($public_url, 'en'), 'Missing translation must not produce hreflang.');
check(!_garagem_pesquisa_indexable_url('https://garagens.pt/pt/garagens/old', 'pt-pt'), 'Old aliases must not enter sitemap.');
$public_node->state = 2;
check(!_garagem_pesquisa_indexable_url($public_url, 'pt-pt'), 'Inactive adverts must not enter sitemap.');
$public_node->state = 3;
$public_node->published = FALSE;
check(!_garagem_pesquisa_indexable_url($public_url, 'pt-pt'), 'Unpublished content must not enter sitemap.');
$public_node->published = TRUE;
$public_node->allowed = FALSE;
check(!_garagem_pesquisa_indexable_url($public_url, 'pt-pt'), 'Private content must not enter sitemap.');
$public_node->allowed = TRUE;
$links = [
  ['url' => $public_url, 'langcode' => 'pt-pt', 'alternate_urls' => ['pt-pt' => $public_url, 'en' => $public_url]],
  ['url' => 'https://garagens.pt/pt/entrar'],
];
garagem_pesquisa_simple_sitemap_links_alter($links, NULL);
check(count($links) === 1 && count($links[0]['alternate_urls']) === 1, 'Sitemap must keep public URL and prune invalid alternatives.');
foreach ([
  'https://garagens.pt/pt/node/42', 'https://garagens.pt/pt/entrar',
  'https://garagens.pt/en/login', 'https://garagens.pt/pt/conta',
  'https://garagens.pt/pt/garagens/test?tipo=mes', 'https://garagens.pt/missing',
  'https://www.garagens.pt/pt/garagens', 'http://garagens.pt/pt/garagens',
] as $url) {
  check(!_garagem_pesquisa_indexable_url($url), 'Must exclude technical/noncanonical URL: ' . $url);
}
echo "PASS: anonymous detail renders public HTML without private fields; authenticated view retained; technical URLs excluded.\n";
