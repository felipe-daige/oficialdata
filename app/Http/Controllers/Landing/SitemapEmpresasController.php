<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Services\Rfb\CnpjIndexavel;
use App\Support\Marca;

/**
 * Sitemap das páginas públicas de CNPJ (`/consulta/{cnpj}`), separado do `/sitemap.xml` das páginas
 * institucionais: aquele é um `urlset` de ~40 endereços, este é um índice de dezenas de milhares.
 *
 * Só entra a lista curada da view `cnpj_indexavel` (carga `rfb:cnpj-indexavel-sync`), nunca os 60
 * milhões de CNPJs possíveis. Sem cache de propósito: são 50 mil linhas de um índice por `posicao`,
 * e o buscador lê sitemap poucas vezes por dia.
 */
class SitemapEmpresasController extends Controller
{
    /** Teto do protocolo sitemaps.org por arquivo. */
    public const POR_ARQUIVO = 50000;

    public function __construct(private readonly CnpjIndexavel $lista) {}

    public function indice()
    {
        $lastmod = $this->lista->publicadaEm()?->format('Y-m-d');
        $arquivos = (int) ceil($this->lista->total() / self::POR_ARQUIVO);
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        for ($n = 1; $n <= $arquivos; $n++) {
            $xml .= '  <sitemap><loc>'.e(Marca::url("/sitemap-empresas-{$n}.xml")).'</loc>'
                .($lastmod ? "<lastmod>{$lastmod}</lastmod>" : '')."</sitemap>\n";
        }

        return $this->xml($xml.'</sitemapindex>');
    }

    public function pagina(int $pagina)
    {
        abort_if($pagina < 1 || $pagina > (int) ceil($this->lista->total() / self::POR_ARQUIVO), 404);

        $lastmod = $this->lista->publicadaEm()?->format('Y-m-d');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($this->lista->pagina($pagina, self::POR_ARQUIVO) as $cnpj) {
            $xml .= '  <url><loc>'.e(Marca::url('/consulta/'.$cnpj)).'</loc>'
                .($lastmod ? "<lastmod>{$lastmod}</lastmod>" : '')."</url>\n";
        }

        return $this->xml($xml.'</urlset>');
    }

    private function xml(string $conteudo)
    {
        return response($conteudo, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
