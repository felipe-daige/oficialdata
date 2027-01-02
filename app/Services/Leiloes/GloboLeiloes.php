<?php

namespace App\Services\Leiloes;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** Leiloeira oficial de editais da Caixa: a maior parte dos lotes da capital é dela. */
class GloboLeiloes implements FonteLeiloes
{
    private const BASE = 'https://globoleiloes.com.br';

    private const FOTOS = 'https://d1etsb4iun2r36.cloudfront.net/auctions/lots/images/thumb_';

    public function chave(): string
    {
        return 'globo';
    }

    public function nome(): string
    {
        return 'Globo Leilões';
    }

    public function listar(NavegadorLeiloes $nav): array
    {
        preg_match_all('~<loc>\s*('.preg_quote(self::BASE, '~').'/sitemap-lots-\d+\.xml)\s*</loc>~', $nav->pagina(self::BASE.'/sitemap.xml'), $mapas);
        $urls = [];
        foreach (array_slice(array_unique($mapas[1]), 0, 20) as $mapa) {
            preg_match_all('~<loc>\s*('.preg_quote(self::BASE, '~').'/leiloes/[\w-]*-sp-sao-paulo-[\w-]+/(\d+))\s*</loc>~', $nav->pagina($mapa), $lotes, PREG_SET_ORDER);
            foreach ($lotes as [, $url, $codigo]) {
                $urls[$codigo] = $url;
            }
        }
        if (! $urls) {
            throw new RuntimeException('Globo sem anúncios na capital.');
        }

        return array_values($urls);
    }

    public function ler(string $html, string $url): ?array
    {
        $pagina = json_decode((new TextoLeilao($html))->texto('//*[@data-page]/@data-page'), true);
        $lote = $pagina['props']['lot'] ?? null;
        $caminho = (string) parse_url($url, PHP_URL_PATH);
        if (! is_array($lote) || ! preg_match('~^/leiloes/[\w-]+/(\d+)$~', $caminho, $m) || (string) ($lote['id'] ?? '') !== $m[1]) {
            throw new RuntimeException('Ficha Globo ausente.');
        }
        // 0 aguarda a abertura, 1 recebe lances e 2 está publicado para abrir. Qualquer outro já acabou.
        if (! in_array($lote['status'] ?? null, [0, 1, 2], true) || ! in_array($lote['auction']['status'] ?? null, [0, 1, 2], true)
            || ($lote['uf'] ?? '') !== 'SP' || ($lote['city'] ?? '') !== 'São Paulo' || ($lote['subcategory']['type'] ?? '') !== 'Imóveis') {
            return null;
        }
        $bairro = TextoLeilao::limpar((string) ($lote['neighborhood'] ?? ''));
        $logradouro = TextoLeilao::limpar((string) ($lote['street'] ?? ''));
        if ($bairro === '' || $logradouro === '') {
            throw new RuntimeException('Lote Globo sem endereço.');
        }

        $utc = new DateTimeZone('UTC');
        $datas = [];
        foreach ($lote['values'] ?? [] as $i => $praca) {
            // Cada praça vale até o fim dela. O site publica em UTC.
            $fim = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', substr((string) ($praca['end'] ?? ''), 0, 19), $utc);
            $valor = TextoLeilao::valor('R$ '.($praca['price'] ?? ''));
            if (! $fim || ! $valor) {
                throw new RuntimeException('Praça da Globo sem data ou lance.');
            }
            $datas[] = ['ordem' => $i + 1, 'data' => $fim->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format(DATE_ATOM), 'valor' => $valor];
        }
        if (! $datas) {
            return null;
        }

        $descricao = '';
        foreach ((new TextoLeilao('<div>'.($lote['description'] ?: '-').'</div>'))->nos('//text()') as $trecho) {
            $descricao .= ' '.$trecho->textContent;
        }
        // O relatório do bairro que vem depois fala da região, não do imóvel.
        $descricao = TextoLeilao::limpar(preg_split('/RELATÓRIO D[AE] REGIÃO/iu', $descricao)[0]);
        $descricao = preg_replace('~Inscrição (?:imobiliária|cadastral)\s*(?:\(IPTU\))?\s*(?:n[º°])?\s*:?~iu', 'Contribuinte:', $descricao);
        // Com dez dígitos falta um zero ou o dígito final: não dá para saber qual.
        $descricao = preg_replace('~(Contribuinte: )\d{10}\b~u', '$1', $descricao);

        $detalhe = TextoLeilao::limpar((string) ($lote['complement'] ?? ''));
        $complemento = preg_match('/\b(?:apto|apartamento)\b\.?\s*(?:n[º°.]\s*)?0*(\d+[a-z]?)\b/iu', $detalhe, $m) ? 'apto '.$m[1] : null;
        // A Caixa marca a habitação popular no complemento: "Torre 1 HIS2", "Bloco 03 HMP".
        $popular = preg_match('/\b(?:HIS|HMP)/u', $detalhe) ? ' Imóvel classificado como HIS.' : '';
        $tipo = (string) ($lote['subcategory']['name'] ?? '');
        $fatos = TextoLeilao::fatos($tipo.' '.($lote['sizes'] ?? ''), $descricao.$popular, $bairro);
        $cep = preg_replace('/\D/', '', (string) ($lote['zip_code'] ?? ''));

        $fotos = [];
        foreach ($lote['images'] ?? [] as $foto) {
            if (preg_match('/^[\w.-]+\.(?:webp|jpe?g|png)$/', (string) ($foto['name'] ?? ''))) {
                $fotos[] = self::FOTOS.$foto['name'];
            }
        }

        return [
            'codigo' => (string) $lote['id'],
            'url' => self::BASE.$caminho,
            'modalidade' => match ($lote['auction']['type']['slug'] ?? null) {
                'judicial' => 'judicial', 'extrajudicial' => 'extrajudicial', default => null,
            },
            'datas' => $datas,
            'avaliacao' => TextoLeilao::valor('R$ '.($lote['avaliation'] ?? '')),
            'fotos' => array_slice($fotos, 0, 10),
            'logradouro' => $logradouro,
            'numero' => filled($lote['number'] ?? null) ? (string) $lote['number'] : null,
            'complemento' => $complemento,
            'bairro' => $bairro,
            'cep' => strlen($cep) === 8 ? $cep : null,
        ] + $fatos;
    }
}
