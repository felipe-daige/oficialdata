<?php

namespace App\Services\Consultas\Providers;

use App\Models\EprocDistribuicao;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\NomeParte;

/**
 * Busca no NOSSO índice da Lista de Distribuição do eproc do TJSP — não sai para a rede.
 *
 * A integração documental eproc ainda depende de homologação por acesso/grau; a lista traz só
 * NOME. A busca neste índice é por igualdade do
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

        $limite = max(1, min(2000, (int) ($params['limite'] ?? config('consultas.providers.eproc_distribuicao.max_processos', 2000))));
        $grau = isset($params['grau']) ? (int) $params['grau'] : null;
        if ($grau !== null && ! in_array($grau, [1, 2], true)) {
            return new RespostaProvider('erro_participante', 0, [], 'Grau inválido para o índice TJSP.', billable: false, price: 0.0);
        }
        $contexto = hash('sha256', $nome.'|'.($grau ?? 'ambos'));
        $cursor = null;
        if (! empty($params['cursor'])) {
            try {
                $cursor = json_decode(base64_decode((string) $params['cursor'], true) ?: '', true, flags: JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                $cursor = null;
            }
            if (! is_array($cursor) || ($cursor['contexto'] ?? null) !== $contexto
                || ! is_int($cursor['ate'] ?? null) || ! is_int($cursor['antes'] ?? null)
                || $cursor['antes'] < 1 || $cursor['antes'] > $cursor['ate']) {
                return new RespostaProvider('erro_participante', 0, [], 'Cursor inválido ou pertencente a outro nome/grau.', billable: false, price: 0.0);
            }
        }
        $consulta = EprocDistribuicao::query()
            ->where('tribunal', '8.26')
            ->when($grau !== null, fn ($q) => $q->where('grau', $grau))
            ->whereHas('partes', fn ($q) => $q->where('nome_normalizado', $nome));
        // Snapshot de IDs: entradas tardias não mudam as páginas já percorridas; serão lidas no
        // próximo ciclo. Atualizações da origem continuam candidatas, nunca prova documental.
        $ate = $cursor['ate'] ?? (int) (clone $consulta)->max('id');
        $consulta->where('id', '<=', $ate);
        $total = (clone $consulta)->count();
        $pagina = max(1, (int) ($params['pagina'] ?? 1));

        $distribuicoes = (clone $consulta)
            ->with('partes')
            ->when($cursor !== null, fn ($q) => $q->where('id', '<', $cursor['antes']))
            ->when($cursor === null && $pagina > 1, fn ($q) => $q->offset(($pagina - 1) * $limite))
            ->orderByDesc('id')
            ->limit($limite + 1)
            ->get();
        $temMais = $distribuicoes->count() > $limite;
        $distribuicoes = $distribuicoes->take($limite);
        $proximo = $temMais ? base64_encode(json_encode([
            'contexto' => $contexto, 'ate' => $ate, 'antes' => (int) $distribuicoes->last()->id,
        ], JSON_THROW_ON_ERROR)) : null;

        $desde = EprocDistribuicao::where('tribunal', '8.26')->when($grau !== null, fn ($q) => $q->where('grau', $grau))->min('dia_lista');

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
                'indice_distribuicao_id' => $d->id,
                'identidade_confirmada' => false,
                'leitura_rasa' => true,
            ], fn ($v) => $v !== null && $v !== '');
        })->values()->all();

        $dados = [
            'processos' => $processos, 'pagina_atual' => $pagina,
            'paginas' => max(1, (int) ceil($total / $limite)), 'total_encontrado' => $total,
            'indice_desde' => $desde, 'grau' => $grau, 'snapshot_ate_id' => $ate,
            'proximo_cursor' => $proximo, 'tem_mais' => $temMais,
            'truncado' => $temMais, 'identidade_confirmada' => false,
            'continuidade_historica_comprovada' => false,
        ];
        if ($processos === [] && $total === 0) {
            return new RespostaProvider('nao_encontrado', 200,
                ['data' => [$dados]],
                'Nenhum processo com este nome na lista de distribuição do eproc do TJSP desde '.($desde ? date('d/m/Y', strtotime((string) $desde)) : 'o início da coleta').'.',
                billable: false, price: 0.0);
        }

        return new RespostaProvider('sucesso', 200, ['data' => [$dados]], billable: false, price: 0.0);
    }
}
