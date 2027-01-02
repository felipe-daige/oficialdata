<?php

namespace App\Services\Leiloes;

use DateTimeImmutable;
use RuntimeException;

/** Portal que reúne leiloeiros credenciados. Publica os leilões unificados da Justiça do Trabalho de São Paulo. */
class LeiloesJudiciais implements FonteLeiloes
{
    private const BASE = 'https://www.leiloesjudiciais.com.br';

    private const FOTOS = 'https://s3-sa-east-1.amazonaws.com/906de634c48fb7d34136160b4c353ae4/public/fotos/imoveis/640x480/';

    private const TIPOS = ['apartamentos', 'casas', 'comerciais', 'terrenos-e-lotes', 'industriais', 'vagas-de-garagem', 'outros'];

    private const VIA = '(?:Rua|R\.|Avenida|Av\.?|Alameda|Al\.|Praça|Pça\.?|Travessa|Estrada|Rodovia|Largo|Viela|Passagem|Via)';

    public function chave(): string
    {
        return 'judiciais';
    }

    public function nome(): string
    {
        return 'Leilões Judiciais';
    }

    public function listar(NavegadorLeiloes $nav): array
    {
        // O robots fecha "?pagina=". A primeira página de cada tipo e a de cada leilão já achado cobrem quase tudo.
        $lotes = [];
        foreach (self::TIPOS as $tipo) {
            $lotes += $this->daCapital($nav->pagina(self::BASE.'/imoveis/'.$tipo.'/sp'));
        }
        foreach (array_slice(array_unique($lotes), 0, 30) as $leilao) {
            $lotes += $this->daCapital($nav->pagina(self::BASE.'/leilao/'.$leilao));
        }
        if (! $lotes) {
            throw new RuntimeException('Leilões Judiciais sem anúncios na capital.');
        }

        return array_map(fn ($lote, $leilao) => self::BASE."/lote/{$leilao}/{$lote}", array_keys($lotes), $lotes);
    }

    /** @return array<int, int> leilão de cada lote de imóvel da capital */
    private function daCapital(string $html): array
    {
        $lotes = [];
        $procurar = function ($no) use (&$procurar, &$lotes) {
            if (is_array($no)) {
                if (is_int($no['lote_id'] ?? null) && is_int($no['leilao_id'] ?? null) && $this->imovelDaCapital($no)) {
                    $lotes[$no['lote_id']] = $no['leilao_id'];
                }
                array_map($procurar, $no);
            }
        };
        $procurar($this->dados($html));

        return $lotes;
    }

    private function imovelDaCapital(array $lote): bool
    {
        return ($lote['nm_cidade'] ?? '') === 'São Paulo' && ($lote['nm_estado'] ?? '') === 'SP' && ($lote['nm_categoria'] ?? '') === 'Imóveis';
    }

    /** O site publica os dados em uma lista única, em que cada valor aponta para a posição de outro. */
    private function dados(string $html): array
    {
        $lista = json_decode((new TextoLeilao($html))->texto('//script[@id="__NUXT_DATA__"]'), true);
        if (! is_array($lista)) {
            throw new RuntimeException('Dados da Leilões Judiciais ausentes.');
        }
        $abrir = function ($posicao, int $nivel = 0) use (&$abrir, $lista) {
            $valor = is_int($posicao) && $nivel < 10 ? ($lista[$posicao] ?? null) : null;
            if (! is_array($valor)) {
                return $valor;
            }
            if (array_is_list($valor) && is_string($valor[0] ?? null)) {
                return count($valor) === 2 ? $abrir($valor[1], $nivel) : null;
            }

            return array_map(fn ($p) => $abrir($p, $nivel + 1), $valor);
        };

        return $abrir(0)['data'] ?? throw new RuntimeException('Dados da Leilões Judiciais ausentes.');
    }

