<?php

namespace App\Services\Api\BuscaNacional;

use App\Models\ConsultaLote;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtNacionalFonte;
use App\Support\Api\ChavesDaFonte;
use App\Support\Monitoramento\TribunalCnj;

/**
 * O `data[0]` da busca processual nacional no acompanhamento (`GET /v1/consultas/{protocolo}`).
 *
 * 🔴 **Um formato comum por tribunal, nunca o bloco cru de cada sistema.** e-SAJ, eproc, Projudi e PJe
 * gravam blocos diferentes; devolver os blocos obrigaria o integrador a escrever um parser por
 * sistema. Sai um resumo, a lista `tribunais[]` com o desfecho de cada um e `registros[]` com os
 * campos que todos os sistemas têm. Chave ausente no bloco sai `null`, nunca texto inventado.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §6.
 */
class ProjecaoBuscaNacional
{
    public function __construct(private readonly FonteRegistry $registry) {}

    /**
     * @param  array<string, mixed>  $dados  `resultado_dados` do alvo
     * @return array<string, mixed>
     */
    public function projetar(ConsultaLote $lote, array $dados, ?\DateTimeInterface $consultadoEm): array
    {
        $plano = (array) ($lote->resultado_resumo['busca_nacional'] ?? []);
        $fontes = array_values((array) ($plano['fontes'] ?? []));
        $precos = (array) ($plano['precos'] ?? []);
        $documento = (string) ($plano['documento'] ?? '');

        $tribunais = [];
        foreach ($fontes as $fonte) {
            $tribunais[] = $this->tribunal($fonte, $dados, (float) ($precos[$fonte] ?? 0.0));
        }
        // Complemento (20/11/2026): o lote rodou só o que falhou na busca de origem; o que lá deu certo
        // vem de lá, sem preço aqui (foi pago na origem) e marcado `herdado`.
        $herdadas = $this->herdadas($lote);
        foreach ($herdadas as $linha) {
            $tribunais[] = $linha;
        }
        $todas = [...$fontes, ...array_column($herdadas, 'fonte')];
        foreach ((array) ($dados['_fontes_excluidas'] ?? []) as $fonte => $exclusao) {
            if (! in_array($fonte, $todas, true)) {
                $tribunais[] = $this->linha((string) $fonte, 'nao_executado', null, 0.0, false, 602,
                    (string) (((array) $exclusao)['detalhe'] ?? 'Este tribunal não se aplica ao documento informado.'));
            }
        }

        $estados = array_count_values(array_column($tribunais, 'estado'));
        $reaproveitadoDe = $lote->resultado_resumo['reaproveitado_de'] ?? null;

        return array_filter([
            'protocolo' => (string) $lote->id,
            'documento' => $documento !== '' ? '***'.substr($documento, -4) : null,
            'tipo_pessoa' => strlen($documento) === 14 ? 'PJ' : (strlen($documento) === 11 ? 'PF' : null),
            'consultado_em' => $consultadoEm?->format(\DateTimeInterface::ATOM),
            'reaproveitado' => $reaproveitadoDe !== null,
            'protocolo_origem' => $reaproveitadoDe !== null ? (string) $reaproveitadoDe : null,
            'complemento_de' => $herdadas !== [] ? (string) $plano['complementa'] : null,
            'resumo' => [
                'tribunais_previstos' => count($todas),
                'tribunais_distintos' => $this->tribunaisDistintos($todas),
                'tribunais_consultados' => ($estados['positiva'] ?? 0) + ($estados['negativa'] ?? 0) + ($estados['indeterminado'] ?? 0),
                'tribunais_com_falha' => $estados['falhou'] ?? 0,
                'tribunais_com_processo' => $estados['positiva'] ?? 0,
                'total_processos' => (int) array_sum(array_map(
                    fn ($t) => $t['estado'] === 'positiva' ? (int) ($t['total_registros'] ?? 0) : 0,
                    $tribunais,
                )),
                // O que veio DETALHADO na resposta (página 1 de cada tribunal). `total_processos` é o que
                // as origens contam: no #1129 eram 662 contados e 72 entregues (Felipe, 11/11/2026).
                'processos_entregues' => (int) array_sum(array_map(
                    fn ($t) => $t['estado'] === 'positiva' ? count((array) ($t['registros'] ?? [])) : 0,
                    $tribunais,
                )),
            ],
            'tribunais' => $tribunais,
        ], fn ($v) => $v !== null);
    }

