<?php

namespace App\Services\Consultas;

use App\Models\Certidao;
use App\Models\Cliente;
use App\Models\Participante;
use App\Support\Documento;
use App\Support\FonteSemVeredito;
use App\Support\NomeFonte;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "Da sua carteira, quem pede atenção" — etapa 1 da consulta pelo alvo. Só lê.
 *
 * - vencendo: a certidão MAIS RECENTE de cada (alvo, tipo) vence em [hoje, hoje+15] (datas do PHP,
 *   em São Paulo — nunca CURRENT_DATE do banco, que carimba em SP numa coluna naive).
 * - com_apontamento: a mais recente de algum tipo é "Positiva" exata (com efeitos de negativa não
 *   é apontamento).
 * - nunca_consultados: cliente ATIVO (sem a empresa própria) sem nenhuma linha em consulta_resultados.
 *   Participante fica de fora de propósito: a maioria vem do SPED e nunca foi alvo de ninguém.
 *
 * 🔴 `atencao` é o que a tela mostra: UMA lista, alvo a alvo, com o MOTIVO escrito (qual certidão
 * vence e quando, qual saiu positiva). A primeira versão eram 3 cards com um número e "Adicionar
 * os N" — o usuário punha na relação gente que não sabia quem era, por um motivo que não via.
 * Os conjuntos por chave continuam só como contagem.
 *
 * 🔴 Fonte de {@see FonteSemVeredito} não entra: nelas "Positiva" é "encontrei" (a parcela do
 * SIGEF, a marca do INPI), não apontamento — e não é certidão que se renova.
 */
class AtalhosCarteira
{
    public const JANELA_DIAS = 15;

    public const LIMITE_REFS = 50;

    public const LIMITE_ATENCAO = 150;

    public function montar(int $userId, CarbonImmutable $hojeSp): array
    {
        $ultimas = $this->ultimasPorAlvoETipo($userId);
        $nunca = $this->clientesNuncaConsultados($userId);

        $fim = $hojeSp->addDays(self::JANELA_DIAS)->toDateString();
        $hoje = $hojeSp->toDateString();

        $vencendo = $ultimas->filter(fn ($c) => $c->valida_ate !== null && $c->valida_ate >= $hoje && $c->valida_ate <= $fim)
            ->sortBy('valida_ate');
        $apontamento = $ultimas->filter(fn ($c) => mb_strtolower(trim((string) $c->status)) === 'positiva');

        $diasMaisProximo = $vencendo->isEmpty()
            ? null
            : (int) $hojeSp->diffInDays(CarbonImmutable::parse($vencendo->first()->valida_ate));

        $conjuntos = [
            'vencendo' => $this->conjunto($vencendo->map(fn ($c) => $this->ref($c))) + ['dias_mais_proximo' => $diasMaisProximo],
            'com_apontamento' => $this->conjunto($apontamento->map(fn ($c) => $this->ref($c))),
            'nunca_consultados' => $this->conjunto($nunca),
        ];

        $atencao = $this->atencao($vencendo, $apontamento, $nunca, $hojeSp);
        $refs = array_merge(
            array_column($atencao['itens'], 'ref'),
            ...array_map(fn ($c) => $c['refs'], array_values($conjuntos)),
        );

        return $conjuntos + ['atencao' => $atencao, 'nomes' => $this->nomes($userId, $refs)];
    }

    /**
     * Um item por alvo, com todos os motivos dele, na ordem de urgência: quem tem certidão
     * vencendo (a mais próxima primeiro), depois quem tem apontamento, depois o nunca consultado.
     * Corta em LIMITE_ATENCAO itens; `total` é o número real.
     */
    private function atencao($vencendo, $apontamento, $nuncaConsultados, CarbonImmutable $hojeSp): array
    {
        $itens = [];

        foreach ($vencendo as $c) {
            $ref = $this->ref($c);
            $itens[$ref] ??= ['ref' => $ref, 'rank' => [9, 0], 'motivos' => []];
            $validaAte = CarbonImmutable::parse($c->valida_ate)->toDateString();
            $dias = (int) $hojeSp->diffInDays(CarbonImmutable::parse($validaAte));
            $itens[$ref]['motivos'][] = ['tipo' => 'vencendo', 'fonte' => NomeFonte::de($c->tipo), 'data' => $validaAte, 'dias' => $dias];
            $itens[$ref]['rank'] = min($itens[$ref]['rank'], [0, $dias]);
        }
        foreach ($apontamento as $c) {
            $ref = $this->ref($c);
            $itens[$ref] ??= ['ref' => $ref, 'rank' => [9, 0], 'motivos' => []];
            $itens[$ref]['motivos'][] = [
                'tipo' => 'apontamento', 'fonte' => NomeFonte::de($c->tipo),
                'data' => $c->emitida_em ? CarbonImmutable::parse($c->emitida_em)->toDateString() : null,
                'explica' => self::significadoPositiva($c->tipo),
                'lote_id' => $c->consulta_lote_id ? (int) $c->consulta_lote_id : null,
            ];
            $itens[$ref]['rank'] = min($itens[$ref]['rank'], [1, 0]);
        }
        foreach ($nuncaConsultados as $ref) {
            $itens[$ref] ??= ['ref' => $ref, 'rank' => [9, 0], 'motivos' => []];
            $itens[$ref]['motivos'][] = ['tipo' => 'nunca'];
            $itens[$ref]['rank'] = min($itens[$ref]['rank'], [2, 0]);
        }

        $ordenados = collect($itens)->sortBy('rank')->values();

        return [
            'total' => $ordenados->count(),
            'itens' => $ordenados->take(self::LIMITE_ATENCAO)->map(fn ($i) => ['ref' => $i['ref'], 'motivos' => $i['motivos']])->all(),
        ];
    }

