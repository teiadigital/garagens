# Aplicação das correções SEO

As alterações no repositório não modificam a base de dados ou a CDN de produção.
O relatório de 26/09/2026 identificou HTTP 403 nos anúncios. Foi encontrado um
bloqueio explícito em `armazens_theme_preprocess_node()`: lançava uma exceção 403
para qualquer visitante anónimo no detalhe. Esse bloqueio foi removido e o
template passou a renderizar um resumo público com uma lista restrita de campos.
Morada completa, descrição livre, instruções de acesso, proprietário e formulário
de reserva não são incluídos nesse resumo. O controlo de acesso da entidade
continua a decidir se o anúncio pode ser consultado; não há exceções por Googlebot.
Não publicar um anúncio privado só para obter HTTP 200.

## Aplicar no ambiente Drupal de destino

Depois de disponibilizar o código, executar a partir da raiz do projeto:

```sh
vendor/bin/drush --uri=https://garagens.pt updatedb -y
vendor/bin/drush --uri=https://garagens.pt php:eval 'node_access_rebuild();'
vendor/bin/drush --uri=https://garagens.pt cache:rebuild
vendor/bin/drush --uri=https://garagens.pt php:eval '\Drupal::service("simple_sitemap.generator")->rebuildQueue()->generate();'
```

A atualização `garagem_pesquisa_update_10002` reaplica as permissões públicas e
ativa a normalização de rotas do módulo Redirect com verificação de acesso.
O módulo trata o 301 de `/node/*` para o alias existente. URLs sem alias recebem
noindex. Login e áreas funcionais recebem noindex, follow independentemente do idioma.
Sitemap e hreflang filtram URLs técnicas, parâmetros, rotas inexistentes e conteúdo
sem acesso anónimo. As traduções de anúncios têm de estar publicadas e usar o alias
canónico correspondente. Evitar uma importação integral: existem duas exportações distintas,
em `config/sync` e `web/config/sync`. A geração de sitemaps pode precisar de
execuções adicionais do cron até esvaziar a fila. Limpar também a cache da CDN.
As regras Apache pressupõem que o proxy HTTPS define `X-Forwarded-Proto`
corretamente. Se o servidor não usar `.htaccess`, configurar as mesmas regras
na CDN/servidor: HTTP e www devem ir diretamente para HTTPS sem www, preservando
caminho e parâmetros. Preservar `.htaccess` e `robots.txt` em atualizações do scaffold.

## Verificar após aplicação

- Pedidos GET anónimos à homepage, listagem, FAQ e dois anúncios publicados: 200.
- Confirmar que rascunhos e anúncios privados continuam inacessíveis.
- Confirmar 301 de HTTP/www para HTTPS sem www, preservando a query string e sem ciclos.
- Confirmar um title, uma description e um H1 nas páginas públicas.
- Confirmar canonical com alias e idioma da página, sem www.
- Confirmar o mesmo canonical limpo no anúncio com `?tipo=mes`.
- Confirmar 301 de `/pt/node/ID` para o alias público e noindex se não existir alias.
- Confirmar login/conta fora do sitemap e das relações hreflang.
- Confirmar noindex, follow nas pesquisas filtradas e listagens vazias.
- Confirmar `/pt/garagens` no sitemap e ausência de anúncios privados.
- Validar o JSON-LD da homepage e executar o teste de URL publicado no Search Console.

## Verificações locais

```sh
php tests/seo-public-summary.php
php tests/seo-faq-link.php
```

O primeiro teste renderiza o template Twig nos modos público e autenticado,
verifica o H1 e o CTA e confirma que valores privados não aparecem no resumo.
Também verifica a exclusão de URLs técnicas. Não substitui testes HTTP com a
base de dados real. Neste ambiente o Drush não consegue completar o bootstrap.

## Itens que dependem dos conteúdos e de produção

Se um anúncio publicado continuar com 403, verificar estado da tradução, registos
`node_access`, módulos de acesso e logs do servidor/CDN. Não usar exceções por User-Agent.
A correção do erro só fica confirmada com resposta pública 200 e teste do Search Console.
Testar ambas as amostras do relatório: `/pt/garagens/pt26080001` e
`/pt/garagens/pt26080011?tipo=mes`, além da segunda URL sem parâmetros.
Depois de confirmar o teste em direto, voltar a submeter o sitemap, solicitar
indexação de uma pequena amostra e acompanhar as validações durante 7 a 14 dias.
As 17 URLs 404 não foram fornecidas individualmente; não criar redirecionamentos
genéricos para a homepage. Mapear apenas substitutos equivalentes e manter
404/410 para conteúdos removidos sem substituto.

Páginas por localidade, novos aliases com redirecionamentos, schema de FAQs e
breadcrumbs requerem inventário dos conteúdos e URLs ativos. Não foram gerados
conteúdos locais, perguntas, preços, avaliações ou URLs fictícias. Os aliases atuais
foram preservados. Rever também alt text das fotografias nos conteúdos publicados.
