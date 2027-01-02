<?php

namespace App\Services\Leiloes;

use RuntimeException;

class MegaLeiloes implements FonteLeiloes
{
    private const BASE = 'https://www.megaleiloes.com.br';

    public function chave(): string
    {
        return 'mega';
    }

    public function nome(): string
    {
        return 'Mega Leilões';
    }

    public function listar(NavegadorLeiloes $nav): array
    {
        $urls = [];
        for ($pagina = 1; $pagina <= 20; $pagina++) {
            $doc = new TextoLeilao($nav->pagina(self::BASE.'/imoveis/sp/sao-paulo?pagina='.$pagina));
            $antes = count($urls);
            $links = $doc->nos('//a[contains(concat(" ",normalize-space(@class)," ")," card-title ")][@href]');
            if (! $links->length) {
                throw new RuntimeException('Listagem Mega sem cartões.');
            }

            foreach ($links as $link) {
                $href = $link->getAttribute('href');
                if (str_starts_with($href, self::BASE.'/')) {
                    $href = substr($href, strlen(self::BASE));
                }
                $caminho = rtrim(preg_split('/[?#]/', $href, 2)[0], '/');
                if (! preg_match('~^/imoveis/[\w-]+/sp/sao-paulo/[\w-]+-([jx]\d+)$~i', $caminho, $m)
                    || preg_match('~\bteste\b~i', $caminho)) {
                    continue;
                }
                $estado = $doc->texto('ancestor::*[contains(concat(" ",normalize-space(@class)," ")," card ")][1]//*[@class="card-status"]', $link);
                if (! TextoLeilao::encerrado($estado) && ! preg_match('/\bteste\b/iu', $link->textContent)) {
                    $urls[strtoupper($m[1])] = self::BASE.$caminho;
                }
            }

            if (count($urls) === $antes) {
                break;
            }
        }
        if (! $urls) {
            throw new RuntimeException('Mega sem anúncios na capital.');
        }

        return array_values($urls);
    }

    public function ler(string $html, string $url): ?array
    {
        $doc = new TextoLeilao($html);
        $titulo = $doc->texto('//h1');
        $resumo = $doc->nos('//*[contains(concat(" ",normalize-space(@class)," ")," summary-info ")]')->item(0);
        $estado = $resumo ? $doc->texto('.//*[@class="instance-text"]', $resumo) : '';

        if (preg_match('/\bteste\b/iu', $titulo) || str_contains($url, '-teste-')
            || TextoLeilao::encerrado($estado.' '.$doc->texto('//body/@class'))
            || ($resumo && str_contains($resumo->textContent, 'Valor de Referência:') && ! $estado)) {
            return null;
        }

        $endereco = TextoLeilao::endereco($doc->texto('//*[contains(@class,"locality")]//*[@class="value"]'));
        if ($endereco === null) {
            return null;
        }

        $codigo = $doc->texto('//*[normalize-space(.)="Código Lote"]/following-sibling::*[@class="value"][1]');
        $modalidade = mb_strtolower($doc->texto('//*[@class="batch-type"]'));
        $descricao = $doc->texto('//*[@id="tab-description"]//*[@class="content"]');
        if (! $resumo || ! preg_match('/^[JX]\d+$/', $codigo) || ! $titulo || ! $descricao
            || ! in_array($modalidade, ['judicial', 'extrajudicial'], true)) {
            throw new RuntimeException('Identificação do lote Mega inválida.');
        }

        $datas = [];
        // Uma praça tem Início e Data no mesmo bloco. Os cartões relacionados repetem as classes.
        $pracas = $doc->nos('.//*[contains(concat(" ",normalize-space(@class)," ")," instance ")]', $resumo);
        foreach ($pracas as $praca) {
            $quando = $doc->texto('(.//span[contains(@class,"-instance-date")])[last()]', $praca);
            if (preg_match('/^Início\b/iu', $quando)) {
                throw new RuntimeException('Praça sem encerramento na Mega.');
            }
            $preco = $doc->texto('.//*[@class="card-instance-value"]', $praca);
            $ordem = preg_match('/(\d+)[ªºa]/iu', $quando, $m) ? (int) $m[1] : count($datas) + 1;
            $datas[] = TextoLeilao::praca($ordem, $quando, $preco);
        }
        if (! $datas) {
            throw new RuntimeException('Praças da Mega ausentes.');
        }

        $unidade = '/\b(?:apartamento(?: duplex)?(?: sob)? n[º°.]?|apto[:.]|unid(?:ade)?\.?)\s*(\d+[a-z]?)\b/iu';
        if (! $endereco['complemento'] && TextoLeilao::tipo($titulo) === 'apartamento'
            && preg_match($unidade, $titulo.' '.mb_substr($descricao, 0, 500), $m)) {
            $endereco['complemento'] = 'apto '.$m[1];
        }
        $url = self::BASE.parse_url($url, PHP_URL_PATH);
        $avaliacao = TextoLeilao::valor($doc->texto('//*[contains(@class,"rating-value")]//*[@class="value"]'));

        // O carrossel de relacionados usa o mesmo servidor: a pasta com o número do lote separa as fotos.
        $fotos = $doc->fotos('~^https://cdn1\.megaleiloes\.com\.br/batches/'.substr($codigo, 1).'/[a-f0-9]{32}_670x380\.(?:jpe?g|png|webp)$~');

        return compact('codigo', 'url', 'modalidade', 'datas', 'avaliacao', 'fotos') + $endereco
            + TextoLeilao::fatos($titulo, $descricao, $endereco['bairro']);
    }
}
