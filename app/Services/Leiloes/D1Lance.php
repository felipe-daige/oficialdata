<?php

namespace App\Services\Leiloes;

use RuntimeException;

class D1Lance implements FonteLeiloes
{
    private const BASE = 'https://d1lance.com.br';

    public function chave(): string
    {
        return 'dlance';
    }

    public function nome(): string
    {
        return 'D1 Lance';
    }

    public function listar(NavegadorLeiloes $nav): array
    {
        $base = preg_quote(self::BASE, '~');
        preg_match_all("~<loc>\s*({$base}/lote/[\w-]+-sao-paulo-?sp/(\d+))/?\s*</loc>~", $nav->pagina(self::BASE.'/sitemap.xml'), $lotes, PREG_SET_ORDER);
        $urls = [];
        foreach ($lotes as [, $url, $codigo]) {
            $urls[$codigo] = $url;
        }
        if (! $urls) {
            throw new RuntimeException('D1 Lance sem anúncios na capital.');
        }

        return array_values($urls);
    }

    public function ler(string $html, string $url): ?array
    {
        $doc = new TextoLeilao($html);
        $titulo = $doc->texto('//*[@id="titulo_do_lote"]');
        $estado = $doc->texto('//@data-statuslote');
        $caminho = (string) parse_url($url, PHP_URL_PATH);
        if (! $titulo || ! preg_match('~^/lote/[\w-]+/(\d+)$~', $caminho, $m)) {
            throw new RuntimeException('Ficha D1 Lance ausente.');
        }
        $codigo = $m[1];
        // O portal também vende carros, móveis e cotas. A venda direta recebe proposta e não tem leilão.
        $tipo = preg_replace('~\s+em São Paulo/SP$~iu', '', $titulo);
        if (! in_array($estado, ['AGUARDANDO_INICIO', 'INICIADO'], true) || $tipo === $titulo
            || (TextoLeilao::tipo($tipo) === 'outro' && ! preg_match('/\b(?:imóvel|imóveis|prédio|residencial|área|chácara|sítio)\b/iu', $tipo))
            || $doc->nos('//*[not(*) and normalize-space(.)="VENDA DIRETA"]')->length
            || ! $doc->nos('//strong[normalize-space(.)="1º Leilão" or normalize-space(.)="Leilão Único"]')->length) {
            return null;
        }

        $local = preg_replace('~\s*\([^)]*\)~u', '', $doc->texto('//*[@id="titulo_do_lote"]/following-sibling::span[1]'));
        $endereco = TextoLeilao::endereco($local.', São Paulo, SP');

        $datas = [];
        foreach ($doc->nos('//strong[normalize-space(.)="1º Leilão" or normalize-space(.)="2º Leilão" or normalize-space(.)="Leilão Único"]') as $rotulo) {
            $ordem = str_starts_with(TextoLeilao::limpar($rotulo->textContent), '2') ? 2 : 1;
            // A página repete o quadro para celular e computador.
            if (isset($datas[$ordem])) {
                continue;
            }
            $quadro = TextoLeilao::limpar($doc->nos('../..', $rotulo)->item(0)?->textContent ?? '');
            preg_match_all('~\d{2}/\d{2}/\d{4}\s+\d{1,2}h\d{2}~', $quadro, $quando);
            // Início e fim de cada praça: vale até o fim.
            $datas[$ordem] = TextoLeilao::praca($ordem, end($quando[0]) ?: '', $quadro);
        }

        $descricao = '';
        foreach ($doc->nos('(//*[contains(@class,"conteudo-editor")])[1]//text()') as $trecho) {
            $descricao .= ' '.$trecho->textContent;
        }
        if (trim($descricao) === '') {
            throw new RuntimeException('Descrição D1 Lance ausente.');
        }
        $descricao = preg_replace('/\s+([:;,.])/u', '$1', TextoLeilao::limpar($descricao));
        // "Você compra: Direitos" é o resumo do portal para o que está à venda.
        $compra = preg_match('/Você compra:\s*(.{3,80}?)\s*(?:Endereço|Localização|Ocupação):/iu', $descricao, $m) ? $m[1] : '';
        if (preg_match('/^(?:os )?direitos/iu', $compra)) {
            $descricao .= ' Venda dos direitos aquisitivos.';
        }
        if (! $endereco['complemento'] && preg_match('/\b(?:apto|apartamento)\b\.?\s*(?:n[º°.]\s*)?(\d+[a-z]?)\b/iu', $descricao, $m) && TextoLeilao::tipo($tipo) === 'apartamento') {
            $endereco['complemento'] = 'apto '.$m[1];
        }
        $modalidade = match (true) {
            $doc->nos('//*[not(*) and normalize-space(.)="EXTRAJUDICIAL"]')->length > 0 => 'extrajudicial',
            $doc->nos('//*[not(*) and normalize-space(.)="JUDICIAL"]')->length > 0 => 'judicial',
            default => null,
        };
        $avaliacao = preg_match('/Avaliação:\s*(R\$\s*[\d.]+,\d{2})/u', $descricao, $m) ? TextoLeilao::valor($m[1]) : null;
        $datas = array_values($datas);
        // A página usa a foto de 1.600 px. A de 960 basta e pesa bem menos.
        $fotos = str_replace('/w1600/', '/w960/', $doc->fotos('~^https://midia\.d1lance\.com\.br/public/imgs/lotes/imagens/(?:otimizadas/)?w1600/\w+\.(?:webp|jpe?g|png|_j_p_g)\.webp$~'));
        $url = self::BASE.$caminho;

        return compact('codigo', 'url', 'modalidade', 'datas', 'avaliacao', 'fotos') + $endereco
            + TextoLeilao::fatos($tipo, str_replace('Contribuinte/INCRA:', 'Contribuinte:', $descricao), $endereco['bairro'], $compra);
    }
}
