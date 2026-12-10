<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Support\Landing\BlogPostCatalog;
use App\Support\Landing\VerticaisSolucoes;
use App\Support\Marca;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    private const CACHE_TTL = 3600;

    public function __invoke()
    {
        // v9: relatórios e datas das views próprias por ferramenta. O bump é obrigatório a cada mudança de saída —
        // sem ele o sitemap cacheado continuaria servindo a versão antiga por até uma hora.
        $xml = Cache::remember('sitemap_xml_conteudos_v10', self::CACHE_TTL, fn () => $this->buildXml());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Folha de estilo do sitemap: sem ela o navegador mostra uma parede de XML cru. Crawler
     * ignora a instrução de processamento, então isso é puramente para leitura humana.
     *
     * Servida por rota (e não como arquivo em `public/`) porque `public/` não é bind-mount: um
     * arquivo estático lá só sairia da imagem em rebuild. Não é Blade de propósito — XSL usa `@`
     * em XPath (`@loc`), que o compilador de Blade tentaria ler como diretiva.
     */
    public function stylesheet()
    {
        return response($this->buildXsl(), 200, ['Content-Type' => 'text/xsl; charset=UTF-8']);
    }

    private function buildXml(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<?xml-stylesheet type="text/xsl" href="'.Marca::url('/sitemap.xsl').'"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($this->urls() as $url) {
            $xml .= '  <url>'."\n";
            $xml .= '    <loc>'.Marca::url().$url['loc'].'</loc>'."\n";
            $xml .= '    <lastmod>'.$url['lastmod'].'</lastmod>'."\n";
            $xml .= '    <changefreq>'.$url['changefreq'].'</changefreq>'."\n";
            $xml .= '    <priority>'.$url['priority'].'</priority>'."\n";
            $xml .= '  </url>'."\n";
        }

        $xml .= '</urlset>';

        return $xml;
    }

    private function urls(): array
    {
        $posts = BlogPostCatalog::all();
        $blogIndexLastmod = $this->blogIndexLastmod($posts);

        $urls = [
            ['loc' => '/', 'priority' => '1.0', 'changefreq' => 'weekly', 'lastmod' => $this->lastmodFor('views/landing_page/paginas/inicio.blade.php')],
            ['loc' => '/sobre', 'priority' => '0.7', 'changefreq' => 'monthly', 'lastmod' => $this->lastmodFor('views/landing_page/paginas/sobre.blade.php')],
            ['loc' => '/apis', 'priority' => '0.8', 'changefreq' => 'weekly', 'lastmod' => $this->lastmodFor('views/landing_page/paginas/apis.blade.php')],
            // Páginas por público (09/12/2026): endereço curto, lista de PaginasPublico, a mesma da rota.
            ...array_map(fn (string $slug) => [
                'loc' => '/'.$slug,
                'priority' => '0.9',
                'changefreq' => 'monthly',
                'lastmod' => max(
                    $this->lastmodFor('views/landing_page/paginas/publico.blade.php'),
                    $this->lastmodFor('../app/Support/Landing/PaginasPublico.php'),
                ),
            ], \App\Support\Landing\PaginasPublico::SLUGS),
            // Vertical que segue no ar fora da vitrine (contadores). A lista vem de VerticaisSolucoes.
            ...array_map(fn (string $slug) => [
                'loc' => '/solucoes/'.$slug,
                'priority' => '0.9',
                'changefreq' => 'monthly',
                'lastmod' => $this->lastmodFor('views/landing_page/solucoes/'.$slug.'.blade.php'),
            ], VerticaisSolucoes::SLUGS),
            ...array_map(fn (string $slug) => [
                'loc' => '/solucoes/'.$slug,
                'priority' => '0.9',
                'changefreq' => 'monthly',
                'lastmod' => max(
                    $this->lastmodFor('views/landing_page/solucoes/'.match ($slug) {
                        'consultas' => 'consultas',
                        'investigacao' => 'investigacao',
                        'monitoramento' => 'processos',
                        'relatorios' => 'relatorios',
                        default => 'ferramenta',
                    }.'.blade.php'),
                    $this->lastmodFor('../app/Support/Landing/FerramentasPublicas.php'),
                    $this->lastmodFor('../app/Http/Controllers/Landing/LandingPageController.php'),
                ),
            ], \App\Support\Landing\FerramentasPublicas::SLUGS),
            ['loc' => '/precos', 'priority' => '0.8', 'changefreq' => 'monthly', 'lastmod' => $this->lastmodFor('views/landing_page/paginas/precos.blade.php')],
            // Só a página da ferramenta entra. As URLs de resultado (/consulta/{cnpj}) são
            // 60 milhões de endereços possíveis e ficam fora por construção: o buscador chega nelas
            // por link, e as que não existem já respondem `noindex` + 404.
            ['loc' => '/consulta', 'priority' => '0.9', 'changefreq' => 'weekly', 'lastmod' => $this->lastmodFor('views/landing_page/paginas/consulta.blade.php')],
            ['loc' => '/conteudos', 'priority' => '0.8', 'changefreq' => 'weekly', 'lastmod' => $blogIndexLastmod],
            ['loc' => '/duvidas', 'priority' => '0.7', 'changefreq' => 'monthly', 'lastmod' => $this->lastmodFor('views/landing_page/paginas/duvidas.blade.php')],
            ['loc' => '/cadastro', 'priority' => '0.7', 'changefreq' => 'monthly', 'lastmod' => $this->lastmodFor('views/landing_page/auth/cadastro.blade.php')],
            // /agendar é página de conversão indexável (tem canonical e `robots: index,follow`) e
            // estava fora do sitemap — o Google só chegava nela por link interno.
            ['loc' => '/agendar', 'priority' => '0.6', 'changefreq' => 'monthly', 'lastmod' => $this->lastmodFor('views/landing_page/auth/agendar.blade.php')],
            ['loc' => '/termos', 'priority' => '0.3', 'changefreq' => 'yearly', 'lastmod' => $this->lastmodFor('views/landing_page/paginas/termos.blade.php')],
            ['loc' => '/privacidade', 'priority' => '0.3', 'changefreq' => 'yearly', 'lastmod' => $this->lastmodFor('views/landing_page/paginas/privacidade.blade.php')],
        ];

        foreach (BlogPostCatalog::topics() as $topic) {
            $urls[] = [
                'loc' => '/conteudos/'.$topic['slug'],
                'priority' => '0.8',
                'changefreq' => 'weekly',
                'lastmod' => $blogIndexLastmod,
            ];
        }

        foreach ($posts as $post) {
            $urls[] = [
                'loc' => '/conteudos/'.$post['slug'],
                'priority' => '0.7',
                'changefreq' => 'monthly',
                'lastmod' => $post['data'],
            ];
        }

        return $urls;
    }

    private function buildXsl(): string
    {
        $marca = htmlspecialchars(Marca::nome(), ENT_QUOTES);
        $dominio = htmlspecialchars(Marca::dominio(), ENT_QUOTES);

        return <<<XSL
        <?xml version="1.0" encoding="UTF-8"?>
        <xsl:stylesheet version="1.0"
            xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
            xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9">
          <xsl:output method="html" encoding="UTF-8" indent="yes"/>
          <xsl:template match="/">
            <html lang="pt-BR">
              <head>
                <meta charset="UTF-8"/>
                <meta name="viewport" content="width=device-width, initial-scale=1"/>
                <meta name="robots" content="noindex,follow"/>
                <title>Sitemap, {$marca}</title>
                <style>
                  :root { --bg:#f8fafc; --card:#fff; --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --accent:#1e4fa0; }
                  @media (prefers-color-scheme: dark) {
                    :root { --bg:#0b1220; --card:#111c31; --ink:#e6edf7; --muted:#94a3b8; --line:#1f2f4a; --accent:#7aa5ef; }
                  }
                  * { box-sizing:border-box; }
                  body { margin:0; padding:32px 20px; background:var(--bg); color:var(--ink);
                         font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif; }
                  .wrap { max-width:1040px; margin:0 auto; }
                  h1 { font-size:20px; margin:0 0 4px; letter-spacing:-.01em; }
                  .sub { color:var(--muted); font-size:13px; margin:0 0 20px; }
                  .card { background:var(--card); border:1px solid var(--line); border-radius:10px; overflow:hidden; }
                  .scroll { overflow-x:auto; }
                  table { border-collapse:collapse; width:100%; min-width:640px; }
                  th { text-align:left; font-size:11px; text-transform:uppercase; letter-spacing:.04em;
                       color:var(--muted); font-weight:600; padding:12px 16px; border-bottom:1px solid var(--line); }
                  td { padding:11px 16px; border-bottom:1px solid var(--line); vertical-align:top; }
                  tr:last-child td { border-bottom:0; }
                  a { color:var(--accent); text-decoration:none; word-break:break-all; }
                  a:hover { text-decoration:underline; }
                  .num { color:var(--muted); font-variant-numeric:tabular-nums; width:48px; }
                  .meta { color:var(--muted); font-variant-numeric:tabular-nums; white-space:nowrap; }
                  .foot { color:var(--muted); font-size:12px; margin-top:14px; }
                </style>
              </head>
              <body>
                <div class="wrap">
                  <h1>Sitemap de {$dominio}</h1>
                  <p class="sub">
                    <xsl:value-of select="count(s:urlset/s:url)"/> páginas declaradas para
                    mecanismos de busca. Esta visualização é só para leitura humana, o crawler lê o XML.
                  </p>
                  <div class="card">
                    <div class="scroll">
                      <table>
                        <tr>
                          <th class="num">#</th>
                          <th>URL</th>
                          <th class="meta">Atualizada</th>
                          <th class="meta">Frequência</th>
                          <th class="meta">Prioridade</th>
                        </tr>
                        <xsl:for-each select="s:urlset/s:url">
                          <tr>
                            <td class="num"><xsl:value-of select="position()"/></td>
                            <td>
                              <a href="{s:loc}"><xsl:value-of select="s:loc"/></a>
                            </td>
                            <td class="meta"><xsl:value-of select="s:lastmod"/></td>
                            <td class="meta"><xsl:value-of select="s:changefreq"/></td>
                            <td class="meta"><xsl:value-of select="s:priority"/></td>
                          </tr>
                        </xsl:for-each>
                      </table>
                    </div>
                  </div>
                  <p class="foot">Gerado por {$marca}.</p>
                </div>
              </body>
            </html>
          </xsl:template>
        </xsl:stylesheet>
        XSL;
    }

    private function lastmodFor(string $viewPath): string
    {
        $fullPath = resource_path($viewPath);
        $mtime = @filemtime($fullPath);

        return date('Y-m-d', $mtime ?: time());
    }

    private function blogIndexLastmod(array $posts): string
    {
        $latest = null;
        foreach ($posts as $post) {
            if ($latest === null || $post['data'] > $latest) {
                $latest = $post['data'];
            }
        }

        return $latest ?? date('Y-m-d');
    }
}
