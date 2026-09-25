<?php

namespace App\Services\Consultas;

use App\Models\IntegracaoStatus;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use Illuminate\Support\Collection;

/**
 * Compõe o estado publicado em /app/status sem criar uma segunda fonte de verdade.
 *
 * `integracao_statuses` guarda incidentes, breaker e decisões manuais. O catálogo guarda os
 * gates que de fato liberam a venda (`Fonte::pronta()`, pausa por env e saúde). Ler só a tabela
 * fazia fontes em manutenção aparecerem como operacionais; ler só o catálogo perderia o histórico
 * operacional. A composição é somente em memória: abrir a página nunca altera estado persistido.
 */
final class StatusIntegracoesService
{
    public function __construct(private CatalogoFontesAvulsas $catalogo) {}

    /** @return Collection<int, IntegracaoStatus> */
    public function listar(): Collection
    {
        $linhas = IntegracaoStatus::aplicarPausaPorEnv(
            IntegracaoStatus::query()->orderBy('ordem')->with('atualizadoPor')->get()
        );
        $porChave = $linhas->keyBy('chave');
        $ordemCatalogo = 0;

        foreach ($this->catalogo->grupos() as $familia => $grupo) {
            foreach ((array) ($grupo['fontes'] ?? []) as $item) {
                $ordemCatalogo++;
                $chave = (string) ($item['chave'] ?? '');
                if ($chave === '') {
                    continue;
                }

                /** @var IntegracaoStatus|null $linha */
                $linha = $porChave->get($chave);
                if ($linha === null) {
                    // Fonte comercial nova ou ainda sem classe Laravel: ela precisa aparecer na
                    // página mesmo antes de o seeder criar uma linha monitorável. Este model é
                    // transitório (`exists=false`) e nunca é salvo por este serviço.
                    $linha = new IntegracaoStatus;
                    $linha->forceFill([
                        'chave' => $chave,
                        'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
                        'status' => IntegracaoStatus::STATUS_OPERACIONAL,
                        'origem' => IntegracaoStatus::ORIGEM_AUTO,
                    ]);
                    $linhas->push($linha);
                    $porChave->put($chave, $linha);
                }

                // Nome, família e ordem seguem o catálogo vivo mesmo quando o seeder ainda não
                // rodou depois de uma publicação. Somente a cópia em memória é reconciliada.
                $linha->nome = (string) ($item['nome'] ?? $chave);
                $linha->familia = (string) $familia;
                $linha->ordem = $ordemCatalogo;

                // `manutencao` no CATÁLOGO significa que a fonte ainda não foi lançada
                // (`Fonte::pronta()=false`), não que um serviço vendido caiu. A marca transitória
                // permite à página separar roadmap de incidente sem esconder nenhuma fonte.
                $linha->catalogo_em_desenvolvimento = in_array($item['estado'] ?? null, ['manutencao', 'em_breve'], true);

                $statusDoGate = match ((string) ($item['estado'] ?? 'disponivel')) {
                    'indisponivel' => IntegracaoStatus::STATUS_FORA,
                    'manutencao', 'em_breve' => IntegracaoStatus::STATUS_MANUTENCAO,
                    default => null,
                };

                // Uma decisão persistida mais forte continua vencendo. O overlay corrige apenas
                // o falso verde/amarelo de uma fonte que o próprio catálogo não deixa comprar.
                if ($statusDoGate !== null && in_array($linha->status, [
                    IntegracaoStatus::STATUS_OPERACIONAL,
                    IntegracaoStatus::STATUS_DEGRADADO,
                ], true)) {
                    $motivo = (string) ($item['motivo_manutencao'] ?? 'Integração temporariamente indisponível.');
                    $linha->status = $statusDoGate;
                    $linha->motivo_auto = $motivo;
                    $linha->mensagem ??= $motivo;
                }

                // Evita que um save acidental em outro ponto persista qualquer overlay desta
                // listagem. O serviço é deliberadamente read-only.
                $linha->syncOriginal();
            }
        }

        return $linhas
            ->sortBy(fn (IntegracaoStatus $linha) => [
                $linha->grupo === IntegracaoStatus::GRUPO_PLATAFORMA ? 1 : 0,
                (int) $linha->ordem,
                (string) $linha->nome,
            ])
            ->values();
    }
}
