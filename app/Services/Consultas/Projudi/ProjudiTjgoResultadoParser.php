<?php

namespace App\Services\Consultas\Projudi;

/**
 * Lê a RELAÇÃO da consulta pública do Projudi (TJGO) — "Pública processual"
 * (`BuscaProcesso?TipoConsultaProcesso=24`) — e devolve `data[0].processos[]`.
 *
 * ## Por que é OUTRO parser, e não o do TJPR
 *
 * O TJGO roda Projudi "de fábrica", não o fork SCMPP do TJPR: markup diferente (`<div
 * class='coluna15'><b>RÓTULO</b></div><div class='coluna80'>NOME</div>` em vez de
 * `<font>RÓTULO:</font><ul><li>`), sem coluna de classe/assunto, distribuição em `d/m/Y H:i:s`
 * (não ISO) e paginação por lista de links `buscaPublica(N)`, não por texto declarado.
 *
 * 🔴 **A busca é ÚNICA para 1º e 2º grau** — o link da vitrine diz "Consultar Processos de 1º e
 * 2º grau" (`TipoConsultaProcesso=24`) e a linha não carrega nenhum marcador de instância. Por
 * isso `processos()` NUNCA escreve a chave `grau`: inventar um valor seria afirmar o que a origem
 * não declarou. Pela mesma razão não há `classe`/`assunto` — a relação não traz essas colunas;
 * elas moram na ficha, lida por `ficha()` (atrás de `Id_Processo`, POST na mesma sessão).
 *
 * Medido em 2026-09-22, alvo `00000000000191` (Banco do Brasil): 15 processos na página 1 de
 * 1.945. Ver docs/provedores/tjgo/projudi-smokes.md.
 */
class ProjudiTjgoResultadoParser
{
    /**
     * @return array{processos: list<array<string, mixed>>, tem_mais_paginas: bool, total_paginas: int, nada_consta: bool}
     */
    public function processos(string $html, string $baseUrl): array
    {
        $html = str_replace("\r", '', $html);

        if (stripos($html, "mensagemErro = 'Nenhum Processo foi localizado") !== false) {
            return ['processos' => [], 'tem_mais_paginas' => false, 'total_paginas' => 1, 'nada_consta' => true];
        }

        if (! preg_match('#<tbody id="tabListaProcesso">(.*?)</tbody>#si', $html, $mBody)) {
            return ['processos' => [], 'tem_mais_paginas' => false, 'total_paginas' => 1, 'nada_consta' => false];
        }

        $processos = [];
        $blocos = preg_split('#(?=<tr class="TabelaLinha)#i', $mBody[1]);

        foreach ($blocos as $bloco) {
            if (! preg_match('#<td\s*>\s*(\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}|\d{1,7}-\d{1,2})(?:\s*<font\b[^>]*>\s*\(ARQUIVADO\)\s*</font>)?\s*</td>#i', $bloco, $mNum)) {
                continue;
            }

            $registro = ['processo' => $mNum[1]];

            // A chave da FICHA (`POST` com `Id_Processo`, na mesma sessão) — ver `ficha()`.
            if (preg_match("#AlterarValue\('Id_Processo','(\d+)'\)#", $bloco, $mId)) {
                $registro['id_processo'] = $mId[1];
                if (preg_match('/<tr\s+id="segredojus'.preg_quote($mId[1], '/').'"[^>]*>.*?Processo em segredo de justi/si', $html)) {
                    $registro['ficha_restrita'] = true;
                }

            }

            $rotulos = [];
            foreach ($this->partes($bloco) as [$chave, $nome]) {
                $registro[$chave] = $nome;
                $rotulos[] = $chave;
            }
            if ($rotulos !== []) {
                $registro['partes_rotulos'] = $rotulos;
            }

            if (($distribuicao = $this->distribuicao($bloco)) !== null) {
                $registro['distribuicao'] = $distribuicao;
            }

            $processos[] = $registro;
        }

        $paginacao = $this->paginacao($html);

        return [
            'processos' => $processos,
            'tem_mais_paginas' => $paginacao['tem_mais_paginas'],
            'total_paginas' => $paginacao['total_paginas'],
            'nada_consta' => false,
        ];
    }

