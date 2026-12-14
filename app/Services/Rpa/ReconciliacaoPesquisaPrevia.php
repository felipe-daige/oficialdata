<?php

namespace App\Services\Rpa;

use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Notifications\PesquisaPreviaOrfaAdmin;
use App\Support\Documento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * F3 da camada RPA — a varredura que olha do lado DE LÁ para cá.
 *
 * `PesquisaPreviaService::conferir()` já pergunta "o que a origem diz do MEU pedido?". Isso fecha
 * metade do ciclo. A outra metade é a que faltava, e é a que custa dinheiro: **um pedido pago no
 * portal sobre o qual nós não temos linha nenhuma**. Nenhum `conferir()` acharia esses: ele parte
 * da nossa linha, e a nossa linha não existe.
 *
 * 🔴 **Não é hipótese.** A primeira varredura real, em 2026-08-29, achou **4 pedidos pagos e
 * R$ 30,48** no saldo pré-pago sem nenhum registro nosso — todos de 19–20/08, no CPF usado nos
 * smokes. O handoff da época falava em dois pedidos e R$ 15,24; a conta era maior do que se
 * imaginava, que é exatamente o motivo de a varredura existir em vez de a contagem ser manual.
 *
 * `docs/plataforma/rpa/README.md` cravou que **cliente real só depois desta fase**, e por dois
 * motivos concretos: emolumento não estorna, e retry cego protocola duas vezes.
 *
 * ## O que este serviço faz
 *
 * 1. **Casa** cada linha da listagem do PNB com o nosso `pesquisa_previa_pedidos`, pelo protocolo.
 * 2. **Adota o meio-órfão**: pedido nosso que criou no portal e perdeu o protocolo pelo caminho
 *    (falha entre o `criar` e o `update`). Casa por documento + UF + janela de data e grava o
 *    protocolo que faltava. É o "casamento de órfãos" que a fase pedia.
 * 3. **Escala o órfão de verdade**: linha na origem sem nenhum candidato local. 🔴 **Não inventa
 *    dono.** `pesquisa_previa_pedidos.user_id` é NOT NULL, e atribuir um pedido pago a um usuário
 *    escolhido por eliminação poria na conta de alguém um débito que não é dele. Vira aviso ao
 *    admin, com protocolo, valor e data — decisão humana.
 * 4. **Responde a pergunta anti-duplicata** antes de qualquer protocolo novo: já existe pedido
 *    equivalente vivo na origem para este documento nesta UF?
 *
 * ## Por que fatia a janela em vez de paginar
 *
 * O container pede `total_itens_pagina: 100`, **página 1 e só**. Com mais de 100 pedidos na janela,
 * a listagem devolve um recorte silencioso — e um protocolo que ficou de fora é lido por
 * `conferir()` como "não existe na origem", que é literalmente a marca de `DIVERGENTE` (pago sem
 * serviço). Ou seja: o erro de paginação vira alarme falso de dinheiro perdido.
 *
 * Fatiar a janela pela metade quando ela vem cheia resolve isso sem tocar no container (que é
 * imagem buildada, não bind-mount — mudar lá exige rebuild e deploy). O contrato de entrada
 * `dataInicio`/`dataFim` já existe.
 */
class ReconciliacaoPesquisaPrevia
{
    /** Teto que o container pede por página. Janela que volta com isto está TRUNCADA, não completa. */
    private const ITENS_POR_PAGINA = 100;

    /** Piso da bisseção: abaixo de 1 dia não há como fatiar mais, e aí o recorte é declarado. */
    private const MENOR_JANELA_DIAS = 1;

    public function __construct(private RpaClient $rpa) {}