    /**
     * Linhas que o complemento herda da busca de origem (recursivo: a origem pode ser complemento).
     *
     * @return list<array<string, mixed>>
     */
    private function herdadas(ConsultaLote $lote, int $profundidade = 0): array
    {
        $plano = (array) ($lote->resultado_resumo['busca_nacional'] ?? []);
        $herdadas = array_values(array_map('strval', (array) ($plano['herdadas'] ?? [])));
        $origem = isset($plano['complementa']) ? ConsultaLote::find((int) $plano['complementa']) : null;
        if ($herdadas === [] || $origem === null || $profundidade > 10) {
            return [];
        }
        $dados = [];
        foreach (\App\Models\ConsultaResultado::where('consulta_lote_id', $origem->id)->get(['resultado_dados']) as $linha) {
            $dados += is_array($linha->resultado_dados) ? $linha->resultado_dados : [];
        }
        $plOrigem = (array) ($origem->resultado_resumo['busca_nacional'] ?? []);
        $linhas = [];
        foreach ((array) ($plOrigem['fontes'] ?? []) as $fonte) {
            if (in_array((string) $fonte, $herdadas, true)) {
                $linhas[] = ['herdado' => true] + array_merge($this->tribunal((string) $fonte, $dados, 0.0), ['preco' => 0.0, 'estornado' => false]);
            }
        }
        foreach ($this->herdadas($origem, $profundidade + 1) as $linha) {
            if (in_array((string) $linha['fonte'], $herdadas, true)) {
                $linhas[] = $linha;
            }
        }

        return $linhas;
    }