    public function ler(string $html, string $url): ?array
    {
        if (! preg_match('~/lote/(\d+)/(\d+)$~', (string) parse_url($url, PHP_URL_PATH), $ids)) {
            throw new RuntimeException('Endereço de lote inválido.');
        }
        $dados = $this->dados($html);
        $leilao = $dados["dadosLeilao-{$ids[1]}"] ?? null;
        $lote = $dados["dadosLotes-{$ids[1]}-{$ids[2]}"]['lote'] ?? null;
        if (! is_array($leilao) || ! is_array($lote) || (string) ($lote['lote_id'] ?? '') !== $ids[2]) {
            throw new RuntimeException('Ficha da Leilões Judiciais ausente.');
        }
        $estado = ($leilao['nm_statusmontagem'] ?? '').' '.($lote['nm_statuslote'] ?? '').' '.($leilao['nm_statusleilao'] ?? '');
        if (! $this->imovelDaCapital($lote) || TextoLeilao::encerrado($estado) || preg_match('/venda direta/iu', $estado)) {
            return null;
        }

        $descricao = '';
        foreach ((new TextoLeilao('<div>'.($lote['nm_descricao'] ?: '-').'</div>'))->nos('//text()') as $trecho) {
            $descricao .= ' '.$trecho->textContent;
        }
        $descricao = TextoLeilao::limpar($descricao);
        $titulo = TextoLeilao::limpar((string) ($lote['nm_titulo_lote'] ?? ''));
        $endereco = $this->endereco($descricao, $titulo);

        $texto = preg_replace('~\b(?:INSCRIÇÃO FISCAL|Inscrição Imobiliária)\b~iu', 'Contribuinte', $descricao);
        // "Conj. 1.206" e "Conjunto nº 32" entram em Apartamentos no site.
        $tipo = preg_match('/\b(?:conj(?:unto)?|salas?|lojas?|escritórios?)\b/iu', $titulo) ? 'Sala' : (string) ($lote['nm_subcategoria'] ?? '');
        if (TextoLeilao::tipo($tipo) === 'outro') {
            $tipo = '';
        }
        if (preg_match('/^vagas?\b/iu', $tipo.(string) ($lote['nm_subcategoria'] ?? ''))) {
            // "Vaga nº 33 Ed. Casa de Inglaterra" é vaga: o nome do prédio não diz o que está à venda.
            $tipo = 'Vaga';
            $titulo = preg_replace('/\s*-?\s*\b(?:ed(?:if)?\.|edif[íi]cio|cond(?:\.|om[íi]nio)).*$/iu', '', $titulo);
        }
        $fatos = TextoLeilao::fatos(trim($tipo.' '.$titulo), $texto, $endereco['bairro']);

        // A descrição mistura área útil, comum e garagem. A do título é a que o site confere, e vem antes do terreno.
        if (in_array($fatos['tipo'], ['apartamento', 'comercial'], true) && preg_match('/^(?:(?!terreno).)*?\b(\d+(?:\.\d{3})*(?:,\d+)?)\s*m[²2]/iu', $titulo, $m)) {
            $area = (float) strtr($m[1], ['.' => '', ',' => '.']);
            if (abs($area - ($fatos['area_total'] ?? 0)) > 0.5) {
                $fatos['area_privativa'] = $area;
            }
        }

        // "50% Conjunto nº 34" e "Direitos - Casa": o título já diz o que está à venda.
        if (preg_match('/^(?:direitos\s*-\s*)?(?!100\s*%)\d+(?:,\d+)?\s*%/iu', $titulo) && ! in_array('parte_ideal', $fatos['alertas'], true)) {
            $fatos['alertas'][] = 'parte_ideal';
        }
        if (preg_match('/^(?:\d+(?:,\d+)?\s*%\s*-?\s*)?direitos\b/iu', $titulo) && ! in_array('direitos', $fatos['alertas'], true)) {
            $fatos['alertas'][] = 'direitos';
        }
        // Lote com várias unidades: a medida e o cadastro achados são de uma só.
        if (preg_match('/^(?:direitos\s*-\s*)?(?:\d+\s+)?(?:apartamentos|aptos|conjuntos|conjs|salas|lojas|casas|vagas|boxes|terrenos|lotes|im[óo]veis|unidades|pr[ée]dios)\b/iu', $titulo)) {
            $fatos = array_replace($fatos, ['area_privativa' => null, 'area_total' => null, 'contribuinte' => null]);
        }
        if ($fatos['tipo'] === 'vaga') {
            $endereco['complemento'] = null;
        }

        $fotos = [];
        foreach ($lote['fotos'] ?? [] as $foto) {
            if (preg_match('/^[\w-]+\.(?:webp|jpe?g|png)$/i', (string) ($foto['nm_path'] ?? ''))) {
                $fotos[] = self::FOTOS.$foto['nm_path'];
            }
        }

        return [
            'codigo' => $ids[2],
            'url' => self::BASE."/lote/{$ids[1]}/{$ids[2]}",
            'modalidade' => [1 => 'extrajudicial', 2 => 'judicial'][$leilao['tp_judicial_extrajudicial'] ?? 0] ?? null,
            'datas' => $this->datas($leilao, $lote),
            'avaliacao' => ($lote['vl_lanceminimo'] ?? 0) > 0 ? (float) $lote['vl_lanceminimo'] : null,
            'fotos' => array_slice($fotos, 0, 10),
        ] + $endereco + $fatos;
    }

    /** O site dá o lance da primeira praça e o da segunda. As seguintes ("Ciclo") não têm valor publicado e ficam fora. */
    private function datas(array $leilao, array $lote): array
    {
        $datas = [];
        $valores = [$lote['vl_lanceinicial'] ?? null, $lote['vl_lanceinicialsegundoleilao'] ?? null];
        foreach (array_slice($leilao['datas'] ?? [], 0, 2) as $i => $praca) {
            $quando = DateTimeImmutable::createFromFormat('!Y-m-d H:i:sP', ($praca['dt'] ?? '').':00');
            if (! $quando || ! ($valores[$i] > 0)) {
                break;
            }
            $datas[] = ['ordem' => $i + 1, 'data' => $quando->format(DATE_ATOM), 'valor' => (float) $valores[$i]];
        }
        if (! $datas) {
            throw new RuntimeException('Praças da Leilões Judiciais ausentes.');
        }

        return $datas;
    }

