<?php

namespace App\Services\Leiloes;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** A página do lote é montada no navegador com o JSON público do próprio site. É ele que se lê aqui. */
class WebLeiloes implements FonteLeiloes
{
    private const BASE = 'https://www.webleiloes.com.br';

    public function chave(): string
    {
        return 'web';
    }

    public function nome(): string
    {
        return 'WebLeilões';
    }

    public function listar(NavegadorLeiloes $nav): array
    {
        preg_match_all('~<loc>\s*'.preg_quote(self::BASE, '~').'/lote/[\w-]+-sao-paulo-sp-(\d+)/?\s*</loc>~', $nav->pagina(self::BASE.'/sitemap.xml'), $m);
        if (! $m[1]) {
            throw new RuntimeException('WebLeilões sem anúncios na capital.');
        }

        return array_map(fn ($id) => self::BASE.'/api/core/publico/lotes/'.$id, array_values(array_unique($m[1])));
    }

    public function ler(string $html, string $url): ?array
    {
        $lote = json_decode($html, true);
        if (! is_array($lote) || ! preg_match('~/lotes/(\d+)$~', $url, $m) || (string) ($lote['id'] ?? '') !== $m[1]) {
            throw new RuntimeException('Ficha WebLeilões ausente.');
        }
        // 0 aguarda a abertura e 1 recebe lances. Venda direta não tem leilão.
        if (! in_array($lote['status'] ?? null, [0, 1], true) || ($lote['vendaDireta'] ?? false) || ($lote['categoria'] ?? '') !== 'imoveis'
            || ($lote['uf'] ?? '') !== 'SP' || ($lote['cidade'] ?? '') !== 'São Paulo') {
            return null;
        }

        $partes = array_map('trim', explode('·', (string) ($lote['endereco'] ?? '')));
        $bairro = TextoLeilao::limpar((string) ($lote['bairro'] ?? '')) ?: ($partes[1] ?? '');
        $bairro = trim(preg_replace('~\s*\([^)]*\)~u', '', $bairro));
        // "Rua Azul, 46", "Rua Azul · 46" ou só a rua, quando o terreno não tem número.
        $local = str_contains($partes[0], ',') ? $partes[0] : $partes[0].', '.(preg_match('/^\d+[a-z]?$/i', $partes[1] ?? '') ? $partes[1] : 's/n');
        $endereco = TextoLeilao::endereco($local.', São Paulo, SP', $bairro);
        $titulo = TextoLeilao::limpar((string) ($lote['titulo'] ?? ''));
        if (TextoLeilao::tipo($titulo) === 'outro') {
            if (! preg_match('/\b(?:imóvel|imóveis|prédio|área|gleba)\b/iu', $titulo)) {
                return null;
            }
            $titulo = (($lote['subcategoria'] ?? '') === 'casas' ? 'Casa: ' : '').$titulo;
        }
        $descricao = TextoLeilao::limpar(strip_tags(str_replace('<', ' <', (string) ($lote['descricao'] ?? ''))));
        if (! $endereco['complemento'] && TextoLeilao::tipo($titulo) === 'apartamento'
            && preg_match('/\b(?:apto|apartamento)\b\.?\s*(?:sob o )?(?:n[º°.]\s*)?(\d+[a-z]?)\b/iu', $descricao, $m)) {
            $endereco['complemento'] = 'apto '.$m[1];
        }

        $datas = [];
        foreach ($lote['pracas'] ?? [] as $praca) {
            // Cada praça vale até o fim dela. O site publica em UTC.
            $fim = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', substr((string) ($praca['termino'] ?? ''), 0, 19), new DateTimeZone('UTC'));
            $valor = (float) ($praca['valor'] ?? 0);
            if (! $fim || $valor <= 0) {
                throw new RuntimeException('Praça da WebLeilões sem data ou lance.');
            }
            $datas[] = ['ordem' => (int) $praca['numero'], 'data' => $fim->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format(DATE_ATOM), 'valor' => $valor];
        }
        if (! $datas) {
            return null;
        }
        $fotos = [];
        foreach ($lote['fotos'] ?? [] as $foto) {
            if (preg_match('~^/api/core/publico/fotos/\d+$~', (string) ($foto['full'] ?? ''))) {
                $fotos[] = self::BASE.$foto['full'];
            }
        }
        $fatos = TextoLeilao::fatos($titulo, $descricao, $endereco['bairro']);
        $fatos['ocupacao'] = match ($lote['ocupado'] ?? null) {
            true => 'ocupado', false => 'desocupado', default => $fatos['ocupacao'],
        };
        // Há vaga descrita com "9.900m²" no lugar de 9,900. O campo do site traz a medida certa.
        if ($fatos['tipo'] === 'vaga' && ($lote['areaUtil'] ?? 0) > 0) {
            $fatos['area_privativa'] = (float) $lote['areaUtil'];
        }
        $cep = preg_match('/\b(\d{5})-?(\d{3})$/', (string) ($lote['endereco'] ?? ''), $m) ? $m[1].$m[2] : $fatos['cep'];

        return [
            'codigo' => (string) $lote['id'],
            'url' => self::BASE.'/lote/'.preg_replace('/[^\w-]/', '', (string) ($lote['slug'] ?? 'lote')).'-'.$lote['id'].'/',
            'modalidade' => match ($lote['leilao']['judicial'] ?? null) {
                true => 'judicial', false => 'extrajudicial', default => null,
            },
            'datas' => $datas,
            'avaliacao' => (float) ($lote['valorAvaliacao'] ?? 0) ?: null,
            'fotos' => array_slice($fotos, 0, 10),
            'cep' => $cep,
        ] + $endereco + $fatos;
    }
}
