<?php

namespace App\Services\Leiloes;

use RuntimeException;

class FrazaoLeiloes implements FonteLeiloes
{
    private const BASE = 'https://www.frazaoleiloes.com.br';

    public function chave(): string
    {
        return 'frazao';
    }

    public function nome(): string
    {
        return 'Frazão Leilões';
    }

    /** A lista de lotes de cada leilão vem por um caminho fechado para robôs. O mapa do site é liberado e traz os lotes atuais. */
    public function listar(NavegadorLeiloes $nav): array
    {
        preg_match_all('~<loc>\s*'.preg_quote(self::BASE, '~').'(/lote/(\d+)-[\w-]+)\s*</loc>~', $nav->pagina(self::BASE.'/sitemap-lotes.xml'), $lotes, PREG_SET_ORDER);
        $urls = [];
        foreach ($lotes as [, $caminho, $codigo]) {
            // A cidade é o fim do endereço, com ou sem a sigla do estado.
            if (preg_match('~-sao-paulo(?:-?sp)?$~', $caminho)) {
                $urls[$codigo] = self::BASE.$caminho;
            }
        }
        if (! $urls) {
            throw new RuntimeException('Frazão sem anúncios na capital.');
        }

        return array_values($urls);
    }

    public function ler(string $html, string $url): ?array
    {
        $doc = new TextoLeilao($html);
        $titulo = $doc->texto('//h1[contains(@class,"lot-title")]');
        $estado = $doc->texto('//*[contains(concat(" ",normalize-space(@class)," ")," auction-status ")]');
        // Os parágrafos vêm colados: sem o espaço, "171,50m²Área construída" perde as medidas.
        $descricao = '';
        foreach ($doc->nos('//p[normalize-space(.)="Informações sobre o Lote"]/following::div[contains(concat(" ",normalize-space(@class)," ")," card ")][1]//text()') as $trecho) {
            $descricao .= ' '.$trecho->textContent;
        }
        $descricao = preg_replace('/\s+([:;,.])/u', '$1', TextoLeilao::limpar($descricao));
        $caminho = (string) parse_url($url, PHP_URL_PATH);
        if (! $titulo || ! $estado || ! $descricao || ! preg_match('~^/lote/(\d+)-[\w-]+$~', $caminho, $m)) {
            throw new RuntimeException('Ficha Frazão ausente.');
        }
        $codigo = $m[1];
        $url = self::BASE.$caminho;
        if (TextoLeilao::encerrado($estado) || $doc->texto('//*[@id="leilao-finalizado"]/@value') === 'true' || preg_match('/\bteste\b/iu', $titulo)) {
            return null;
        }

        // O bairro só aparece no título: "Casa no Bairro Vila Azul, São Paulo/SP" ou "Casa - Vila Azul - São Paulo/SP".
        $curto = preg_replace('~[\s,–-]*São Paulo(?:\s*[/–-]?\s*SP)?\s*$~iu', '', $titulo);
        if (! preg_match('/^.*(?:\s[–-]\s|\b(?:no|na|em)\s)(?:bairro |distrito de )?([^(]+)/iu', $curto, $m)) {
            throw new RuntimeException('Lote Frazão sem bairro.');
        }
        $endereco = TextoLeilao::endereco($doc->texto('//h2[contains(@class,"lot-subtitle")]'), trim($m[1]));
        if ($endereco === null) {
            return null;
        }
        if (! $endereco['complemento'] && TextoLeilao::tipo($titulo) === 'apartamento'
            && preg_match('/\b(?:apartamento|apto)\b\.?\s*(?:n[º°.]\s*)?(\d+[a-z]?)\b/iu', $descricao, $m)) {
            $endereco['complemento'] = 'apto '.$m[1];
        }

        $datas = $this->datas($doc, $descricao);
        if (! $datas) {
            return null;
        }
        $trilha = $doc->texto('//ol[contains(@class,"breadcrumb")]');
        $modalidade = match (true) {
            preg_match('/\bleilão judicial\b/iu', $trilha.' '.mb_substr($descricao, 0, 200)) === 1 => 'judicial',
            preg_match('/\b(?:extrajudicial|alienação fiduciária|banco|itaú|santander|bradesco)\b/iu', $trilha.' '.mb_substr($descricao, 0, 200)) === 1 => 'extrajudicial',
            default => null,
        };
        $avaliacao = null;
        $fotos = $doc->fotos('~^https://cdn\.frazaoleiloes\.com\.br/images/lot/\d+/\d+/500/\d+\.(?:jpe?g|png|webp)$~');
        // O selo de ocupação fica por último: quando ele contradiz o texto do lote, vale o texto.
        $texto = preg_replace('~Inscrição (?:na )?prefeitura(?: / Contribuinte)?\s*(?:\(IPTU\))?\s*:~iu', 'Contribuinte:', $descricao)
            .' '.$doc->texto('//i[contains(@class,"fa-male")]/..');

        return compact('codigo', 'url', 'modalidade', 'datas', 'avaliacao', 'fotos') + $endereco
            + TextoLeilao::fatos($titulo, $texto, $endereco['bairro']);
    }

    /** Com duas praças, só entra a que tem o valor escrito: o site mostra um lance inicial só, sem dizer de qual é. */
    private function datas(TextoLeilao $doc, string $descricao): array
    {
        $linhas = $doc->nos('//h4[contains(@class,"label-grey")][contains(.,"Leilão:")]');
        if (! $linhas->length) {
            throw new RuntimeException('Praças da Frazão ausentes.');
        }
        preg_match_all('/(\d)º leilão:(?:(?!\dº leilão:).){0,80}?Lance mínimo\s*[:–-]?\s*(R\$\s*[\d.]+,\d{2})/iu', $descricao, $m);
        $valores = array_combine($m[1], $m[2]);
        $datas = [];
        foreach ($linhas as $i => $linha) {
            $quando = TextoLeilao::limpar($linha->textContent);
            $ordem = preg_match('/^(\d)\s*[ºª°]/u', $quando, $m) ? (int) $m[1] : $i + 1;
            $valor = $linhas->length === 1 ? $doc->texto('//*[@id="minimum-increment"][contains(.,"Lance inicial")]') : ($valores[$ordem] ?? null);
            if ($valor !== null) {
                $datas[] = TextoLeilao::praca($ordem, $quando, $valor);
            }
        }

        return $datas;
    }
}
