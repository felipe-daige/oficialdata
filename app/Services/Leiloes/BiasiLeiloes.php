<?php

namespace App\Services\Leiloes;

use RuntimeException;

class BiasiLeiloes implements FonteLeiloes
{
    private const BASE = 'https://www.biasileiloes.com.br';

    /** Leilão com muitos lotes mostra 48 por página. */
    private const PAGINAS = 80;

    public function chave(): string
    {
        return 'biasi';
    }

    public function nome(): string
    {
        return 'Biasi Leilões';
    }

    public function listar(NavegadorLeiloes $nav): array
    {
        $paginas = array_fill_keys($this->caminhos(new TextoLeilao($nav->pagina(self::BASE.'/')), '~^/leilao/\d+/[\w-]+$~'), true);
        if (! $paginas) {
            throw new RuntimeException('Biasi sem leilões na página inicial.');
        }

        $urls = [];
        $lotes = 0;
        for ($i = 0; $i < count($paginas); $i++) {
            $pagina = (string) array_keys($paginas)[$i];
            $doc = new TextoLeilao($nav->pagina(self::BASE.$pagina));
            $leilao = preg_quote(preg_replace('~/pagina/\d+$~', '', $pagina), '~');
            foreach ($this->caminhos($doc, '~^'.$leilao.'/pagina/\d+$~') as $outra) {
                if (count($paginas) < self::PAGINAS) {
                    $paginas[$outra] = true;
                }
            }
            foreach ($this->caminhos($doc, '~^/lotes/\d+/[\w-]+$~') as $lote) {
                $lotes++;
                // A cidade é sempre o fim do endereço. "estancia-de-sao-paulo-campo-limpo-paulista-sp" não é a capital.
                if (preg_match('~^/lotes/(\d+)/[\w-]*sao-paulo-?sp$~', $lote, $m)) {
                    $urls[$m[1]] = self::BASE.$lote;
                }
            }
        }
        if (! $lotes || ! $urls) {
            throw new RuntimeException('Biasi sem anúncios na capital.');
        }

        return array_values($urls);
    }

    /** @return list<string> */
    private function caminhos(TextoLeilao $doc, string $padrao): array
    {
        $achados = [];
        foreach ($doc->nos('//a/@href') as $href) {
            $caminho = $href->nodeValue;
            if (str_starts_with($caminho, self::BASE.'/')) {
                $caminho = substr($caminho, strlen(self::BASE));
            }
            $caminho = rtrim(preg_split('/[?#]/', $caminho, 2)[0], '/');
            if (preg_match($padrao, $caminho)) {
                $achados[$caminho] = true;
            }
        }

        return array_keys($achados);
    }