    /**
     * Varre a listagem da origem na janela e concilia com as nossas linhas.
     *
     * @return array{
     *     lidos: int, casados: int, adotados: list<array<string,mixed>>,
     *     orfaos: list<array<string,mixed>>, truncada: bool, erro: ?string
     * }
     */
    public function varrer(int $dias = 90, bool $aplicar = false): array
    {
        $fim = Carbon::today();
        $inicio = $fim->copy()->subDays(max(1, $dias));

        $coleta = $this->coletar($inicio, $fim);

        if ($coleta['erro'] !== null) {
            return [
                'lidos' => 0, 'casados' => 0, 'adotados' => [], 'orfaos' => [],
                'orfaos_novos' => [], 'truncada' => false, 'erro' => $coleta['erro'],
            ];
        }

        $linhas = $coleta['pedidos'];
        $protocolos = array_values(array_filter(array_map(
            fn (array $l) => $this->texto($l['protocolo'] ?? null),
            $linhas,
        )));

        $conhecidos = $protocolos === []
            ? collect()
            : PesquisaPreviaPedido::whereIn('protocolo', $protocolos)->get()->keyBy('protocolo');

        $adotados = [];
        $orfaos = [];
        $casados = 0;

        foreach ($linhas as $linha) {
            $protocolo = $this->texto($linha['protocolo'] ?? null);

            if ($protocolo === null) {
                continue;
            }

            if ($conhecidos->has($protocolo)) {
                $casados++;

                continue;
            }

            $candidato = $this->candidatoLocal($linha);

            if ($candidato !== null) {
                if ($aplicar) {
                    $candidato->update([
                        'protocolo' => $protocolo,
                        'pesquisa_slug' => $this->texto($linha['slug'] ?? null) ?: $candidato->pesquisa_slug,
                        'status_pesquisa' => $this->texto($linha['status'] ?? null),
                        'conferido_em' => now(),
                    ]);
                }

                $adotados[] = ['protocolo' => $protocolo, 'pedido_id' => $candidato->id] + $this->resumo($linha);

                continue;
            }

            $orfaos[] = $this->resumo($linha) + [
                'protocolo' => $protocolo,
                // Motivo pelo qual este órfão já foi resolvido por um humano, ou `null` se é novo.
                'reconhecido' => $this->motivoReconhecido($protocolo),
            ];
        }

        // 🔴 Avisa só sobre órfão NOVO. Alerta que se repete é alerta que se aprende a ignorar, e o
        // sweep roda todo dia: sem este corte, os quatro pedidos já baixados como custo de
        // desenvolvimento em 2026-08-30 disparariam e-mail e Telegram para sempre — e o órfão de
        // verdade chegaria no meio do ruído que ninguém abre mais.
        $novos = array_values(array_filter($orfaos, fn (array $o) => $o['reconhecido'] === null));

        if ($aplicar && $novos !== []) {
            $this->avisarAdmins($novos);
        }

        return [
            'lidos' => count($linhas),
            'casados' => $casados,
            'adotados' => $adotados,
            'orfaos' => $orfaos,
            // ⚠️ Separado, e não subtraído de `orfaos`: o relatório continua mostrando os quatro,
            // com o motivo ao lado. Sumir com eles da contagem seria apagar dinheiro do relatório —
            // o que se silencia é o AVISO, nunca o número.
            'orfaos_novos' => $novos,
            'truncada' => $coleta['truncada'],
            'erro' => null,
        ];
    }

