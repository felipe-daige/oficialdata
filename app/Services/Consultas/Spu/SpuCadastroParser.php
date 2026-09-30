<?php

namespace App\Services\Consultas\Spu;

/**
 * Lê as telas do cadastro de imóveis da União no ASP legado do SPUnet
 * (`atendimentovirtual2.spu.planejamento.gov.br/Cadastro/`). Contrato medido em
 * `docs/plataforma/rpa/spu-dados-imoveis.md`.
 *
 * 🔴 **A origem é mojibake na fonte, não no transporte.** O HTML é ISO-8859-1, mas parte dos
 * acentos já sai do servidor como os três bytes do caractere de substituição (`EF BF BD`) — no
 * rótulo ("Situa��o") e no dado ("IM�VEL"). Não há o que desfazer: `decodificar()` troca cada
 * sequência por `?` antes de converter para UTF-8, e os rótulos são casados por `chave()`, que
 * descarta tudo o que não é letra ASCII. Assim "Situação" e "Situa??o" dão a mesma chave, e a
 * leitura não quebra no dia em que o SPU consertar a página.
 */
class SpuCadastroParser
{
    /** Bytes da página → UTF-8, com o caractere de substituição da origem virando `?`. */
    public function decodificar(string $bytes): string
    {
        $bytes = str_replace("\xEF\xBF\xBD", '?', $bytes);

        return mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * Relação de imóveis de um responsável (`Cad_ListaCNPJ.asp` / `Cad_ListaCPF.asp`).
     *
     * `null` = página NÃO reconhecida (layout novo, erro do servidor): nunca vira "nada consta".
     *
     * @return array{total: int, imoveis: list<array{rip: string, rip_digitos: string, endereco: string}>}|null
     */
    public function lista(string $html): ?array
    {
        $imoveis = [];

        preg_match_all(
            '#Cad_DadosBasicos\.asp\?[^"\']*?RIP=(\d{11})[^>]*>\s*([^<]+?)\s*</a>\s*</td>\s*<td[^>]*>(.*?)</td>#is',
            $html,
            $linhas,
            PREG_SET_ORDER,
        );

        foreach ($linhas as [, $digitos, $rip, $endereco]) {
            $imoveis[] = [
                'rip' => $this->texto($rip),
                'rip_digitos' => $digitos,
                'endereco' => $this->texto($endereco),
            ];
        }

        $total = preg_match('#Rela\S{0,8}o\s+com\s+(\d+)\s+im#i', $html, $m) === 1 ? (int) $m[1] : null;

        if ($total === null && $imoveis === []) {
            return null;
        }

        return ['total' => $total ?? count($imoveis), 'imoveis' => $imoveis];
    }

    /**
     * Ficha de um imóvel (`Cad_DadosBasicos.asp`) no formato do `data[0]` da revenda
     * (`sefaz/spu/dados-imoveis`), que é o que `SpuDadosImoveisFonte::mapearSucesso()` lê.
     *
     * A tela tem dois tipos de linha: RÓTULO | VALOR, e SEÇÃO (título em itálico) seguida de linhas
     * de uma célula só. `null` = não reconhecida (sem RIP na ficha).
     *
     * @return array<string, mixed>|null
     */
    public function ficha(string $html): ?array
    {
        $html = preg_replace('#<!--.*?-->#s', '', $html) ?? $html;

        $campos = [];
        $secoes = [];
        $secao = null;

        preg_match_all('#<tr[^>]*>(.*?)</tr>#is', $html, $trs);

        foreach ($trs[1] as $tr) {
            preg_match_all('#<td[^>]*>(.*?)</td>#is', $tr, $tds);
            $celulas = $tds[1];
            if ($celulas === []) {
                continue;
            }

            // Título de seção: itálico na primeira célula. O texto pode trazer o conteúdo junto
            // ("Endereço Adotado pela Comunidade (Informal) Igual ao Endereço Oficial...").
            if (preg_match('#<i>#i', $celulas[0]) === 1) {
                $titulo = $this->texto($celulas[0]);
                $secao = $this->chave($titulo);
                $secoes[$secao] = ['titulo' => $titulo, 'linhas' => []];

                continue;
            }

            $textos = array_map(fn ($c) => $this->texto($c), $celulas);
            $preenchidas = array_values(array_filter($textos, fn ($t) => $t !== ''));

            if (count($celulas) >= 2 && $textos[0] !== '' && ($textos[1] ?? '') !== '') {
                $campos[$this->chave($textos[0])] = $textos[1];

                continue;
            }

            if (count($preenchidas) === 1 && $secao !== null) {
                $secoes[$secao]['linhas'][] = $preenchidas[0];
            }
        }

        $rip = $campos['rip do imvel'] ?? null;
        if ($rip === null) {
            return null;
        }

        $areaTotal = $this->valor($campos['rea terreno total'] ?? null);
        $areaUniao = $this->valor($campos['rea terreno unio'] ?? null);
        $fracao = $this->valor($campos['frao do terreno'] ?? null);

        $comunidade = $this->secao($secoes, 'endereo adotado pela comunidade');

        return array_filter([
            'grpu_responsavel' => $this->valor($campos['grpu responsvel'] ?? null),
            'rip_imovel' => $rip,
            'situacao' => $this->valor($campos['situao'] ?? null),
            'conceituacao' => $this->valor($campos['conceituao'] ?? null),
            'numero_processo' => $this->valor($campos['nmero do processo'] ?? null),
            'tipo_terreno' => $this->valor($campos['tipo terreno'] ?? null),
            'quantidade_fotos_terreno' => $this->valor($campos['qtde fotos do terreno'] ?? null),
            'numero_cartografia_spu' => $this->valor($campos['nmero cartografia spu'] ?? null),
            'numero_coordenadas_utm' => $this->valor($campos['nmero coordenadas utm'] ?? null),
            'natureza_terreno' => $this->valor($campos['natureza do terreno'] ?? null),
            'fracao_terreno' => $fracao,
            'normalizado_fracao_terreno' => $this->numero($fracao),
            'area_terreno_total' => $areaTotal,
            'normalizado_area_terreno_total' => $this->numero($areaTotal),
            'area_terreno_uniao' => $areaUniao,
            'normalizado_area_terreno_uniao' => $this->numero($areaUniao),
            'denominacao_area' => $this->valor($campos['denominao da rea'] ?? null),
            'tipo_ocupacao' => $this->valor($campos['tipo de ocupao'] ?? null),
            'situacao_area' => array_map(
                fn (string $linha) => ['nome' => '', 'situacao' => $linha],
                $this->secao($secoes, 'situao da rea')['linhas'] ?? [],
            ),
            'endereco_prefeitura' => $this->juntar($this->secao($secoes, 'endereo oficial prefeitura')['linhas'] ?? []),
            // "Igual ao Endereço Oficial da Prefeitura" vem no PRÓPRIO título da seção — não é
            // endereço, é a ausência de um endereço informal distinto.
            'endereco_comunidade' => $comunidade === null || preg_match('#igual ao ender#i', $comunidade['titulo']) === 1
                ? null
                : $this->juntar($comunidade['linhas']),
            'testadas' => array_map(fn (string $linha) => $this->testada($linha), $this->secao($secoes, 'testadas')['linhas'] ?? []),
            'cpf_cnpj_responsavel' => $this->valor($campos['cpf cnpj'] ?? null),
            'nome_responsavel' => $this->valor($campos['nome'] ?? null),
        ], fn ($v) => $v !== null && $v !== []);
    }

    /** Carimbo "obtidas do Cadastro de Imóveis da SPU em 30/09/2026 14:13" — a hora da leitura. */
    public function carimbo(string $html): ?string
    {
        return preg_match('#em\s+(\d{2}/\d{2}/\d{4})(?:&nbsp;|\s)+(\d{2}:\d{2})#i', $html, $m) === 1
            ? "{$m[1]} {$m[2]}"
            : null;
    }

    /** Rótulo → chave estável: minúsculo, só letras/dígitos ASCII e espaço simples. */
    public function chave(string $rotulo): string
    {
        $chave = strtolower(preg_replace('/[^A-Za-z0-9 ]/', '', $rotulo) ?? '');

        return trim(preg_replace('/\s+/', ' ', $chave) ?? '');
    }

    /** @param  array<string, array{titulo: string, linhas: list<string>}>  $secoes */
    private function secao(array $secoes, string $prefixo): ?array
    {
        foreach ($secoes as $chave => $secao) {
            if (str_starts_with($chave, $prefixo)) {
                return $secao;
            }
        }

        return null;
    }

    /** "Logradouro: 009033 - ITAQUI BACANGA - Trecho : 00 - TODA GLEBA" → {logradouro, trecho}. */
    private function testada(string $linha): array
    {
        if (preg_match('#^Logradouro\s*:\s*(.*?)\s*-\s*Trecho\s*:\s*(.*)$#i', $linha, $m) === 1) {
            return ['logradouro' => trim($m[1]), 'trecho' => trim($m[2])];
        }

        return ['logradouro' => $linha, 'trecho' => ''];
    }

    /** `"Não informado"` da origem é ausência de dado, não dado. */
    private function valor(?string $texto): ?string
    {
        $texto = trim((string) $texto);

        return $texto === '' || preg_match('#^n.{1,2}o informado$#i', $texto) === 1 ? null : $texto;
    }

    /** "64.802,58 m?" → 64802.58 · "1,0000000" → 1.0. */
    private function numero(?string $texto): ?float
    {
        if ($texto === null || preg_match('#(\d+(?:\.\d{3})*(?:,\d+)?)#', $texto, $m) !== 1) {
            return null;
        }

        return (float) str_replace(['.', ','], ['', '.'], $m[1]);
    }

    /** @param  list<string>  $linhas */
    private function juntar(array $linhas): ?string
    {
        $linhas = array_values(array_filter(array_map('trim', $linhas), fn ($l) => $l !== ''));

        return $linhas === [] ? null : implode(', ', $linhas);
    }

    private function texto(string $html): string
    {
        $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = str_replace("\u{00A0}", ' ', $texto);

        return trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
    }
}
