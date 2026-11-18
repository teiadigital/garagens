<?php

namespace Drupal\garagem_pesquisa\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpFoundation\Response;

/** Reject retired paths before routing/access checks, also without Apache. */
final class LegacySeoSubscriber implements EventSubscriberInterface {

  public static function getSubscribedEvents(): array {
    return [KernelEvents::REQUEST => ['onRequest', 33]];
  }

  public function onRequest(RequestEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }
    $path = $event->getRequest()->getPathInfo();
    if (preg_match('~^/(?:en|es|fr|de|nl|sv|fi|ja|zh)(?:/|$)~i', $path)) {
      $event->setResponse(new Response('Conteúdo removido.', 410));
    }
    elseif (preg_match('~^/(?:pt/)?node/(\d+)/?$~', $path, $match)) {
      $internal = '/node/' . $match[1];
      $alias = \Drupal::service('path_alias.manager')->getAliasByPath($internal, 'pt-pt');
      if ($alias === $internal) {
        $event->setResponse(new Response('Página não encontrada.', 404));
      }
      // Existing aliases remain subject to normal entity access and Redirect.
    }
  }

}