    private function endereco(string $descricao, string $titulo): array
    {
        $via = self::VIA;
        // O edital informa onde está o bem. Sem isso, vale a descrição da matrícula.
        $rotulado = preg_match("~(?:Local d[oa]s? (?:bens?|imóve(?:l|is))|Endereço)\s*:\s*({$via}\s.{3,200}?)[,\s-]*São Paulo\s*[/,-]\s*SP~iu", $descricao, $m);
        $trecho = $rotulado ? $m[1] : (preg_match("~\b({$via}\s+[A-ZÀ-Ú].{3,180})~u", $descricao, $m) ? $m[1] : null);
        // Nos lotes sem rótulo, o endereço também costuma fechar com "bairro, São Paulo/SP".
        $fechado = $rotulado;
        if (! $rotulado && $trecho !== null && preg_match('~^(.{5,170}?)[,\s-]*São Paulo\s*/\s*SP~iu', $trecho, $m) && ! preg_match('/subdistrito|confronta|medindo/iu', $m[1])) {
            [$trecho, $fechado] = [$m[1], true];
        }
        if ($trecho === null || ! preg_match("~^({$via}\s+[^,(–]+?)\s*(?:,|\(|–|\s-\s|(?=\bn[º°o.]|\bn[uú]mero)|(?=\s\d{1,5}\b(?!\s+de\b))|$)~iu", $trecho, $rua)) {
            throw new RuntimeException('Endereço não encontrado na descrição.');
        }
        $resto = mb_substr($trecho, mb_strlen($rua[0]));
        $numero = preg_match('~^[\s,]*(?:n[º°o.]{0,2}s?\s*|n[uú]meros?\s*)?(\d{1,3}(?:\.\d{3})|\d{1,5})(?![\d²º°]|\s*m[²2])~iu', $resto, $m) ? str_replace('.', '', $m[1]) : 's/n';
        $unidade = preg_match('~\b(apto|apartamento|conj(?:unto)?|cj|sala|loja)\b\.?\s*(?:n[º°o.]{0,2}\s*)?(\d{1,2}\.\d{3}|\d{1,4}[a-z]?)\b(?!,\d|\s*m[²2])~iu', $titulo.' '.($rotulado ? $resto : ''), $m)
            && ! preg_match('~\d\s+(?:e|a)\s+\d+~u', $titulo)
            ? ['a' => 'apto ', 'c' => 'conjunto ', 's' => 'sala ', 'l' => 'loja '][mb_strtolower($m[1][0])].str_replace('.', '', $m[2]) : null;

        $partes = $fechado ? array_map('trim', preg_split('~,|\s-\s~u', $resto)) : [];
        $bairro = end($partes) ?: null;
        $ruim = '~\d|^(?:apto|apartamento|bloco|casa|torre|lote|quadra|sala|loja|vaga|conj|s/n|n[º°]|esquina)|m²|vaga|\bedi?f?\.|edif|antig|esquina~iu';
        if ($bairro === null || preg_match($ruim, $bairro)) {
            $partes = array_slice(array_map('trim', explode(' - ', preg_replace('~[\s-]*São Paulo\s*/\s*SP.*$~iu', '', $titulo))), 1);
            $bairro = end($partes) ?: null;
        }
        if ($bairro === null || preg_match($ruim, $bairro)) {
            $bairro = preg_match('~subdistrito\s*[,–-]*\s*(?:d[aeo]\s+)?([A-ZÀ-Ú][\wÀ-ú]+(?:\s+[A-ZÀ-Ú][\wÀ-ú]+){0,3})~iu', $descricao, $m) ? $m[1] : null;
        }
        $bairro = preg_replace('~^(?:bairro|distrito)\s+(?:d[aeo]\s+)?~iu', '', (string) $bairro);
        if ($bairro === '') {
            throw new RuntimeException('Lote sem bairro.');
        }

        return ['logradouro' => $this->nomeProprio($rua[1]), 'numero' => $numero, 'complemento' => $unidade, 'bairro' => $this->nomeProprio($bairro)];
    }

    private function nomeProprio(string $nome): string
    {
        $nome = preg_replace_callback('/\b[A-ZÀ-Ú]{2,}\b/u', fn ($m) => preg_match('/^[IVX]+$/', $m[0]) ? $m[0] : mb_convert_case($m[0], MB_CASE_TITLE), TextoLeilao::limpar($nome));

        return preg_replace_callback('/(?<=\s)(?:D[aeo]s?|E)(?=\s)/u', fn ($m) => mb_strtolower($m[0]), $nome);
    }
}