    /**
     * 🔴 A TRAVA ANTI-DUPLICATA. Já existe, NA ORIGEM, pedido equivalente vivo para este alvo?
     *
     * A idempotência que já havia é LOCAL (`PesquisaPreviaPedido::chaveIdempotencia`) e protege o
     * caso comum: clique duplo, retry de worker. Ela não protege o caso caro — a nossa linha ter
     * sumido, ou o pedido ter saído por outro caminho —, porque uma chave que não existe no banco
     * não bate com nada e o protocolo sai de novo. Emolumento pago duas vezes não estorna.
     *
     * ⚠️ Só considera pedido **vivo**: "Aguardando pagamento", "Processando" e "Respondido" dentro
     * da janela. Pedido cancelado ou vencido não bloqueia — bloquear por ele seria recusar venda
     * legítima, que é o outro jeito de errar.
     *
     * ⚠️ Falha de leitura NÃO bloqueia (devolve `null`). A trava existe para impedir o segundo
     * pagamento, e transformar "o portal não respondeu" em "não vendemos" derrubaria a fonte
     * inteira toda vez que a origem espirrasse — o disjuntor de `RpaDisponibilidade` é quem cuida
     * disso, com o critério dele.
     *
     * @return array<string,mixed>|null a linha da origem que bloqueia, ou `null` se pode seguir
     */
    public function duplicataNaOrigem(string $documento, string $uf, int $dias = 5): ?array
    {
        $documento = Documento::normalizar($documento) ?? '';
        $uf = strtoupper(trim($uf));

        if ($documento === '' || $uf === '') {
            return null;
        }

        $fim = Carbon::today();
        $coleta = $this->coletar($fim->copy()->subDays(max(1, $dias)), $fim);

        if ($coleta['erro'] !== null) {
            return null;
        }

        foreach ($coleta['pedidos'] as $linha) {
            if ($this->digitos($linha['documento'] ?? null) !== $documento) {
                continue;
            }

            if (! $this->vivo($this->texto($linha['status'] ?? null))) {
                continue;
            }

            $protocolo = $this->texto($linha['protocolo'] ?? null);

            // ⚠️ A listagem não devolve a UF do pedido. Quando o protocolo é NOSSO, a UF está na
            // nossa linha, e pedido de outra UF não é duplicata: é a busca em vários estados.
            // 🔴 Até 07/12/2026 o critério era só o documento, e a 1ª UF de um CNPJ barrava todas
            // as outras por 5 dias (Caio, lotes 1262-1264; Marvin, pedidos 44-50).
            // Protocolo que não é nosso segue CONSERVADOR: é o caso caro que a trava existe para
            // pegar (linha sumida, pedido por outro caminho), e a UF dele é desconhecida.
            $ufNossa = $protocolo === null ? null
                : PesquisaPreviaPedido::where('protocolo', $protocolo)->value('uf');

            if ($ufNossa !== null && strtoupper((string) $ufNossa) !== $uf) {
                continue;
            }

            return $this->resumo($linha) + ['protocolo' => $protocolo];
        }

        return null;
    }

    /**
     * Lê a listagem da janela, fatiando quando ela volta cheia.
     *
     * @return array{pedidos: list<array<string,mixed>>, truncada: bool, erro: ?string}
     */
    private function coletar(Carbon $inicio, Carbon $fim): array
    {
        $resposta = $this->rpa->listagem([
            'dataInicio' => $inicio->toDateString(),
            'dataFim' => $fim->toDateString(),
        ]);

        if (EstadoLeitura::de($resposta['estado'] ?? null) === EstadoLeitura::FALHA) {
            $erro = (string) ($resposta['mensagem'] ?? $resposta['codigo'] ?? 'listagem indisponível');
            Log::warning('Reconciliação: listagem do PNB indisponível', ['erro' => $erro]);

            return ['pedidos' => [], 'truncada' => false, 'erro' => $erro];
        }

        $pedidos = array_values(array_filter((array) ($resposta['pedidos'] ?? []), 'is_array'));

        if (count($pedidos) < self::ITENS_POR_PAGINA) {
            return ['pedidos' => $pedidos, 'truncada' => false, 'erro' => null];
        }

        // Cheia = truncada. Parte no meio e soma os dois lados; a recursão para quando a fatia é
        // de um dia, e aí o truncamento é DECLARADO em vez de silencioso.
        if ($inicio->diffInDays($fim) <= self::MENOR_JANELA_DIAS) {
            return ['pedidos' => $pedidos, 'truncada' => true, 'erro' => null];
        }

        $meio = $inicio->copy()->addDays((int) floor($inicio->diffInDays($fim) / 2));

        $esquerda = $this->coletar($inicio, $meio);
        $direita = $this->coletar($meio->copy()->addDay(), $fim);

        $erro = $esquerda['erro'] ?? $direita['erro'];

        if ($erro !== null) {
            return ['pedidos' => [], 'truncada' => false, 'erro' => $erro];
        }

        return [
            'pedidos' => array_merge($esquerda['pedidos'], $direita['pedidos']),
            'truncada' => $esquerda['truncada'] || $direita['truncada'],
            'erro' => null,
        ];
    }

