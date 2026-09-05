<?php

namespace App\Services\Consultas\Inbox;

use App\Models\CertidaoEmailQuarentena;
use App\Models\CertidaoPedido;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\ComprovanteArquivador;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;

/**
 * Ingestão dos e-mails da caixa de sistema (trilha 2 etapas): valida remetente → casa com um
 * CertidaoPedido aberto (entrega=email) → extrai veredito + PDF → finaliza pelo caminho comum.
 * Sem match / remetente não-permitido / ambiguidade → QUARENTENA (revisão manual; nunca chuta).
 *
 * Neutro ao transporte: recebe DTOs `EmailRecebido` (o `InboxReader` os produz). Toda a lógica
 * testável sem IMAP real. docs/verticais/advocacia/certidoes.md.
 */
class CertidaoEmailIngestor
{
    public function __construct(
        private CertidaoPedidoService $pedidos,
        private ComprovanteArquivador $arquivador,
    ) {}

    /**
     * Processa um e-mail. Desfechos: 'finalizado' | 'quarentena' (fila do operador) |
     * 'arquivado' (recusado sem PDF anexo: registrado já resolvido, fora da fila) | 'ignorado'.
     * Idempotente: message_id já em quarentena ou pedido já baixado não reprocessa.
     */
    public function processar(EmailRecebido $email): string
    {
        // Idempotência: mesmo message_id já quarentenado → ignora (o reader não deveria reentregar,
        // mas uma re-leitura da caixa não pode duplicar).
        if ($email->messageId !== '' && CertidaoEmailQuarentena::where('message_id', $email->messageId)->exists()) {
            return 'ignorado';
        }

        // 1. Endereço de DESTINO do catch-all (`certidoes-<hash>@`, um por pedido — §3 da spec).
        //
        // 🔴 O catch-all faz o domínio aceitar e-mail para endereço inexistente, então spam passa a
        // cair na caixa da máquina. Sem este filtro ele viraria fila de quarentena — repetindo o
        // problema de 2026-08-12, em que resposta humana escondia a falha real. Endereço que não é
        // de nenhum pedido conhecido é IGNORADO, sem virar linha.
        $subEndereco = $email->subEnderecoPedido();
        $pedidoDoEndereco = null;
        if ($subEndereco !== '') {
            $pedidoDoEndereco = $this->pedidoPorEndereco($subEndereco);
            if ($pedidoDoEndereco === null) {
                return 'ignorado';
            }

            // Pedido de PROTOCOLO (TJSP e afins): quem entrega o PDF é a etapa 2 paga, não esta
            // cópia de cortesia do tribunal. Finalizar por aqui atropelaria a máquina de estados —
            // o pedido seguiria sendo pollado, ou seria fechado sem o documento que já foi pago.
            if (! $pedidoDoEndereco->entregaPorEmail()) {
                return 'ignorado';
            }
        }

        // 2. Remetente na allowlist de domínios dos tribunais.
        if (! $this->remetentePermitido($email)) {
            return $this->quarentenar($email, CertidaoEmailQuarentena::MOTIVO_REMETENTE);
        }

        // 3. Casa com pedido(s) aberto(s) entrega=email. O endereço de destino, quando existe, é a
        // correlação mais forte que há: não depende de o tribunal ecoar protocolo nem documento.
        $candidatos = $pedidoDoEndereco !== null
            ? collect([$pedidoDoEndereco])
            : $this->candidatos($email);
        if ($candidatos->isEmpty()) {
            return $this->quarentenar($email, CertidaoEmailQuarentena::MOTIVO_SEM_MATCH);
        }
        if ($candidatos->count() > 1) {
            // Ambiguidade: nunca chuta qual pedido. Revisão manual.
            return $this->quarentenar($email, CertidaoEmailQuarentena::MOTIVO_AMBIGUO);
        }

        /** @var CertidaoPedido $pedido */
        $pedido = $candidatos->first();

        // 4. PDF anexo é o comprovante. Sem PDF não dá pra finalizar (o veredito real vem no doc) —
        // quarentena p/ revisão (pode ser um e-mail intermediário do tribunal, ex.: "recebemos").
        $pdf = $email->primeiroPdf();
        if ($pdf === null || ($pdf['conteudo'] ?? '') === '') {
            return $this->quarentenar($email, CertidaoEmailQuarentena::MOTIVO_SEM_MATCH);
        }

        // 5. Veredito extraído do texto (assunto/corpo). Conservador: só marca Positiva com sinal
        // FORTE de constar feito; senão Negativa (o padrão das certidões é "nada consta"). O PDF é a
        // prova — o status textual é a leitura rápida do card.
        $bloco = $this->extrairBloco($email);

        $this->pedidos->finalizarPorEmail($pedido, $bloco, (string) $pdf['conteudo']);

        return 'finalizado';
    }

    /**
     * Pedido ABERTO dono do endereço de destino. O endereço é gravado na etapa 1
     * (`correlacao.email_envio`, por `App\Support\EmailPedidoCertidao`) e nunca recalculado —
     * por isso ele identifica o pedido sozinho, mesmo que o tribunal não cite protocolo nem CPF.
     */
    private function pedidoPorEndereco(string $endereco): ?CertidaoPedido
    {
        return CertidaoPedido::whereIn('estado', CertidaoPedido::ABERTOS)
            ->where('correlacao->email_envio', $endereco)
            ->orderByDesc('solicitado_em')
            ->first();
    }

