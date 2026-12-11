# Aplicar as correções SEO no Hostinger

## Verificação de 11 de dezembro de 2026

- A listagem responde 200 e inclui ligações HTML para PT26080002 a PT26080013.
- O sitemap lido contém 20 URLs HTTPS sem www, incluindo os 12 anúncios. Não contém idiomas retirados.
- PT26080002, PT26080010 e PT26080013 apresentam canonical próprio e descrições distintas.
- `/pt/entrar` apresenta `noindex, follow`.
- `https://www.garagens.pt/es/armazens/pesquisar` responde 410.
- Cadeia confirmada: `http://www.garagens.pt/pt/home/` → `https://www.garagens.pt/pt/home/` → `https://garagens.pt/pt` → 200. São dois redirecionamentos; deve existir apenas um.

Não foi alterado o alojamento nem a base de dados de produção nesta revisão.
As verificações HTTP não substituem o teste publicado do Search Console.

## 1. Publicar o código

Usar o processo habitual de publicação do projeto. Incluir `composer.json`,
`composer.lock`, o módulo `web/modules/custom/garagem_pesquisa`, os templates do
tema e as regras `.htaccess` e `web/robots.txt` já existentes no repositório.
Preservar `settings.php`, ficheiros enviados pelos utilizadores e base de dados.

Manter a estrutura atual de alojamento. Se o document root é `web/`, o servidor
usa `web/.htaccess`. Se é a raiz do projeto, publicar também o `.htaccess` da raiz.
O Composer passa a preservar os dois ficheiros SEO em `web/`; nas atualizações
de Drupal, comparar manualmente com o scaffold novo para integrar correções de
segurança. Não é necessário atualizar dependências para esta revisão.

## 2. Aplicar atualizações Drupal

No SSH, entrar na pasta que contém `composer.json` e `vendor/` e executar:

```sh
vendor/bin/drush --uri=https://garagens.pt updatedb -y
vendor/bin/drush --uri=https://garagens.pt php:eval 'node_access_rebuild();'
vendor/bin/drush --uri=https://garagens.pt cache:rebuild
vendor/bin/drush --uri=https://garagens.pt php:eval '\Drupal::service("simple_sitemap.generator")->rebuildQueue()->generate();'
```

As atualizações 10001–10003 só correm se estiverem pendentes. Se a geração ficar
em fila, executar cron até terminar e verificar o XML publicado. Não importar
toda a configuração: o projeto tem duas exportações diferentes.
Sem SSH, usar `/update.php` autenticado como administrador, reconstruir permissões
de conteúdo na administração se solicitado, limpar caches e regenerar pela
página de administração do Simple XML Sitemap.

## 3. Eliminar o salto adicional no alojamento

Primeiro confirmar que as regras `.htaccess` do repositório estão publicadas.
Já encaminham HTTP/www para HTTPS sem www e normalizam `home`, `pesquisa` e
barras finais `/pt` na mesma resposta.

No hPanel, abrir **Websites → Manage site → SSL**. No menu **⋮** do domínio,
selecionar **Unforce HTTPS**, se disponível no plano. Manter o certificado SSL
instalado e válido: o redirecionamento obrigatório para HTTPS fica a cargo do
projeto, corrigindo também domínio e caminho no mesmo salto. Ver
[documentação oficial Hostinger](https://www.hostinger.com/support/1583201-how-to-enable-or-disable-https-for-your-website-at-hostinger/).

Limpar caches do alojamento e CDN. Testar imediatamente:

```sh
curl -sS -D - -o /dev/null http://www.garagens.pt/pt/home/
curl -sS -D - -o /dev/null http://garagens.pt/pt/garagens
curl -sS -D - -o /dev/null https://www.garagens.pt/pt/politica-privacidade
```

Cada resposta deve ser 301 com `Location` diretamente para o URL final sem www;
no primeiro caso, `https://garagens.pt/pt`. Se HTTP servir conteúdo com 200,
reativar **Force HTTPS** e corrigir a aplicação do `.htaccess` antes de repetir.
Se persistirem dois saltos, ou não existir **Unforce HTTPS**, pedir ao suporte:

> O site Drupal normaliza protocolo, host e caminhos no .htaccess. O pedido
> http://www.garagens.pt/pt/home/ recebe primeiro Location:
> https://www.garagens.pt/pt/home/ e só depois https://garagens.pt/pt.
> Precisamos de um único 301 para https://garagens.pt/pt. Retirem a regra anterior
> ao .htaccess que preserva www, ou apliquem o destino completo nessa camada.
> /en, /es, /fr, /de, /nl, /sv, /fi, /ja e /zh e descendentes devem terminar
> com 410/404, sem redirecionamento para português.

## 4. Validar

Testar com GET sem sessão iniciada, após limpar caches:

| Pedido | Resultado esperado |
| --- | --- |
| `/home`, `/pt/home`, `/pesquisa`, `/pt/pesquisa`, `/pt/` | Um 301 para o destino português final |
| Idiomas retirados e descendentes, incluindo HTTP/www | 410 ou 404 |
| `/pt/node/ID` com equivalente público | 301 para o alias real |
| `/pt/node/ID` sem equivalente | 404 ou 410 |
| Login e conta | `noindex, follow`, fora do sitemap |
| `/sitemap.xml` | 200, XML válido, apenas URLs finais indexáveis |
| PT26080002 a PT26080013 | URL pública, canonical próprio, no sitemap e no HTML da listagem |

Contar saltos:

```sh
curl -sS -L --max-redirs 5 -o /dev/null -w 'HTTP=%{http_code} saltos=%{num_redirects} final=%{url_effective}\n' http://www.garagens.pt/pt/home/
```

Esperado: `HTTP=200 saltos=1 final=https://garagens.pt/pt`.

URLs `node` que também mudem de domínio podem precisar de um mapa de aliases
no servidor para evitar dois saltos. Construir esse mapa a partir dos aliases
reais da base de dados de produção e aplicá-lo antes da regra genérica de host.
Não redirecionar todos os IDs para a listagem ou homepage.

## 5. Search Console

Submeter novamente `https://garagens.pt/sitemap.xml`. Inspecionar PT26080002,
PT26080010 e PT26080013 com **Testar URL publicado**, confirmar indexação permitida
e canonical próprio e iniciar as validações dos problemas corrigidos.

Aos 7 e 14 dias após publicação, comparar páginas indexadas, anúncios detetados
mas não rastreados, erros 403/5xx, impressões e cliques. Confirmar mensalmente que
novos anúncios ativos aparecem automaticamente no sitemap e na listagem.
Os erros históricos podem demorar a desaparecer dos relatórios.
