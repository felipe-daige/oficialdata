<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Notifications\ConsultaConcluidaNotification;
use App\Support\CertidaoBadge;
use App\Support\Documento;
use App\Support\Mail\DestinatarioConsulta;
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
 *  - quem CONSULTOU não ligou (`users.email_consulta_concluida`, default `false`) — a preferência
 *    lida é a do destinatário, que num assento não é o dono ({@see DestinatarioConsulta});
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
     * Chaves de plumbing que nunca foram consulta de coisa alguma.
     *
     * ⚠️ Isto NÃO é a lista de "o que não é fonte" — essa pergunta quem responde é o
     * {@see FonteRegistry}, e mantê-la à mão aqui foi exatamente o defeito de 2026-09-04.
     */
    private const NAO_FONTES = ['consultas_realizadas', '_fontes_meta', '_alvo_contexto'];

    public function __construct(private readonly FonteRegistry $fontes) {}

    public function avisar(?ConsultaLote $lote): void
    {
        try {
            // Relatório: cada etapa é um lote, e quem avisa é o pedido — não um e-mail por etapa.
            if ($lote === null || in_array($lote->origem, [
                ConsultaLote::ORIGEM_API,
                ConsultaLote::ORIGEM_RELATORIO,
                // Pesquisa nacional: um lote por estado; a tela do pedido mostra o andamento.
                ConsultaLote::ORIGEM_PREVIA_NACIONAL,
                // Documento de parceiro: quem avisa o cliente é o parceiro.
                ConsultaLote::ORIGEM_PARCEIRO,
                // Renovação automática avisa no resumo do dia, não lote a lote.
                \App\Support\TelaOrigemConsulta::RENOVACAO_CERTIDAO,
            ], true)) {
                return;
            }

            $user = DestinatarioConsulta::doLote((int) $lote->id);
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

                // 🔴 **Linha sem VEREDITO não vai para o e-mail.** `consultas_realizadas` guarda,
                // junto das fontes, os pedaços internos do pipeline cadastral — `endereco`,
                // `cnaes`, `qsa`, `historico_simples`. Eles não têm status nem documento, e o
                // e-mail do lote 574 os imprimia como quatro linhas com "—", ainda anunciando
                // "Consultamos 5 fontes oficiais" onde havia UMA. Célula vazia não é informação:
                // faz o leitor procurar o que não existe e desconfiar do que está preenchido.
                //
                // ⚠️ O teste é ter STATUS, e não "estar no {@see FonteRegistry}". A diferença
                // importa: fonte cuja chave o registry ainda não conhece sumiria do e-mail EM
                // SILÊNCIO — o cliente pagou, o resultado existe na tela, e o aviso o esconde. É
                // o modo de falha caro; a linha vazia é só feia. Medido em 2026-09-04: nenhuma
                // chave da base tem status sem estar registrada, e o registry entra abaixo apenas
                // para PROTEGER quem tem status mas é plumbing declarado.
                if ($this->status($bloco) === null) {
                    continue;
                }

                // Plumbing que um dia passe a carregar status também não é fonte. Só descarta
                // quando o registry AFIRMA que a chave não é fonte E o bloco não trouxe documento
                // — com documento arquivado, o cliente pagou por algo e o e-mail entrega.
                if ($this->fontes->get($chave) === null && $this->documentoDoBloco($bloco) === null) {
                    continue;
                }

                // 🔴 Um produto, uma linha. Quando o robô não emite, ele ainda grava bloco (para
                // não sumir da tela) e a fonte paga entra no lugar: `consultas_realizadas` fica com
                // as DUAS chaves do mesmo par, e o e-mail contava "2 fontes consultadas" da mesma
                // CND Federal — uma delas com o desfecho que NÃO valeu. Ver lote 573 (2026-09-04).
                if ($this->suplantadaPelaVendida($chave, $dados)) {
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

    /**
     * A chave é a de um caminho DIRETO cujo produto já foi fechado pela chave VENDIDA? O
     * pareamento mora no {@see CaminhoDiretoResolver}, que é quem decide a troca.
     *
     * @param  array<string, mixed>  $dados
     */
    private function suplantadaPelaVendida(string $chave, array $dados): bool
    {
        $vendida = array_search($chave, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);

        return $vendida !== false && is_array($dados[$vendida] ?? null) && $dados[$vendida] !== [];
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
