<?php

namespace App\Services\Clientes;

use App\Models\Cliente;
use App\Services\Consultas\ParticipanteFiscalResumoService;
use App\Support\Documento;
use App\Support\HoraBr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Monta o panorama tabular ("de uma folha") da carteira de clientes para o PDF de listagem.
 * Reaproveita a mesma dedup EFD+XML da grade (`DashboardController::clientes`) e a regularidade
 * canônica (`ParticipanteFiscalResumoService::mapaRegularidadeCliente`) para que o volume
 * movimentado e o status batam com a tela. Escopo sempre por `user_id` (nunca vaza cross-user).
 */
final class ClienteListagemBuilder
{
    private const REGULARIDADE_LABEL = [
        'regular' => 'Regular',
        'irregular' => 'Irregular',
        'indeterminada' => 'Indeterminada',
    ];

    public function __construct(private ParticipanteFiscalResumoService $resumo) {}

    /**
     * @param  array<int,int|string>  $ids  clientes selecionados (filtrados por user_id)
     * @return array{clientes:array<int,array<string,mixed>>,total:int,gerado_em:string}|null
     */
    public function montar(int $userId, array $ids): ?array
    {
        $idsLimpos = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($idsLimpos->isEmpty()) {
            return null;
        }

        $clientes = Cliente::where('user_id', $userId)
            ->whereIn('id', $idsLimpos)
            ->orderByRaw("COALESCE(razao_social, nome, '') asc")
            ->get();

        if ($clientes->isEmpty()) {
            return null;
        }

        // Regularidade + última consulta pela fonte única (documento normalizado).
        $mapa = $this->resumo->mapaRegularidadeCliente($userId);
        $docParaClasse = [];
        foreach ($mapa['porRegularidade'] as $classe => $docs) {
            foreach (array_keys($docs) as $doc) {
                $docParaClasse[$doc] = $classe;
            }
        }

        $linhas = $clientes->map(function (Cliente $c) use ($mapa, $docParaClasse) {
            $doc = Documento::normalizar((string) $c->documento);
            $ultimaConsulta = $mapa['ultimaPorDoc'][$doc] ?? null;
            $classe = $docParaClasse[$doc] ?? null;

            return [
                'nome' => $c->razao_social ?: ($c->nome ?: '-'),
                'documento' => $c->documento_formatado,
                'tipo' => $c->tipo_pessoa ?: '-',
                'uf' => $c->uf ?: '-',
                'situacao' => $c->situacao_cadastral ?: '-',
                'regime' => $c->regime_tributario ?: '-',
                // CPF não é consultável como PJ → não é "não consultado", é pessoa física.
                'regularidade' => $classe
                    ? (self::REGULARIDADE_LABEL[$classe] ?? ucfirst($classe))
                    : \App\Support\Documento::rotuloSemConsulta($c->documento, 'Não consultado'),
                'regularidade_classe' => $classe ?? (\App\Support\Documento::ehCpf($c->documento) ? \App\Support\Documento::CLASSE_CPF : 'nao_consultado'),
                'ultima_consulta' => $ultimaConsulta ? Carbon::parse($ultimaConsulta)->format('d/m/Y') : null,
            ];
        })->all();

        return [
            'clientes' => $linhas,
            'total' => count($linhas),
            'gerado_em' => HoraBr::agora(),
        ];
    }

}
