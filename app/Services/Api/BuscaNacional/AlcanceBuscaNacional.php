<?php

namespace App\Services\Api\BuscaNacional;

use App\Models\ConsultaLote;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;

/**
 * O que a busca nacional NÃO pesquisou: sistema de tribunal que tem acervo próprio e não rodou no lote.
 *
 * "Nenhum processo" num tribunal só vale para o que foi pesquisado. No lote 1170 o TJRJ entrou pelo
 * eproc, mas o acervo antigo (DCP) só abre pelo número; o TJSP entrou pelo e-SAJ, sem o eproc (o eproc
 * do TJSP por documento entrou em 01/12/2026, `tjsp_eproc_primeiro_grau` e `tjsp_eproc_segundo_grau`). O relatório dizia "em 44 tribunais não há processo" sem essa ressalva (25/11/2026).
 *
 * A lista nasce das pendências da composição ({@see ComposicaoVarreduraJudicial}), por tribunal e
 * sistema. Ficam de fora: TRT (a certidão trabalhista pesquisa o acervo inteiro pelo documento), a base
 * do CNJ (é outro caminho para o mesmo acervo) e chave sem sistema no nome (é revenda de um sistema que
 * já tem caminho próprio).
 */
class AlcanceBuscaNacional
{
    private const SISTEMAS = [
        'esaj' => 'e-SAJ', 'saj' => 'SAJ', 'eproc' => 'eproc', 'pje' => 'PJe', 'projudi' => 'Projudi',
        'dcp' => 'DCP (acervo antigo)', 'sproc' => 'SPROC (acervo histórico)', 'scmpp' => 'SCMPP',
        'seeu' => 'SEEU (execuções penais)', 'carteira' => 'carteira de processos por CNPJ',
    ];

    private const MOTIVOS = [
        'sem_descoberta_documental' => 'Este sistema só pesquisa pelo número do processo, não pelo CPF ou CNPJ.',
        'prova_pendente' => 'A pesquisa pelo CPF ou CNPJ neste sistema ainda não foi homologada.',
        'desligada' => 'Pesquisa desligada até a origem voltar a responder direito.',
        'posterior' => 'Este sistema entrou na busca depois desta pesquisa.',
    ];

    public function __construct(private readonly ComposicaoVarreduraJudicial $composicao) {}

    /**
     * `graus` junta o 1º e o 2º grau do mesmo sistema numa linha só; `grau` fica com o grau quando há um.
     *
     * @return list<array{sigla: string, sistema: string, grau: ?int, graus: list<int>, motivo: string, codigo: string, cnj: bool}>
     */
    public function lacunas(ConsultaLote $lote): array
    {
        $rodou = array_values(array_filter((array) ($lote->resultado_resumo['busca_nacional']['fontes'] ?? $lote->fontes_selecionadas ?? []), 'is_string'));
        $documento = preg_replace('/\D/', '', (string) ($lote->resultado_resumo['busca_nacional']['documento'] ?? ''));

        return $this->lacunasDe($rodou, strlen((string) $documento) === 11 ? 'PF' : 'PJ', (int) $lote->user_id);
    }

