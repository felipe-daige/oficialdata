<?php

namespace App\Services\Leiloes;

use RuntimeException;

class GrupoLance implements FonteLeiloes
{
    private const BASE = 'https://www.grupolance.com.br';

    public function chave(): string
    {
        return 'grupolance';
    }

    public function nome(): string
    {
        return 'Grupo Lance';
    }

    public function listar(NavegadorLeiloes $nav): array
    {
        $lista = '/imoveis/sp/sao-paulo';
        $fila = [self::BASE.$lista];
        $vistas = $urls = [];
        while ($fila && count($vistas) < 20) {
            $pagina = array_shift($fila);
            $vistas[$pagina] = true;
            $doc = new TextoLeilao($nav->pagina($pagina));
            foreach ($doc->nos('//a/@href') as $href) {
                $partes = parse_url(trim($href->nodeValue));
                if (($partes['host'] ?? 'www.grupolance.com.br') !== 'www.grupolance.com.br') {
                    continue;
                }
                $caminho = $partes['path'] ?? '';
                if (preg_match('~^/sp/sao-paulo/imoveis/[\w-]+/[\w-]+-(\d+)$~', $caminho, $m)) {
                    $urls[$m[1]] = self::BASE.$caminho;
                } elseif ($caminho === $lista && preg_match('/(?:^|&)(page=\d+)/', $partes['query'] ?? '', $m)) {
                    $proxima = self::BASE.$lista.'?'.$m[1];
                    if (! isset($vistas[$proxima]) && ! in_array($proxima, $fila, true)) {
                        $fila[] = $proxima;
                    }
                }
            }
        }
        if (! $urls) {
            throw new RuntimeException('Grupo Lance sem anúncios na capital.');
        }

        return array_values($urls);
    }

    public function ler(string $html, string $url): ?array
    {
        $doc = new TextoLeilao($html);
        $titulo = $doc->texto('//h1');
        $local = $doc->texto('//h2[normalize-space(.)="Localização"]/following-sibling::div[1]');
        $caminho = (string) parse_url($url, PHP_URL_PATH);
        if (! $titulo || ! $local || ! preg_match('~^/sp/sao-paulo/imoveis/[\w-]+/[\w-]+-(\d+)$~', $caminho, $m)) {
            throw new RuntimeException('Ficha Grupo Lance ausente.');
        }
        $codigo = $m[1];
        $quadros = $doc->nos('//div[contains(concat(" ",normalize-space(@class)," ")," product-instance ")]');
        // Lote encerrado perde o botão de lance e o aviso de abertura.
        $estado = $doc->texto('(//h1/preceding::*[not(*)][normalize-space(.)="Faça seu lance" or normalize-space(.)="Em breve"])[last()]');
        if (! $quadros->length || ! $estado) {
            return null;
        }
        // "Rua, número, bairro, São Paulo, SP", em que número e bairro podem faltar. O título também traz o bairro.
        $partes = array_map('trim', explode(',', preg_replace('~,\s*São Paulo\s*[,/-]\s*SP$~iu', '', $local, 1, $capital)));
        if (! $capital) {
            return null;
        }
        $noTitulo = preg_match('~,\s*([^,]+),\s*São Paulo\s*[/-]\s*SP\s*$~iu', $titulo, $m) ? trim($m[1]) : null;
        $bairro = count($partes) > 1 && ! preg_match('/^(?:\d|s\/n|ap(?:to|artamento)?\b|bloco|casa|sala|unidade)/iu', end($partes)) ? array_pop($partes) : $noTitulo;
        if (count($partes) === 1) {
            $partes[] = 's/n';
        }
        $endereco = TextoLeilao::endereco(implode(', ', $partes).', São Paulo, SP', $bairro ?? '');
        if (TextoLeilao::tipo($titulo) === 'outro' && str_contains($caminho, '/imoveis/casas/')) {
            $titulo = 'Casa: '.$titulo;
        }

        $datas = [];
        foreach ($quadros as $i => $quadro) {
            $texto = TextoLeilao::limpar($quadro->textContent);
            $ordem = preg_match('/Encerramento (\d)[ªº°]/iu', $texto, $m) ? (int) $m[1] : $i + 1;
            $datas[] = TextoLeilao::praca($ordem, $texto, $texto);
        }

        $descricao = '';
        foreach ($doc->nos('//h2[normalize-space(.)="Descrição do lote"]/following::text()[following::h2[normalize-space(.)="Localização"]]') as $trecho) {
            $descricao .= ' '.$trecho->textContent;
        }
        $descricao = preg_replace('/\s+([:;,.])/u', '$1', TextoLeilao::limpar($descricao));
        if (! $endereco['complemento'] && TextoLeilao::tipo($titulo) === 'apartamento'
            && preg_match('/\b(?:apto|apartamento)\b\.?\s*(?:sob o )?(?:n[º°.]\s*)?(\d+[a-z]?)\b/iu', $descricao, $m)) {
            $endereco['complemento'] = 'apto '.$m[1];
        }
        $modalidade = mb_strtolower($doc->texto('(//h1/preceding::*[not(*)][normalize-space(.)="Judicial" or normalize-space(.)="Extrajudicial"])[last()]')) ?: null;
        $avaliacao = TextoLeilao::valor($doc->texto('//div[contains(@class,"product-detail")][contains(.,"Valor de avaliação")]/span[1]'));
        preg_match_all('~https://cdn\.grupolance\.com\.br/batches/\w+/'.$codigo.'/[0-9a-f]{32}\.(?:jpe?g|png|webp)~', $html, $m);
        $fotos = array_slice(array_values(array_unique($m[0])), 0, 10);
        $url = self::BASE.$caminho;

        return compact('codigo', 'url', 'modalidade', 'datas', 'avaliacao', 'fotos') + $endereco
            + TextoLeilao::fatos($titulo, $descricao, $endereco['bairro']);
    }
}
