<?php

namespace App\Services\Leiloes;

use RuntimeException;

class ZukLeiloes implements FonteLeiloes
{
    private const BASE = 'https://www.portalzuk.com.br';

    private const CAPITAL = '/todos-imoveis/sp/capital/sao-paulo';

    private const BAIRROS = '/leilao-de-imoveis/b'.self::CAPITAL;

    /** A listagem mostra até este número de anúncios. O resto viria por uma rota que o site fecha para robôs. */
    private const POR_PAGINA = 30;

    public function chave(): string
    {
        return 'zuk';
    }

    public function nome(): string
    {
        return 'Zuk';
    }

    public function listar(NavegadorLeiloes $nav): array
    {
        $paginas = ['/leilao-de-imoveis/c'.self::CAPITAL => true];
        foreach (['centro', 'zona-leste', 'zona-norte', 'zona-oeste', 'zona-sul'] as $zona) {
            $paginas['/leilao-de-imoveis/z/todos-imoveis/sp/sao-paulo/'.$zona] = true;
        }

        $urls = [];
        for ($i = 0; $i < count($paginas); $i++) {
            $pagina = array_keys($paginas)[$i];
            $doc = new TextoLeilao($nav->pagina(self::BASE.$pagina));
            $links = $doc->nos('//*[contains(concat(" ",normalize-space(@class)," ")," card-property ")]//a[@href]');
            if (! $links->length && ! $doc->nos('//*[@class="s-list-properties"]')->length) {
                throw new RuntimeException('Listagem Zuk não reconhecida.');
            }
            $naPagina = [];
            foreach ($links as $link) {
                $caminho = $this->caminho($link->getAttribute('href'));
                if (preg_match('~^/imovel/sp/sao-paulo/[\w-]+/[\w-]+/(\d+-\d+)$~', $caminho, $m)
                    && ! preg_match('~\bteste\b~i', $caminho)) {
                    $urls[$m[1]] = $naPagina[$m[1]] = self::BASE.$caminho;
                }
            }

            // Zona com menos anúncios que o teto já mostrou tudo: só a zona cheia pede as páginas dos bairros dela.
            $zona = preg_match('~/z/.+/([a-z-]+)$~', $pagina, $m) ? $m[1] : null;
            if ($zona === null || count($naPagina) < self::POR_PAGINA) {
                continue;
            }
            foreach ($doc->nos('//a[contains(@href,"/leilao-de-imoveis/b/")]/@href') as $href) {
                $bairro = $this->caminho($href->nodeValue);
                if (count($paginas) >= 150) {
                    break;
                }
                if (preg_match('~^'.self::BAIRROS.'/'.$zona.'/[\w-]+$~', $bairro)) {
                    $paginas[$bairro] = true;
                }
            }
        }
        if (! $urls) {
            throw new RuntimeException('Zuk sem anúncios na capital.');
        }

        return array_values($urls);
    }

    private function caminho(string $href): string
    {
        if (str_starts_with($href, self::BASE.'/')) {
            $href = substr($href, strlen(self::BASE));
        }

        return rtrim(preg_split('/[?#]/', $href, 2)[0], '/');
    }

    public function ler(string $html, string $url): ?array
    {
        $doc = new TextoLeilao($html);
        $principal = $doc->nos('//*[@class="property-main-content"]')->item(0);
        if (! $principal) {
            throw new RuntimeException('Ficha Zuk ausente.');
        }

        $titulo = $doc->texto('.//h1', $principal);
        $estado = $doc->texto('.//*[@class="card-action-header-title"]', $principal);
        if (TextoLeilao::encerrado($estado) || preg_match('/\bteste\b/iu', $titulo) || str_contains($url, '-teste-')) {
            return null;
        }

        $local = $doc->texto('.//*[@class="property-address"]', $principal);
        $partes = explode(' - ', $local);
        $cidade = array_pop($partes);
        $bairro = array_pop($partes);
        if (! $bairro || ! $partes) {
            throw new RuntimeException('Endereço Zuk inválido.');
        }
        $endereco = TextoLeilao::endereco(implode(', ', $partes).', '.$cidade, $bairro);
        if ($endereco === null) {
            return null;
        }

        $caminho = $this->caminho($url);
        $descricao = $doc->texto('.//*[@class="property-info-text"]', $principal);
        if (! $titulo || ! $descricao || ! preg_match('~^/imovel/sp/sao-paulo/[\w-]+/[\w-]+/(\d+-\d+)$~', $caminho, $m)) {
            throw new RuntimeException('Identificação do imóvel Zuk inválida.');
        }
        $codigo = $m[1];
        $url = self::BASE.$caminho;

        $datas = [];
        foreach ($doc->nos('.//*[@class="card-action-items"]/*[@class="card-action-item"]', $principal) as $item) {
            $quando = $doc->texto('.//*[@class="card-action-item-date"]', $item);
            if (! $quando && $doc->texto('.//*[@class="card-action-item-type-bid"]', $item)) {
                continue;
            }
            $rotulo = $doc->texto('.//*[contains(@class,"card-action-item-text")]', $item);
            $ordem = preg_match('/(\d+)[ºª°]/u', $rotulo, $m) ? (int) $m[1] : count($datas) + 1;
            $preco = $doc->texto('.//*[@class="card-action-item-value"]', $item);
            $datas[] = TextoLeilao::praca($ordem, $quando, $preco);
        }
        if (! $datas) {
            throw new RuntimeException('Praças da Zuk ausentes.');
        }

        $comitente = $doc->texto('.//*[@class="box-action-bank"]//img/@alt', $principal);
        // O vendedor do anúncio decide: tribunal é judicial; banco ou empresa vende fora da Justiça.
        // Menção a processo no texto não conta, porque costuma ser ação do antigo dono contra o banco.
        $modalidade = match (true) {
            preg_match('/\b(?:extrajudicial|alienação fiduciária)\b/iu', $titulo.' '.$estado) === 1 => 'extrajudicial',
            preg_match('/\b(?:judicial|tribunal|justiça|vara)\b/iu', $titulo.' '.$estado.' '.$comitente) === 1 => 'judicial',
            filled($comitente) && ! preg_match('/^outros/iu', $comitente) => 'extrajudicial',
            default => null,
        };
        $avaliacao = TextoLeilao::valor($doc->texto('.//*[@class="card-action-evaluation"]', $principal));
        $ocupacao = $doc->texto('.//*[@class="property-status-title"]', $principal);
        $observacoes = $doc->texto('.//*[contains(concat(" ",@class," ")," div-text-observacoes ")]', $principal);
        $metragem = '';
        foreach ($doc->nos('.//*[contains(@class,"property-featured-item-content")][contains(.,"Metragem")]', $principal) as $item) {
            $metragem .= ' '.preg_replace('/\s+/u', ' ', $item->textContent).' .';
        }
        $metragem = preg_replace('/Metragem (privativa|total|terreno|construída)/iu', 'Área $1 ', $metragem);

        // Os relacionados usam a pasta `mini`; as fotos do anúncio ficam em `detalhe`.
        $fotos = $doc->fotos('~^https://imagens\.portalzuk\.com\.br/detalhe/\d{4}/\d{2}/[a-f0-9]{32}\.(?:jpe?g|png|webp)$~');

        return compact('codigo', 'url', 'modalidade', 'datas', 'avaliacao', 'fotos') + $endereco
            + TextoLeilao::fatos($titulo, $descricao.' '.$ocupacao.' '.$metragem, $bairro, $observacoes);
    }
}