    public function ler(string $html, string $url): ?array
    {
        $doc = new TextoLeilao($html);
        $ficha = $this->ficha($doc);
        if ($ficha === null) {
            if (preg_match('/^Lote \S+ removido\b/iu', $doc->texto('//title'))) {
                return null;
            }
            throw new RuntimeException('Ficha Biasi ausente.');
        }

        $titulo = TextoLeilao::limpar((string) ($ficha['name'] ?? ''));
        $estado = $doc->texto('//*[contains(concat(" ",normalize-space(@class)," ")," big-label ")]');
        if (! $estado || ! $titulo || ! preg_match('~/lotes/(\d+)/[\w-]+$~', (string) parse_url($url, PHP_URL_PATH), $m)) {
            throw new RuntimeException('Identificação do lote Biasi inválida.');
        }
        if (TextoLeilao::encerrado($estado) || preg_match('/\bteste\b/iu', $titulo)) {
            return null;
        }
        $codigo = $m[1];
        $url = self::BASE.parse_url($url, PHP_URL_PATH);

        $local = $ficha['offers']['availableAtOrFrom'];
        $bairro = TextoLeilao::limpar((string) ($local['name'] ?? ''));
        $rua = TextoLeilao::limpar((string) ($local['address']['streetAddress'] ?? ''));
        if (! $bairro || ! $rua) {
            throw new RuntimeException('Endereço Biasi inválido.');
        }
        $endereco = TextoLeilao::endereco((str_contains($rua, ',') ? $rua : $rua.', s/n')
            .', '.($local['address']['addressLocality'] ?? '').', '.($local['address']['addressRegion'] ?? ''), $bairro);
        if ($endereco === null) {
            return null;
        }

        $descricao = $doc->texto('//h2[normalize-space(.)="Descrição do lote"]/..');
        if (! $descricao) {
            throw new RuntimeException('Lote Biasi sem descrição.');
        }
        if (! $endereco['complemento'] && TextoLeilao::tipo($titulo) === 'apartamento'
            && preg_match('/\b(?:apartamento|apto|unidade)\b\.?\)?\s*n[º°.]\s*(\d+[a-z]?)\b/iu', $descricao, $m)) {
            $endereco['complemento'] = 'apto '.$m[1];
        }

        $datas = $this->datas($doc, $ficha);
        $ocupacao = $doc->texto('//*[contains(concat(" ",normalize-space(@class)," ")," situacao-label ")]');
        $contexto = $titulo.' '.$doc->texto('//ol[contains(@class,"breadcrumb")]').' '.$descricao;
        $modalidade = match (true) {
            preg_match('/\b(?:9\.?514|alienação fiduciária|extrajudicial|banco|unibanco|santander|bradesco)\b/iu', $contexto) === 1 => 'extrajudicial',
            preg_match('/\b(?:leilão|praça|venda|alienação) judicial\b/iu', $contexto) === 1 => 'judicial',
            default => null,
        };
        $avaliacao = null;
        $fotos = array_slice(array_values(array_unique(array_filter((array) ($ficha['image'] ?? []), fn ($foto) => is_string($foto)
            && preg_match('~^https://cdn\.biasileiloes\.com\.br/images/lot/\d+/\d+/1000/\d+\.(?:jpe?g|png|webp)$~', $foto)))), 0, 10);

        return compact('codigo', 'url', 'modalidade', 'datas', 'avaliacao', 'fotos') + $endereco
            + TextoLeilao::fatos($titulo, $ocupacao.' '.$descricao, $bairro);
    }

    /** A ficha estruturada do lote. Nula quando a página não tem imóvel. */
    private function ficha(TextoLeilao $doc): ?array
    {
        foreach ($doc->nos('//script[@type="application/ld+json"]') as $script) {
            $dados = json_decode($script->textContent, true);
            foreach (is_array($dados) ? (array_is_list($dados) ? $dados : [$dados]) : [] as $item) {
                if (is_array($item['offers']['availableAtOrFrom'] ?? null)) {
                    return $item;
                }
            }
        }

        return null;
    }

    /** O dia e a hora vêm da página. O valor de cada praça vem da ficha; com data única, é o lance inicial. */
    private function datas(TextoLeilao $doc, array $ficha): array
    {
        preg_match_all('/(\d)ª praça:\s*(R\$\s*[\d.]+,\d{2})/u', (string) ($ficha['description'] ?? ''), $m);
        $valores = array_combine($m[1], $m[2]);
        $inicial = $doc->texto('//span[contains(normalize-space(.),"Lance Inicial - R$")]');
        $linhas = $doc->nos('//*[@id="DataLeilao"]/following::p[contains(concat(" ",normalize-space(@class)," ")," h4 ")][contains(.,"/20")]');
        $datas = [];
        foreach ($linhas as $linha) {
            $quando = TextoLeilao::limpar($linha->textContent);
            $ordem = preg_match('/^(\d)\s*[ºª°]/u', $quando, $m) ? (int) $m[1] : count($datas) + 1;
            $valor = $valores[$ordem] ?? ($linhas->length === 1 ? $inicial : null);
            // Praça sem valor anunciado não entra: o valor da outra seria invenção.
            if ($valor !== null) {
                $datas[] = TextoLeilao::praca($ordem, $quando, $valor);
            }
        }
        if (! $datas) {
            throw new RuntimeException('Praças da Biasi ausentes.');
        }

        return $datas;
    }
}
