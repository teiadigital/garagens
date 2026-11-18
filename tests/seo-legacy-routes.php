<?php
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/web/modules/custom/garagem_pesquisa/src/EventSubscriber/LegacySeoSubscriber.php';

use Drupal\garagem_pesquisa\EventSubscriber\LegacySeoSubscriber;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

$container = new ContainerBuilder();
$container->set('path_alias.manager', new class {
  public function getAliasByPath($path, $language) {
    return $path === '/node/42' ? '/garagens/public' : $path;
  }
});
Drupal::setContainer($container);
$kernel = new class implements HttpKernelInterface {
  public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = TRUE): Response {
    return new Response();
  }
};
$subscriber = new LegacySeoSubscriber();
$cases = ['/pt/node/99' => 404, '/node/99' => 404, '/pt/node/42' => NULL,
  '/pt/garagens/public' => NULL, '/english' => NULL, '/pt/node/42/edit' => NULL];
foreach (['en', 'es', 'fr', 'de', 'nl', 'sv', 'fi', 'ja', 'zh'] as $code) {
  $cases['/' . $code] = 410;
  $cases['/' . $code . '/armazens/pesquisar'] = 410;
}
foreach ($cases as $path => $status) {
  $event = new RequestEvent($kernel, Request::create($path), HttpKernelInterface::MAIN_REQUEST);
  $subscriber->onRequest($event);
  if ($event->getResponse()?->getStatusCode() !== $status) {
    throw new RuntimeException('Unexpected response: ' . $path);
  }
}
echo "PASS: retired languages return 410; missing node aliases return 404; valid paths remain unchanged.\n";
