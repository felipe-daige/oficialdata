<?php

namespace App\Services\Consultas;

use App\Models\IntegracaoStatus;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Consultas\FontesRetiradas;
use App\Support\NomeFonte;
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
    public function __construct(private CatalogoFontesAvulsas $catalogo, private FonteRegistry $registry) {}

    /**
     * @param  list<string>  $dependencias  Chaves de um produto fora da vitrine, inclusive antes da sincronização.
     * @return Collection<int, IntegracaoStatus>
     */
    public function listar(array $dependencias = []): Collection
    {
        return $this->compor($dependencias, false);
    }

    /**
     * A saúde da API usa as mesmas regras da página, sem o autor da edição ou as demais fontes.
     *
     * @param  list<string>  $chaves
     * @return Collection<int, IntegracaoStatus>
     */
    public function listarDependencias(array $chaves): Collection
    {
        return $chaves === [] ? collect() : $this->compor($chaves, true);
    }

    private function compor(array $dependencias, bool $somenteDependencias): Collection
    {
        $consulta = IntegracaoStatus::atuais();
        if ($somenteDependencias) {
            $consulta->whereIn('chave', $dependencias);
        } else {
            $consulta->orderBy('ordem')->with('atualizadoPor');
        }

        $linhas = IntegracaoStatus::aplicarPausaPorEnv($consulta->get());
        $porChave = $linhas->keyBy('chave');
        $ordemCatalogo = 0;

        $grupos = $somenteDependencias
            ? $this->catalogo->gruposParaStatus($dependencias)
            : $this->catalogo->grupos();

        foreach ($grupos as $familia => $grupo) {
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
                // Fonte que só falta liberar para a conta (18/12/2026) está no ar: quem não pode
                // comprá-la, ou a API sem usuário logado, não a transforma em manutenção.
                $estado = ($item['so_falta_liberar_conta'] ?? false) ? 'disponivel' : (string) ($item['estado'] ?? 'disponivel');
                $linha->catalogo_em_desenvolvimento = in_array($estado, ['manutencao', 'em_breve'], true);

                $statusDoGate = match ($estado) {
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

        foreach (array_diff($dependencias, $porChave->keys()->all(), FontesRetiradas::CHAVES) as $chave) {
            // O sincronizador cadastra as fontes técnicas fora da vitrine. Antes disso,
            // a leitura usa o mesmo gate do catálogo, sem gravar a linha transitória.
            $status = match (true) {
                $this->registry->indisponivel($chave) => IntegracaoStatus::STATUS_FORA,
                $this->registry->get($chave)?->pronta() ?? false => IntegracaoStatus::STATUS_OPERACIONAL,
                default => IntegracaoStatus::STATUS_MANUTENCAO,
            };
            $linhas->push(new IntegracaoStatus([
                'chave' => $chave, 'nome' => NomeFonte::de($chave), 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
                'status' => $status, 'origem' => IntegracaoStatus::ORIGEM_AUTO,
            ]));
        }

        if ($somenteDependencias) {
            return $linhas;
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