    /**
     * Nome e documento de cada ref dos atalhos (até 3 × LIMITE_REFS + LIMITE_ATENCAO), em 2 queries escopadas ao
     * usuário: a tela só conhece a primeira página da carteira, e sem isto o alvo de fora dela
     * entrava na relação como "Participante #id".
     */
    private function nomes(int $userId, array $refs): array
    {
        $ids = ['cliente' => [], 'participante' => []];
        foreach (array_unique($refs) as $ref) {
            [$tipo, $id] = explode(':', $ref, 2);
            $ids[$tipo][] = (int) $id;
        }

        $nomes = [];
        if ($ids['cliente']) {
            Cliente::where('user_id', $userId)->whereIn('id', $ids['cliente'])
                ->get(['id', 'tipo_pessoa', 'nome', 'razao_social', 'nome_fantasia', 'documento', 'uf'])
                ->each(function (Cliente $c) use (&$nomes) {
                    $nomes["cliente:{$c->id}"] = $this->nome($c->nomeExibicao(), $c->documento, $c->uf);
                });
        }
        if ($ids['participante']) {
            Participante::where('user_id', $userId)->whereIn('id', $ids['participante'])
                ->get(['id', 'razao_social', 'nome_fantasia', 'documento', 'uf'])
                ->each(function (Participante $p) use (&$nomes) {
                    $nome = trim((string) ($p->razao_social ?: $p->nome_fantasia));
                    $nomes["participante:{$p->id}"] = $this->nome($nome, $p->documento, $p->uf);
                });
        }

        return $nomes;
    }

    private function nome(string $nome, ?string $documento, ?string $uf): array
    {
        $doc = Documento::normalizar($documento);

        return [
            'nome' => $nome !== '' ? $nome : null,
            'doc' => $doc,
            'tipo_pessoa' => strlen($doc) === 11 ? 'PF' : 'PJ',
            'uf' => $uf ?: null,
        ];
    }

    /**
     * O que "positiva" quer dizer naquela certidão, em uma frase. Sem isto a tela dizia "CNDT saiu
     * positiva" e parava — o usuário via o alerta sem saber se era dívida, processo ou o quê. O
     * detalhe (valor, processo, órgão) mora no resultado do lote, que a linha linka.
     */
    public static function significadoPositiva(string $tipo): string
    {
        return match (true) {
            str_starts_with($tipo, 'cnd_federal') => 'Consta débito com a Receita Federal ou na Dívida Ativa da União.',
            str_starts_with($tipo, 'cnd_estadual') => 'Consta débito com a Fazenda estadual.',
            str_starts_with($tipo, 'cnd_municipal') => 'Consta débito com a prefeitura.',
            $tipo === 'cndt' => 'Consta débito trabalhista em execução na Justiça do Trabalho.',
            $tipo === 'ceat_trt' => 'Consta ação trabalhista no TRT.',
            $tipo === 'crf_fgts' => 'FGTS em situação irregular na Caixa.',
            str_starts_with($tipo, 'certidao_mp') => 'Consta procedimento no Ministério Público.',
            str_starts_with($tipo, 'certidao_') => 'Consta processo em nome dele neste tribunal.',
            default => 'O órgão encontrou registro em nome dele.',
        };
    }

    /** Uma linha por (alvo, tipo): a de maior `valida_ate`, desempatada por id. */
    private function ultimasPorAlvoETipo(int $userId)
    {
        return Certidao::query()
            ->where('certidoes.user_id', $userId)
            ->where(fn ($q) => $q->whereNotNull('cliente_id')->orWhereNotNull('participante_id'))
            ->whereNotIn('certidoes.tipo', FonteSemVeredito::CHAVES)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('certidoes as mais_nova')
                    ->whereColumn('mais_nova.user_id', 'certidoes.user_id')
                    ->whereColumn('mais_nova.alvo_tipo', 'certidoes.alvo_tipo')
                    ->whereColumn('mais_nova.tipo', 'certidoes.tipo')
                    ->whereRaw('coalesce(mais_nova.cliente_id, 0) = coalesce(certidoes.cliente_id, 0)')
                    ->whereRaw('coalesce(mais_nova.participante_id, 0) = coalesce(certidoes.participante_id, 0)')
                    ->whereRaw("(coalesce(mais_nova.valida_ate, '1900-01-01'), mais_nova.id) > (coalesce(certidoes.valida_ate, '1900-01-01'), certidoes.id)");
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('clientes')
                    ->whereColumn('clientes.id', 'certidoes.cliente_id')
                    ->where('clientes.is_empresa_propria', true);
            })
            ->get(['certidoes.id', 'alvo_tipo', 'cliente_id', 'participante_id', 'tipo', 'status', 'valida_ate', 'emitida_em', 'consulta_lote_id'])
            ->each(fn ($c) => $c->valida_ate = $c->valida_ate ? CarbonImmutable::parse($c->valida_ate)->toDateString() : null);
    }

    private function clientesNuncaConsultados(int $userId)
    {
        return Cliente::where('user_id', $userId)
            ->where('ativo', true)
            ->where(fn ($q) => $q->where('is_empresa_propria', false)->orWhereNull('is_empresa_propria'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('consulta_resultados')->whereColumn('consulta_resultados.cliente_id', 'clientes.id'))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => "cliente:{$id}");
    }

    private function ref($c): string
    {
        return $c->cliente_id ? "cliente:{$c->cliente_id}" : "participante:{$c->participante_id}";
    }

    private function conjunto($refs): array
    {
        $unicos = $refs->unique()->values();

        return ['total' => $unicos->count(), 'refs' => $unicos->take(self::LIMITE_REFS)->all()];
    }
}