    /**
     * Tribunais que já têm desfecho gravado (bloco ou erro) — o progresso barato do `202`.
     *
     * @param  array<string, mixed>  $dados
     */
    public function concluidos(ConsultaLote $lote, array $dados): int
    {
        $n = 0;
        foreach ((array) ($lote->resultado_resumo['busca_nacional']['fontes'] ?? []) as $fonte) {
            $variantes = ChavesDaFonte::de((string) $fonte);
            if ($this->bloco($variantes, $dados) !== null || $this->erro($variantes, $dados) !== null) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * Quantos tribunais DIFERENTES as fontes pesquisam (20/11/2026). `tribunais_previstos` conta
     * pesquisas — tribunal × grau × sistema, uma linha de `tribunais[]` cada —, e o TJBA sozinho são
     * seis. Este é o número que responde "em quantos tribunais a busca procura".
     *
     * @param  iterable<string>  $fontes
     */
    public function tribunaisDistintos(iterable $fontes): int
    {
        $segmentos = [];
        foreach ($fontes as $fonte) {
            foreach ($this->segmentos((string) $fonte) as $segmento) {
                $segmentos[$segmento] = true;
            }
        }

        return count($segmentos);
    }

    /**
     * Fontes do plano que ainda não gravaram desfecho (nem bloco, nem erro). Com o lote aberto são a
     * fila e a que está rodando; com ele fechado, o `tribunal()` acima as dá como falha estornada.
     * Consumidor: a tela da busca na plataforma ({@see PainelBuscaNacional}).
     *
     * @param  array<string, mixed>  $dados
     * @return list<string>
     */
    public function semDesfecho(ConsultaLote $lote, array $dados): array
    {
        $fontes = [];
        foreach ((array) ($lote->resultado_resumo['busca_nacional']['fontes'] ?? []) as $fonte) {
            $variantes = ChavesDaFonte::de((string) $fonte);
            if ($this->bloco($variantes, $dados) === null && $this->erro($variantes, $dados) === null) {
                $fontes[] = (string) $fonte;
            }
        }

        return $fontes;
    }

    /** @return list<string> Segmentos `J.TR` que a fonte pesquisa (o primeiro nomeia a linha). */
    public function segmentos(string $fonte): array
    {
        $objeto = $this->registry->get($fonte);

        return array_values(array_filter(array_map('strval', match (true) {
            $objeto instanceof FonteProcessual => $objeto->tribunaisAtendidos(),
            // CEAT Digital da região: certidão do tribunal inteiro, 1º e 2º graus — `grau` nulo.
            $objeto instanceof CeatDigitalTrtNacionalFonte => [$objeto->segmentoCnj()],
            // CEAT física da região (16/11/2026): mesma forma, outra `fonte`.
            $objeto instanceof \App\Services\Consultas\Fontes\Advocacia\CeatTrtNacionalFonte => [$objeto->segmentoCnj()],
            default => [],
        }), fn (string $s) => $s !== ''));
    }

    /** Tribunais avulsos do Estúdio. Mesma leitura dos registros, sem montar uma busca nem cotar. */
    public function avulsas(array $fontes, array $dados): array
    {
        $linhas = [];
        foreach (array_unique($fontes) as $chave) {
            if ($this->segmentos($chave) !== [] && ! isset($dados['_fontes_excluidas'][$chave])) {
                $linhas[] = $this->tribunal($chave, $dados, 0.0);
            }
        }

        return $linhas;
    }

    /** @param  array<string, mixed>  $dados */
    private function tribunal(string $fonte, array $dados, float $preco): array
    {
        $variantes = ChavesDaFonte::de($fonte);
        $erro = $this->erro($variantes, $dados);

        if ($erro !== null) {
            $codigo = (int) ($erro['codigo'] ?? 0);
            if ($codigo < 600 || $codigo > 699) {
                $codigo = ($erro['status'] ?? null) === 'retry' ? 615 : 601;
            }

            return $this->linha($fonte, 'falhou', null, 0.0, true, $codigo,
                (string) ($erro['mensagem'] ?? 'O tribunal não respondeu; a parte dele voltou ao saldo.'));
        }

        $bloco = $this->bloco($variantes, $dados);
        if ($bloco === null) {
            return $this->linha($fonte, 'falhou', null, 0.0, true, 615,
                'O tribunal não respondeu nesta busca; a parte dele voltou ao saldo.');
        }

        $status = strtoupper(trim((string) ($bloco['status_consulta'] ?? $bloco['status'] ?? '')));
        $estado = match ($status) {
            'POSITIVA' => 'positiva',
            'NEGATIVA' => 'negativa',
            'INDISPONIVEL' => 'falhou',
            default => 'indeterminado',
        };
        if ($estado === 'falhou') {
            return $this->linha($fonte, 'falhou', $bloco, 0.0, true, 615,
                (string) ($bloco['mensagem'] ?? 'O tribunal não respondeu; a parte dele voltou ao saldo.'));
        }

        return $this->linha($fonte, $estado, $bloco, round($preco, 2), false, 200, $bloco['mensagem'] ?? null);
    }

    /** @param  array<string, mixed>|null  $bloco */
    private function linha(string $fonte, string $estado, ?array $bloco, float $preco, bool $estornado, int $codigo, ?string $mensagem): array
    {
        $objeto = $this->registry->get($fonte);
        $segmento = $this->segmentos($fonte)[0] ?? '';
        // Fonte que junta os graus numa linha (PDPJ, 18/11/2026) não tem UM grau: nulo, como a CEAT.
        $grau = $objeto instanceof FonteProcessual && count($objeto->grausAtendidos()) === 1 ? $objeto->grausAtendidos()[0] : null;

        return [
            'fonte' => $fonte,
            'tribunal' => $segmento !== '' ? TribunalCnj::sigla($segmento) : null,
            'grau' => $grau !== null ? (int) $grau : null,
            'estado' => $estado,
            'total_registros' => isset($bloco['total_registros']) ? (int) $bloco['total_registros'] : null,
            'tem_mais_paginas' => (bool) ($bloco['tem_mais_paginas'] ?? false),
            'relacao_limitada' => (bool) ($bloco['relacao_limitada'] ?? false),
            'registros' => array_map(fn ($r) => $this->registro((array) $r), array_values((array) ($bloco['registros'] ?? []))),
            'preco' => $preco,
            'estornado' => $estornado,
            'codigo' => $codigo,
            'mensagem' => $mensagem !== null ? \App\Support\MensagemPublica::neutralizar($mensagem) : null,
        ];
    }

    /**
     * Os campos que todo sistema tem, com o nome comum. Sinônimos por sistema numa lista só.
     *
     * @param  array<string, mixed>  $r
     * @return array{processo: ?string, classe: ?string, assunto: ?string, orgao: ?string, distribuicao: ?string, parte_consultada: ?string}
     */
    private function registro(array $r): array
    {
        $primeiro = function (array $chaves) use ($r): ?string {
            foreach ($chaves as $chave) {
                $valor = $r[$chave] ?? null;
                if (is_scalar($valor) && trim((string) $valor) !== '') {
                    return trim((string) $valor);
                }
            }

            return null;
        };

        $orgao = implode(' · ', array_filter([
            $primeiro(['vara', 'orgao_julgador', 'orgao']),
            $primeiro(['foro', 'comarca']),
        ]));

        return [
            'processo' => $primeiro(['processo', 'numero', 'numero_processo', 'numero_cnj']),
            'classe' => $primeiro(['classe', 'classe_processual']),
            'assunto' => $primeiro(['assunto', 'assunto_principal']),
            'orgao' => $orgao !== '' ? $orgao : null,
            'distribuicao' => $primeiro(['distribuicao', 'recebido_em', 'data_autuacao', 'data_distribuicao']),
            'parte_consultada' => $primeiro(['parte_consultada']),
        ];
    }

    /**
     * @param  list<string>  $variantes
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>|null
     */
    private function bloco(array $variantes, array $dados): ?array
    {
        foreach ($variantes as $chave) {
            foreach ((array) ($this->registry->get($chave)?->fornece() ?? [$chave]) as $atributo) {
                if (is_array($dados[$atributo] ?? null)) {
                    return $dados[$atributo];
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $variantes
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>|null
     */
    private function erro(array $variantes, array $dados): ?array
    {
        foreach ($variantes as $chave) {
            if (is_array($dados['_fontes_erro'][$chave] ?? null)) {
                return $dados['_fontes_erro'][$chave];
            }
        }

        return null;
    }
}