    /**
     * Nossa linha que provavelmente É este pedido, mas ficou sem o protocolo.
     *
     * O recorte é estreito de propósito: só pedido SEM protocolo, do mesmo documento, criado perto
     * da data da origem. Casar com folga aqui é pior que não casar — colaria um pedido pago a um
     * cliente que não o pediu.
     */
    private function candidatoLocal(array $linha): ?PesquisaPreviaPedido
    {
        $documento = $this->digitos($linha['documento'] ?? null);
        $data = $this->data($linha['pedidoEm'] ?? null);

        if ($documento === '' || $data === null) {
            return null;
        }

        return PesquisaPreviaPedido::query()
            ->whereNull('protocolo')
            ->where('documento', $documento)
            ->whereBetween('created_at', [$data->copy()->subDay(), $data->copy()->addDay()])
            ->orderBy('created_at')
            ->first();
    }

    /**
     * Motivo pelo qual este órfão já foi resolvido por um humano, ou `null` se ele é novo.
     *
     * A lista mora em `config/rpa.php` → `onr.orfaos_reconhecidos`, com o protocolo como chave e a
     * decisão escrita como valor. Ficar no config, e não numa tabela, é deliberado: são poucos, a
     * decisão é textual, e ela precisa ser lida por quem revisar o arquivo — uma linha de banco com
     * `ignorado = true` não conta por quê.
     */
    private function motivoReconhecido(string $protocolo): ?string
    {
        $motivo = (array) config('rpa.onr.orfaos_reconhecidos', []);

        return isset($motivo[$protocolo]) ? (string) $motivo[$protocolo] : null;
    }

    /** Status que ainda vale dinheiro ou entrega. Cancelado/vencido não bloqueia pedido novo. */
    private function vivo(?string $status): bool
    {
        $texto = mb_strtolower(trim((string) $status));

        if ($texto === '') {
            return true;
        }

        foreach (['cancelad', 'vencid', 'expirad', 'estornad'] as $morto) {
            if (str_contains($texto, $morto)) {
                return false;
            }
        }

        return true;
    }

    /** @param list<array<string,mixed>> $orfaos */
    private function avisarAdmins(array $orfaos): void
    {
        $admins = User::where('is_admin', true)->whereNotNull('email')->get();

        if ($admins->isEmpty()) {
            Log::error('Pesquisa Prévia: órfãos na origem e nenhum admin para avisar', ['orfaos' => $orfaos]);

            return;
        }

        // Fora de transação e em try/catch próprio: e-mail que falha não pode desfazer nem
        // interromper uma varredura de dinheiro que já leu tudo o que precisava.
        try {
            Notification::send($admins, new PesquisaPreviaOrfaAdmin($orfaos));
        } catch (\Throwable $e) {
            Log::error('Falha ao avisar admins de pedido órfão no PNB', [
                'erro' => $e->getMessage(),
                'orfaos' => $orfaos,
            ]);
        }
    }

    /** @return array<string,mixed> */
    private function resumo(array $linha): array
    {
        return [
            'documento' => $this->digitos($linha['documento'] ?? null),
            'nome' => $this->texto($linha['nome'] ?? null),
            'status' => $this->texto($linha['status'] ?? null),
            'valor' => $linha['valor'] ?? null,
            'pedido_em' => $this->texto($linha['pedidoEm'] ?? null),
            'slug' => $this->texto($linha['slug'] ?? null),
        ];
    }

    private function texto(mixed $valor): ?string
    {
        $texto = is_scalar($valor) ? trim((string) $valor) : '';

        return $texto === '' ? null : $texto;
    }

    private function digitos(mixed $valor): string
    {
        return preg_replace('/\D/', '', (string) ($valor ?? '')) ?? '';
    }

    private function data(mixed $valor): ?Carbon
    {
        $texto = $this->texto($valor);

        if ($texto === null) {
            return null;
        }

        try {
            return Carbon::parse($texto);
        } catch (\Throwable) {
            return null;
        }
    }
}