    /**
     * Os polos da linha, agnóstico ao rótulo: `<div class='coluna15'><b>RÓTULO</b></div>
     * <div class='coluna80'>NOME</div>`. Mesma garantia do parser do TJPR — nunca inventa polo.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function partes(string $bloco): array
    {
        if (! preg_match_all(
            "#<div class='coluna15'>\s*<b>\s*(.*?)\s*</b>\s*</div>\s*<div class='coluna80'>\s*(.*?)\s*</div>#si",
            $bloco,
            $ms,
            PREG_SET_ORDER,
        )) {
            return [];
        }

        $out = [];
        foreach ($ms as $m) {
            $rotulo = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $chave = $this->chavePolo($rotulo);
            $nome = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($chave === '' || $nome === '') {
                continue;
            }

            $out[] = [$chave, $nome];
        }

        return $out;
    }

    /** "Polo Passivo" → `polo_passivo`; "Polo Ativo" → `polo_ativo`. */
    private function chavePolo(string $rotulo): string
    {
        $s = preg_replace('/[\x{0300}-\x{036f}]/u', '', \Normalizer::isNormalized($rotulo) ? $rotulo : (\Normalizer::normalize($rotulo, \Normalizer::FORM_D) ?: $rotulo));
        $s = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '_', $s));

        return trim($s, '_');
    }

    /** `d/m/Y H:i:s` (a única forma que a origem usa) → `Y-m-d H:i:s`, nunca via `Carbon::parse`. */
    private function distribuicao(string $bloco): ?string
    {
        if (! preg_match('#<td\s*>\s*(\d{2})/(\d{2})/(\d{4})\s+(\d{2}:\d{2}:\d{2})\s*</td>#', $bloco, $m)) {
            return null;
        }

        return "{$m[3]}-{$m[2]}-{$m[1]} {$m[4]}";
    }

    /**
     * `buscaPublica(N)` é 0-indexado por página: o link rotulado "2" chama `buscaPublica(1)`, e
     * "Última" chama `buscaPublica(maiorN)` — total de páginas é sempre `maiorN + 1` (medido:
     * `buscaPublica(1944)` rotulado "Última" na busca da BB, que tem 1.945 páginas). Página única
     * (sem nenhum link, `<div id="Paginacao">` ausente) fica em 1, nunca 0.
     *
     * @return array{tem_mais_paginas: bool, total_paginas: int}
     */
    private function paginacao(string $html): array
    {
        if (! preg_match_all('#onclick="buscaPublica\((\d+)\)"#', $html, $m)
            && ! preg_match_all('/Paginacao=true(?:&amp;|&)PosicaoPaginaAtual=(\d+)/', $html, $m)) {
            return ['tem_mais_paginas' => false, 'total_paginas' => 1];
        }

        $maior = max(array_map('intval', $m[1]));

        return ['tem_mais_paginas' => $maior > 0, 'total_paginas' => $maior + 1];
    }

    /**
     * Lê a FICHA do processo (`POST /BuscaProcesso` com `Id_Processo`, `<title>Dados Processo`) e
     * devolve os campos que completam a linha da relação. Vazio quando o HTML não é ficha.
     *
     * 🔴 **Grau no TJGO é FASE do mesmo processo.** O recurso é autuado dentro dos autos de origem,
     * com o mesmo número, e só aparece como movimentação (`Recurso Autuado`/`Recurso Distribuído`).
     * Enquanto o recurso corre, a ficha ganha o bloco "Dados Recurso" (`Serventia Recurso` = a
     * Câmara) — é ele que dá o 2º grau. Sem ele, o grau sai da `Serventia` (vara/juizado → 1). E
     * `julgado_segundo_grau` diz se os autos já passaram pelo tribunal. Medido em 2026-09-22: ver
     * docs/provedores/tjgo/projudi.md.
     *
     * Rótulos são lidos por `<div> RÓTULO </div><span>VALOR</span>`. Silêncio da origem é silêncio
     * nosso: campo vazio fica de fora, grau não reconhecido fica de fora.
     *
     * @return array<string, mixed>
     */
    public function ficha(string $html): array
    {
        $html = str_replace("\r", '', $html);

        if (! preg_match('#<span id="span_proc_numero"[^>]*>\s*(\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4})#', $html, $mNum)) {
            return [];
        }

        $campos = $this->camposDaFicha($html);
        $registro = ['processo' => $mNum[1]];

        // A consulta por número devolve a ficha sem relação anterior. Ler os nomes públicos
        // publicados sob cada polo, sem capturar documentos de partes ou de advogados.
        if (preg_match_all('/<legend>\s*(Polo (?:Ativo|Passivo))\s*\|[^<]*<\/legend>(.*?)(?=<legend>|$)/si', $html, $polos, PREG_SET_ORDER)) {
            foreach ($polos as $polo) {
                if (! preg_match_all('/<span[^>]*title="Nome da Parte"[^>]*>(.*?)<\/span>/si', $polo[2], $nomes)) {
                    continue;
                }
                $nomes = array_filter(array_map(fn ($nome) => trim(html_entity_decode(strip_tags($nome), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $nomes[1]));
                if ($nomes !== []) {
                    $chave = $this->chavePolo($polo[1]);
                    $registro[$chave] = implode('; ', array_unique($nomes));
                    $registro['partes_rotulos'][] = $chave;
                }
            }
        }

        // 🔴 Processo no 2º grau: a ficha ganha o bloco "Dados Recurso" ANTES dos dados da ação,
        // com `Serventia Recurso` (a Câmara) e `Data Autuação`, e o campo `Serventia` vira
        // `Serventia Origem`. Classe e assunto aparecem duas vezes — a 1ª é a do recurso, a 2ª a da
        // ação. Medido em 2026-09-22 (`7085858-12.2011.8.09.0051`, 3ª Câmara Cível).
        $serventiaRecurso = $campos['Serventia Recurso'][0] ?? '';
        $serventia = $campos['Serventia'][0] ?? $campos['Serventia Origem'][0] ?? '';

        if (($classe = $this->folhaDaArvore($campos['Classe'][0] ?? '')) !== '') {
            $registro['classe'] = $classe;
        }
        if (($assunto = $this->folhaDaArvore($campos['Assunto(s)'][0] ?? '')) !== '') {
            $registro['assunto'] = $assunto;
        }

        if ($serventia !== '') {
            // "Goiânia - UJS das Varas da Fazenda Pública..." → foro + vara. Órgão do tribunal
            // ("10ª Câmara Cível") não tem comarca na frente, e vira só `vara`.
            $partes = explode(' - ', $serventia, 2);
            if (count($partes) === 2) {
                [$registro['foro'], $registro['vara']] = $partes;
            } else {
                $registro['vara'] = $serventia;
            }
        }

        if ($serventiaRecurso !== '') {
            // `vara` é ONDE OS AUTOS ESTÃO; a comarca de origem continua em `foro`.
            $registro['vara'] = $serventiaRecurso;
            $registro['grau'] = 2;
            $registro['serventia_origem'] = $serventia;
            if (($autuacao = $campos['Data Autuação'][0] ?? '') !== '') {
                $registro['recurso_autuado_em'] = $autuacao;
            }
            if (($origem = $this->folhaDaArvore($campos['Classe'][1] ?? '')) !== '') {
                $registro['classe_origem'] = $origem;
            }
        } elseif (($grau = $this->grauDaServentia($serventia)) !== null) {
            $registro['grau'] = $grau;
        }

        $valor = $campos['Valor da Causa'][0] ?? '';
        if (preg_match('/^\d{1,3}(\.\d{3})*,\d{2}$/', $valor)) {
            $registro['valor_acao'] = 'R$ '.$valor;
            $registro['valor_causa'] = (float) str_replace(['.', ','], ['', '.'], $valor);
        }

        $mapa = [
            'Dt. Distribuição' => 'data_distribuicao',
            'Status' => 'situacao',
            'Segredo de Justiça' => 'segredo_justica',
            'Fase Processual' => 'fase_processual',
            'Área' => 'area',
        ];
        foreach ($mapa as $rotulo => $chave) {
            if (($campos[$rotulo][0] ?? '') !== '') {
                $registro[$chave] = $campos[$rotulo][0];
            }
        }

        $julgado = $campos['Julgado 2º Grau'][0] ?? '';
        if ($julgado === 'Sim' || $julgado === 'Não') {
            $registro['julgado_segundo_grau'] = $julgado === 'Sim';
        }

        $eventos = $this->eventos($html);
        if ($eventos !== []) {
            $registro['ultimas_movimentacoes'] = array_map(fn (array $e) => [
                'data' => $e['data'],
                'movimento' => $e['complemento'] === '' ? $e['titulo'] : $e['titulo'].' — '.$e['complemento'],
                'evento' => $e['numero'],
            ], $eventos);
        }

        if (($recursos = $this->recursos($eventos)) !== []) {
            $registro['recursos'] = $recursos;
        }

        return $registro;
    }

    /**
     * Instância pela serventia. 2 = órgão do tribunal; 1 = unidade de comarca (vara, juizado, ou
     * qualquer serventia com a comarca na frente); `null` quando o
     * nome não é reconhecido. Turma Recursal fica `null` de propósito: é recursal, mas do sistema
     * dos juizados, não o 2º grau do TJ — chamá-la de 1 ou de 2 seria afirmar o que não é.
     */
    public function grauDaServentia(string $serventia): ?int
    {
        if (trim($serventia) === '' || preg_match('/Turma\s+Recursal/iu', $serventia)) {
            return null;
        }

        if (preg_match('/C[âa]mara|Desembargador|[ÓO]rg[ãa]o\s+Especial|Se[çc][ãa]o\s+(C[íi]vel|Criminal)|Tribunal\s+Pleno|Presid[êe]ncia|2[ºo°]\s*Grau/iu', $serventia)) {
            return 2;
        }

        if (preg_match('/Vara|Juizado|UJS|Ju[íi]zo|CEJUSC|Comarca/iu', $serventia)) {
            return 1;
        }

        // Unidade de COMARCA com nome livre ("Goiânia - Central de Controle, Automação e Expedição
        // de RPVs" — 8 de 45 processos do Estado de Goiás em 2026-09-23): a comarca na frente é o
        // que a separa de órgão do tribunal, que não tem ("10ª Câmara Cível", "Órgão Especial").
        if (preg_match('/^[^-]+\s-\s\S/u', $serventia)) {
            return 1;
        }

        return null;
    }

    /** @return array<string, list<string>> rótulo decodificado → valores em texto, na ordem da página */
    private function camposDaFicha(string $html): array
    {
        // O envio STJ/STF tem Status próprio (Sucesso/Falha), anterior ao dos autos.
        $html = preg_replace('#<fieldset\b[^>]*\bid=["\']stjstf["\'][^>]*>.*?</fieldset>#si', '', $html) ?? $html;

        preg_match_all('#<div[^>]*>([^<]{1,60})</div>\s*<span[^>]*>(.*?)</span#si', $html, $ms, PREG_SET_ORDER);

        $campos = [];
        foreach ($ms as $m) {
            $rotulo = $this->texto($m[1]);
            if ($rotulo !== '') {
                $campos[$rotulo][] = $this->texto($m[2]);
            }
        }

        return $campos;
    }

    /** "7 - PROCESSO CÍVEL -> ... -> Procedimento Comum Cível" → "Procedimento Comum Cível". */
    private function folhaDaArvore(string $valor): string
    {
        $folhas = explode('->', $valor);

        return trim((string) end($folhas));
    }

    /**
     * Eventos da tabela de movimentações, na ordem da origem (mais novo primeiro).
     *
     * @return list<array{numero: int, titulo: string, complemento: string, data: string}>
     */
    private function eventos(string $html): array
    {
        preg_match_all(
            '#<tr movi_codigo\s*="[^"]*"[^>]*>\s*<td class="colunaMinima">\s*(\d+)\s*</td>\s*'
            .'<td class="filtro_coluna_movimentacao"[^>]*>\s*<span class="filtro_tipo_movimentacao">(.*?)</span>(.*?)</td>\s*'
            .'<td[^>]*>\s*(\d{2}/\d{2}/\d{4})[^<]*</td>#si',
            $html,
            $ms,
            PREG_SET_ORDER,
        );

        return array_map(fn (array $m) => [
            'numero' => (int) $m[1],
            'titulo' => $this->texto($m[2]),
            'complemento' => $this->texto($m[3]),
            'data' => $m[4],
        ], $ms);
    }

    /**
     * Recursos lidos das movimentações, do mais novo para o mais antigo. `Recurso Distribuído`
     * ("10ª Câmara Cível (Normal) - Distribuído para: NOME") abre o recurso; o `Recurso Autuado`
     * seguinte ("(Recurso ... -> Apelação Cível)") dá a classe dele.
     *
     * @param  list<array{numero: int, titulo: string, complemento: string, data: string}>  $eventos
     * @return list<array<string, string>>
     */
    private function recursos(array $eventos): array
    {
        $recursos = [];

        foreach (array_reverse($eventos) as $e) {
            if ($e['titulo'] === 'Recurso Distribuído') {
                [$orgao, $relator] = $this->orgaoDoRecurso($e['complemento']);

                $recursos[] = [
                    'classe' => '',
                    'orgao' => $orgao,
                    'relator' => $relator,
                    'distribuido_em' => $e['data'],
                ];
            } elseif ($e['titulo'] === 'Recurso Autuado') {
                $classe = $this->classeDoRecurso($e['complemento']);
                $ultimo = array_key_last($recursos);

                if ($ultimo !== null && $recursos[$ultimo]['classe'] === '') {
                    $recursos[$ultimo]['classe'] = $classe;
                } else {
                    $recursos[] = ['classe' => $classe, 'orgao' => '', 'relator' => '', 'distribuido_em' => ''];
                }
            }
        }

        return array_reverse(array_map(fn (array $r) => array_filter($r, fn ($v) => $v !== ''), $recursos));
    }

    /**
     * O magistrado, lido da página "Responsáveis pelo Processo" (`PaginaAtual=-4` a partir da
     * ficha) — a ficha em si não traz juiz nem relator. Tabela `#Responsaveis`: Cargo | Nome |
     * Serventia do Cargo. Medido em 2026-09-22: 1º grau `Juiz` (ao lado do `Ministério Público`),
     * 2º grau `… Câmara / Desembargador - Relator` com o nome já dizendo quem substitui quem.
     *
     * Nas UPJ (unidade de processamento conjunto de varas) o cargo é `Magistrado UPJ`, não `Juiz`
     * — medido no mesmo dia, 2 de 13 processos de 1º grau. Juiz leigo não é o juiz do processo;
     * cargo que não é nem juiz nem relator (MP, servidor) fica de fora.
     *
     * @return array{juiz?: string, relator?: string}
     */
    public function responsaveis(string $html): array
    {
        if (! preg_match('#<table id="Responsaveis"[^>]*>.*?<tbody>(.*?)</tbody>#si', $html, $mTabela)) {
            return [];
        }

        preg_match_all('#<tr>\s*<td>[^<]*</td>\s*<td>(.*?)</td>\s*<td>(.*?)</td>#si', $mTabela[1], $ms, PREG_SET_ORDER);

        $saida = [];
        foreach ($ms as $m) {
            $cargo = $this->texto($m[1]);
            $nome = $this->texto($m[2]);

            if ($nome === '') {
                continue;
            }

            if (preg_match('/Relator/iu', $cargo)) {
                $saida['relator'] ??= $nome;
            } elseif (preg_match('/^(Ju[íi]z|Magistrad)/iu', $cargo) && ! preg_match('/Leig/iu', $cargo)) {
                $saida['juiz'] ??= $nome;
            }
        }

        return $saida;
    }

    /**
     * De QUAL processo é esta página de "Responsáveis" — o link do número leva o `Id_Processo`.
     * 🔴 A página mostra o último processo aberto NA SESSÃO, não o do hash pedido (medido em
     * 2026-09-23: em paralelo numa sessão só, 15/15 vieram trocados). Quem consome confere.
     */
    public function idDosResponsaveis(string $html): ?string
    {
        return preg_match('#BuscaProcesso\?PaginaAtual=-1&(?:amp;)?Id_Processo=(\d+)#', $html, $m) ? $m[1] : null;
    }

    /**
     * "10ª Câmara Cível (Normal) - Distribuído para: NOME" → ["10ª Câmara Cível", "NOME"]. Tudo a
     * partir do primeiro parêntese sai do órgão — medido também `3ª Câmara Cível (Conexão Relator)
     * 7061504.13.2010`, com o processo conexo depois do parêntese.
     *
     * @return array{0: string, 1: string}
     */
    public function orgaoDoRecurso(string $complemento): array
    {
        $relator = '';
        if (preg_match('/^(.*?)\s*-\s*Distribu[íi]do para:\s*(.+)$/u', $complemento, $m)) {
            [$complemento, $relator] = [$m[1], trim($m[2])];
        }

        return [trim((string) preg_replace('/\s*\(.*$/us', '', $complemento)), $relator];
    }

    /** "(Recurso ... -> Recurso Apelação (CPC))" → "Recurso Apelação (CPC)": só o parêntese EXTERNO sai. */
    public function classeDoRecurso(string $complemento): string
    {
        return $this->folhaDaArvore((string) preg_replace('/^\s*\((.*)\)\s*$/us', '$1', $complemento));
    }

    private function texto(string $html): string
    {
        $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $t));
    }
}