    private function remetentePermitido(EmailRecebido $email): bool
    {
        $allow = array_map('strtolower', (array) config('consultas.inbox.remetentes_permitidos', []));
        if ($allow === []) {
            // Allowlist vazia = trava fechada (não abre a porta a qualquer remetente): sem domínios
            // configurados, nada é aceito — só quarentena. Segurança por padrão.
            return false;
        }

        $dominio = $email->dominioRemetente();

        foreach ($allow as $permitido) {
            if ($dominio === $permitido || str_ends_with($dominio, '.'.$permitido)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pedidos abertos entrega=email compatíveis com o e-mail. Casamento por PROTOCOLO (mais forte)
     * quando presente no texto; senão por DOCUMENTO (CNPJ/CPF) achado no texto. Recência ordena.
     *
     * @return \Illuminate\Support\Collection<int, CertidaoPedido>
     */
    private function candidatos(EmailRecebido $email): \Illuminate\Support\Collection
    {
        $texto = $email->textoBusca();
        $abertos = CertidaoPedido::where('entrega', CertidaoPedido::ENTREGA_EMAIL)
            ->whereIn('estado', CertidaoPedido::ABERTOS)
            ->orderByDesc('solicitado_em')
            ->get();

        // 1ª tentativa: protocolo da correlação aparece no texto (match forte, desambigua).
        $porProtocolo = $abertos->filter(function (CertidaoPedido $p) use ($texto) {
            $protocolo = strtolower(trim((string) ($p->correlacao['protocolo'] ?? '')));

            return $protocolo !== '' && str_contains($texto, $protocolo);
        });
        if ($porProtocolo->isNotEmpty()) {
            return $porProtocolo->values();
        }

        // 2ª: documento (CNPJ/CPF só-dígitos) do pedido aparece no texto — normaliza o texto p/
        // dígitos porque o tribunal pode formatar (00.000.000/0000-00).
        $digitos = preg_replace('/\D/', '', $texto);

        return $abertos->filter(function (CertidaoPedido $p) use ($digitos) {
            $doc = Documento::normalizar((string) $p->alvo_documento);

            return $doc !== '' && str_contains((string) $digitos, $doc);
        })->values();
    }

    /** Veredito textual (leitura rápida do card). O PDF anexo é a prova real. */
    private function extrairBloco(EmailRecebido $email): array
    {
        $texto = $email->textoBusca();
        // Sinais FORTES de que constam feitos (certidão positiva). Conservador: na ausência, o
        // padrão é "nada consta" = Negativa (regular), que é o caso dominante.
        $positiva = str_contains($texto, 'consta a')       // "consta a existência"
            || str_contains($texto, 'positiva')
            || str_contains($texto, 'com anotacao')
            || str_contains($texto, 'com registro');

        return [
            'status' => $positiva ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $positiva,
            'mensagem' => 'Certidão recebida por e-mail do tribunal e arquivada.',
        ];
    }

    /**
     * Registra o e-mail que não casou. Retorna 'quarentena' (entrou na fila do operador) ou
     * 'arquivado' (registrado já resolvido, fora da fila).
     *
     * **Sem PDF anexo não vira fila.** A única ação possível na revisão é casar o PDF com um pedido
     * pago; um e-mail sem anexo não tem o que casar nem o que arquivar em Meus Arquivos. Antes
     * disso, todo aviso intermediário do tribunal ("Pedido de Certidão Aceito") e todo remetente
     * fora da allowlist entravam na fila — a quarentena de produção chegou a 18 pendentes com ZERO
     * anexos, e um badge vermelho que nunca zera ensina o operador a ignorar o badge.
     *
     * A linha continua sendo gravada (evidência de que o e-mail chegou e por quê foi recusado),
     * só que já resolvida: aparece no histórico, não na fila.
     */
    private function quarentenar(EmailRecebido $email, string $motivo): string
    {
        $anexoPath = null;
        $pdf = $email->primeiroPdf();
        if ($pdf !== null && ($pdf['conteudo'] ?? '') !== '') {
            // Guarda o PDF p/ o revisor conferir (user 0 = sistema; fica fora de Meus Arquivos de
            // qualquer usuário até a resolução manual).
            $arq = $this->arquivador->arquivarBytes(
                (string) $pdf['conteudo'], 0, 'pdf',
                ComprovanteArquivador::rotuloFonte('quarentena', ''),
            );
            $anexoPath = $arq['path'] ?? null;
        }

        $acionavel = $anexoPath !== null;

        CertidaoEmailQuarentena::create([
            'message_id' => $email->messageId ?: null,
            'remetente' => $email->remetente,
            'assunto' => mb_substr($email->assunto, 0, 500),
            'resumo' => mb_substr($email->corpo, 0, 1000),
            'anexo_path' => $anexoPath,
            'motivo' => $acionavel ? $motivo : CertidaoEmailQuarentena::MOTIVO_SEM_ANEXO,
            'recebido_em' => $email->recebidoEm ?? now(),
            'resolvido_em' => $acionavel ? null : now(),
        ]);

        Log::info($acionavel ? 'Certidão e-mail em quarentena' : 'Certidão e-mail arquivado sem anexo', [
            'motivo' => $motivo,
            'remetente' => $email->remetente,
            'assunto' => $email->assunto,
            'acionavel' => $acionavel,
        ]);

        return $acionavel ? 'quarentena' : 'arquivado';
    }
}