    /**
     * O mesmo, para quem sabe as fontes e não tem o lote da busca nacional.
     *
     * @param  list<string>  $rodou
     * @return list<array{sigla: string, sistema: string, grau: ?int, graus: list<int>, motivo: string, codigo: string, cnj: bool}>
     */
    public function lacunasDe(array $rodou, string $tipo, int $userId): array
    {
        $fora = (array) config('api.busca_nacional.fontes_fora', []);

        $composicao = $this->composicao->paraPessoa($tipo, $userId, $fora);
        $candidatas = [];
        foreach ((array) ($composicao['pendencias'] ?? []) as $p) {
            $candidatas[(string) $p['chave']] ??= (string) $p['motivo'];
        }
        foreach ($fora as $chave) {
            $candidatas[$chave] ??= 'desligada';
        }
        foreach ((array) ($composicao['fontes'] ?? []) as $chave) {
            if (is_string($chave)) {
                $candidatas[$chave] ??= 'posterior';
            }
        }

        $rodaram = array_values(array_filter(array_map(fn (string $c) => self::partes($c), $rodou)));
        $lacunas = [];
        foreach ($candidatas as $chave => $motivo) {
            $parte = self::partes($chave);
            if ($parte === null || in_array($chave, $rodou, true) || ! isset(self::MOTIVOS[$motivo])) {
                continue;
            }
            // Execução penal de pessoa jurídica é exceção rara; listar o SEEU numa busca por CNPJ só faz ruído.
            if ($parte['sistema'] === 'seeu' && $tipo === 'PJ') {
                continue;
            }
            foreach ($rodaram as $r) {
                if ($r['tribunal'] === $parte['tribunal'] && $r['sistema'] === $parte['sistema']
                    && ($r['grau'] === null || $parte['grau'] === null || $r['grau'] === $parte['grau'])) {
                    continue 2;
                }
            }
            $lacunas[$parte['tribunal'].'|'.$parte['sistema'].'|'.$parte['grau']] ??= [
                'sigla' => strtoupper($parte['tribunal']),
                'sistema' => self::SISTEMAS[$parte['sistema']],
                'grau' => $parte['grau'],
                'motivo' => self::MOTIVOS[$motivo],
                'codigo' => $motivo,
                'cnj' => array_filter($rodou, fn (string $c) => preg_match('/^pdpj_processos_'.$parte['tribunal'].'(_g\d)?$/', $c) === 1) !== [],
            ];
        }

        $juntas = [];
        foreach ($lacunas as $l) {
            $junta = &$juntas[$l['sigla'].'|'.$l['sistema'].'|'.$l['motivo'].'|'.(int) $l['cnj']];
            $junta ??= $l + ['graus' => []];
            if ($l['grau'] !== null) {
                $junta['graus'] = array_values(array_unique([...$junta['graus'], $l['grau']]));
                sort($junta['graus']);
            }
            $junta['grau'] = count($junta['graus']) === 1 ? $junta['graus'][0] : null;
            unset($junta);
        }

        $lacunas = array_values($juntas);
        usort($lacunas, fn (array $a, array $b) => [$a['sigla'], $a['sistema'], $a['grau'] ?? 0] <=> [$b['sigla'], $b['sistema'], $b['grau'] ?? 0]);

        return $lacunas;
    }

    /**
     * A nota "Alcance da busca", em frases curtas, para o PDF e para a tela dizerem o mesmo.
     *
     * É nota de rodapé, não seção: o relatório detalha o que a busca acha (Felipe, 25/11/2026).
     *
     * @param  list<array<string, mixed>>  $lacunas  saída de {@see self::lacunas()}
     * @return list<string>
     */
    public static function notas(array $lacunas, bool $cnpj): array
    {
        $curto = [
            'sem_descoberta_documental' => 'Só pesquisam pelo número do processo',
            'prova_pendente' => 'Pesquisa por CPF ou CNPJ ainda não homologada',
            'desligada' => 'Desligados até a origem voltar a responder',
            'posterior' => 'Entraram na busca depois desta pesquisa',
        ];
        $grupos = [];
        foreach ($lacunas as $l) {
            $graus = (array) ($l['graus'] ?? []);
            $grupos[$l['codigo'] ?? 'outro'][] = $l['sigla'].' '.$l['sistema'].(count($graus) === 1 ? ' '.$graus[0].'º grau' : '');
        }

        $notas = [];
        foreach ($grupos as $codigo => $itens) {
            $notas[] = ($curto[$codigo] ?? 'Fora desta busca').': '.implode(', ', $itens).'.';
        }
        $cnj = array_values(array_unique(array_column(array_filter($lacunas, fn (array $l) => (bool) ($l['cnj'] ?? false)), 'sigla')));
        if ($cnj !== []) {
            $notas[] = 'Em '.implode(', ', $cnj).', a base nacional do CNJ foi pesquisada e cobre parte desse acervo.';
        }
        if ($cnpj) {
            $notas[] = 'Filiais: os tribunais estaduais, federais e superiores foram pesquisados pelo CNPJ informado; as certidões trabalhistas, pela raiz do CNPJ.';
        }
        $notas[] = 'Processo em segredo de justiça não aparece em consulta pública.';

        return $notas;
    }

    /**
     * Tribunal, sistema e grau lidos da chave da fonte; nulo para o que não é sistema de um tribunal.
     *
     * @return array{tribunal: string, sistema: string, grau: ?int}|null
     */
    private static function partes(string $chave): ?array
    {
        if (preg_match('/^(trt|pdpj_)/', $chave) === 1 || preg_match('/^([a-z]+\d*)_/', $chave, $m) !== 1) {
            return null;
        }
        $sistema = array_values(array_intersect(explode('_', $chave), array_keys(self::SISTEMAS)))[0] ?? null;
        if ($sistema === null) {
            return null;
        }

        return [
            'tribunal' => $m[1],
            'sistema' => $sistema,
            'grau' => str_contains($chave, 'primeiro_grau') ? 1 : (str_contains($chave, 'segundo_grau') ? 2 : null),
        ];
    }
}
