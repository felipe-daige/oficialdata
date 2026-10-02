<?php

namespace App\Services\Consultas\Providers;

use App\Models\EprocDistribuicao;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\NomeParte;

/**
 * Busca no NOSSO índice da Lista de Distribuição do eproc do TJSP — não sai para a rede.
 *
 * O eproc do TJSP não busca por parte, e a lista pública traz só NOME. A busca é por igualdade do
 * nome normalizado (`App\Support\NomeParte`): `S.A.`/`SA`, acento e pontuação não separam a mesma
 * empresa; nome diferente não casa. Cada linha sai marcada `correspondencia: nome` — homônimo de pessoa
 * física é possível e a tela precisa dizer isso. Cobre o que foi distribuído DESDE o início da coleta
 * (`eproc:distribuicao-coletar`), não o acervo antigo.
 *
 * Doc: docs/produtos/monitoramento-processos/eproc-distribuicao-tjsp.md
 */
class IndiceDistribuicaoProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'eproc_distribuicao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $nome = NomeParte::normalizar((string) ($params['alvo_nome'] ?? ''));

        // Sem nome não há o que buscar; nome curto demais casaria meio mundo.
        if (mb_strlen($nome) < 6 || substr_count($nome, ' ') < 1) {
            return new RespostaProvider('retry', 0, [], 'A busca na lista de distribuição do TJSP precisa do nome completo da parte.', billable: false, price: 0.0);
        }

        $limite = max(1, (int) config('consultas.providers.eproc_distribuicao.max_processos', 2000));

        $distribuicoes = EprocDistribuicao::query()
            ->where('tribunal', '8.26')
            ->whereHas('partes', fn ($q) => $q->where('nome_normalizado', $nome))
            ->with('partes')
            ->orderByDesc('distribuido_em')
            ->limit($limite)
            ->get();

        $desde = EprocDistribuicao::where('tribunal', '8.26')->min('dia_lista');

        $processos = $distribuicoes->map(function (EprocDistribuicao $d) use ($nome) {
            $polos = ['ativo' => [], 'passivo' => []];
            $consultada = null;

            foreach ($d->partes as $p) {
                $polos[$p->polo][] = $p->nome;

                if ($p->nome_normalizado === $nome && $consultada === null) {
                    $consultada = [$p->nome, $p->papel ? mb_convert_case(mb_strtolower($p->papel), MB_CASE_TITLE) : null];
                }
            }

            return array_filter([
                'processo' => \App\Models\Processo::formatarNumero($d->numero_cnj),
                'classe' => $d->classe,
                'assunto' => $d->assunto,
                'vara' => $d->orgao,
                'comarca' => $d->localidade,
                'distribuicao' => $d->distribuido_em?->timezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i'),
                'autor' => implode(' | ', $polos['ativo']) ?: null,
                'reu' => implode(' | ', $polos['passivo']) ?: null,
                'grau' => $d->grau,
                'parte_consultada' => $consultada[0] ?? null,
                'parte_consultada_polo' => $consultada[1] ?? null,
                'correspondencia' => 'nome',
                'leitura_rasa' => true,
            ], fn ($v) => $v !== null && $v !== '');
        })->values()->all();

        if ($processos === []) {
            return new RespostaProvider('nao_encontrado', 200,
                ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 0, 'indice_desde' => $desde]]],
                'Nenhum processo com este nome na lista de distribuição do eproc do TJSP desde '.($desde ? date('d/m/Y', strtotime((string) $desde)) : 'o início da coleta').'.',
                billable: false, price: 0.0);
        }

        return new RespostaProvider('sucesso', 200, ['data' => [[
            'processos' => $processos,
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => count($processos),
            'indice_desde' => $desde,
        ]]], billable: false, price: 0.0);
    }
}
