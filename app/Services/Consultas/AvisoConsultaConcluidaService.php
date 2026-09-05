<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Notifications\ConsultaConcluidaNotification;
use App\Support\CertidaoBadge;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;

/**
 * O aviso de ENTREGA do lote síncrono — quem monta o payload da
 * {@see ConsultaConcluidaNotification} a partir do que ficou gravado.
 *
 * 🔴 Serviço à parte, e não um método do `FecharLoteService`: aquele é o settlement do dinheiro
 * (estorno, score, webhook), e ler `resultado_dados` de todos os alvos para montar e-mail não tem
 * nada a ver com fechar caixa. Aqui também é o lugar onde as regras de NÃO mandar vivem juntas,
 * em vez de espalhadas por ifs no meio da transação.
 *
 * 🔴 **É OPT-IN, e o silêncio é o padrão.** A consulta síncrona termina com o cliente OLHANDO a
 * tela: avisar por e-mail que acabou o que ele acabou de ver é flood, e caixa de entrada que recebe
 * o dispensável deixa de ser lida quando chega o que importa. O único motivo de existir é o KIT —
 * ter o PDF arquivável meses depois sem voltar ao sistema. Por isso `email_consulta_concluida`
 * nasce DESLIGADA e, mesmo ligada, o aviso só sai quando há documento para entregar.
 *
 * Não manda quando:
 *  - o usuário não LIGOU (`users.email_consulta_concluida`, default `false`);
 *  - o lote é de API — quem avisa ali é o webhook, e o cliente de API não quer e-mail;
 *  - nenhuma fonte entregou nada (lote todo em falha já é caso de estorno, não de entrega);
 *  - nenhum documento foi arquivado: sem kit o e-mail não entrega nada que a tela não tenha
 *    entregue primeiro;
 *  - só sobraram fontes de duas etapas em emissão — a `CertidaoProntaNotification` avisa cada uma
 *    quando o órgão emitir, e um e-mail dizendo "concluída, nada anexo" chegaria antes delas.
 */
class AvisoConsultaConcluidaService
{
    /**
     * Chaves que NÃO são fonte: `resultado_dados` mistura o cadastro do CNPJ na raiz com um bloco
     * por fonte. `consultas_realizadas` é a lista autoritativa do que rodou, mas ela também carrega
     * as chaves de controle.
     */
    private const NAO_FONTES = ['consultas_realizadas', '_fontes_meta', '_alvo_contexto'];

    public function avisar(?ConsultaLote $lote): void
    {
        try {
            if ($lote === null || $lote->origem === ConsultaLote::ORIGEM_API) {
                return;
            }

            $user = $lote->user;
            if ($user === null || ! (bool) ($user->email_consulta_concluida ?? false)) {
                return;
            }

            $alvos = $this->alvosDoLote((int) $lote->id);
            if ($alvos === []) {
                return;
            }

            // Só emissão pendente: quem avisa é o aviso da certidão, quando o documento sair.
            if (! $this->temDesfecho($alvos)) {
                return;
            }

            // Sem kit não há entrega — e sem entrega o e-mail é só barulho sobre uma tela que o
            // cliente já viu.
            if (! $this->temDocumento($alvos)) {
                return;
            }

            $user->notify(new ConsultaConcluidaNotification((int) $lote->id, $alvos));
        } catch (\Throwable $e) {
            // Nunca derruba o fechamento: o dinheiro já foi liquidado quando chegamos aqui.
            Log::warning('Falha ao avisar consulta concluída', [
                'consulta_lote_id' => $lote?->id, 'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Um item por alvo consultado, com as fontes que responderam.
     *
     * @return list<array{nome: string, documento: ?string, fontes: list<array{chave: string, status: ?string, arquivo: ?string}>}>
     */
    private function alvosDoLote(int $loteId): array
    {
        $linhas = ConsultaResultado::query()
            ->where('consulta_lote_id', $loteId)
            ->whereNotNull('resultado_dados')
            ->with(['participante:id,razao_social,nome_fantasia,documento', 'cliente:id,nome,razao_social,documento'])
            ->get();

        $alvos = [];

        foreach ($linhas as $linha) {
            $dados = (array) $linha->resultado_dados;
            $fontes = [];

            foreach ((array) ($dados['consultas_realizadas'] ?? []) as $chave) {
                $chave = (string) $chave;
                if ($chave === '' || in_array($chave, self::NAO_FONTES, true)) {
                    continue;
                }

                $bloco = $dados[$chave] ?? null;
                if (! is_array($bloco)) {
                    continue;
                }

                $fontes[] = [
                    'chave' => $chave,
                    'status' => $this->status($bloco),
                    'arquivo' => $this->documentoDoBloco($bloco),
                ];
            }

            if ($fontes === []) {
                continue;
            }

            $alvos[] = [
                'nome' => $this->nomeDoAlvo($linha),
                'documento' => Documento::formatar(
                    $linha->cliente?->documento ?? $linha->participante?->documento
                ),
                'fontes' => $fontes,
            ];
        }

        return $alvos;
    }

    /** Ao menos um comprovante ARQUIVADO — é ele que justifica o e-mail existir. */
    private function temDocumento(array $alvos): bool
    {
        foreach ($alvos as $alvo) {
            foreach ((array) $alvo['fontes'] as $fonte) {
                if (($fonte['arquivo'] ?? null) !== null) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Ao menos uma fonte com desfecho — não só pedidos em emissão. */
    private function temDesfecho(array $alvos): bool
    {
        foreach ($alvos as $alvo) {
            foreach ((array) $alvo['fontes'] as $fonte) {
                if (($fonte['status'] ?? null) !== CertidaoBadge::STATUS_EM_ANDAMENTO) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * O desfecho da fonte como ela o grava. `status` é a regularidade nas certidões; as fontes de
     * dados usam `status_consulta` (SUCESSO/NAO_ENCONTRADO/INDISPONIVEL), que o badge traduz.
     */
    private function status(array $bloco): ?string
    {
        $status = trim((string) ($bloco['status'] ?? ''));

        return $status !== '' ? $status : (trim((string) ($bloco['status_consulta'] ?? '')) ?: null);
    }

    /** Só o documento ARQUIVADO entra no kit: `comprovante` cru é URL da origem, e ela expira. */
    private function documentoDoBloco(array $bloco): ?string
    {
        $path = trim((string) ($bloco['comprovante_arquivo'] ?? ''));

        return $path !== '' ? $path : null;
    }

    private function nomeDoAlvo(ConsultaResultado $linha): string
    {
        $nome = trim((string) (
            $linha->cliente?->razao_social
            ?: $linha->cliente?->nome
            ?: $linha->participante?->razao_social
            ?: $linha->participante?->nome_fantasia
            ?: ''
        ));

        return $nome !== '' ? $nome : 'Alvo consultado';
    }
}
