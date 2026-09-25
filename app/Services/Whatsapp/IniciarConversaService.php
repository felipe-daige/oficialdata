<?php

namespace App\Services\Whatsapp;

use App\Models\ContatoMarketing;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Support\Whatsapp\ResolvedorContato;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A primeira mensagem — a abordagem que CRIA a conversa.
 *
 * Duas portas chegam aqui e a regra é uma só: o botão do painel de marketing
 * (`/app/whatsapp/lead/{id}/iniciar`, que já tem um cadastro de lead em mãos) e o modal "Nova
 * conversa" do próprio inbox (`/app/whatsapp/iniciar`, que só tem um número). Enquanto a regra
 * morava dentro do controller, abrir a segunda porta significava copiá-la — e duas cópias da
 * mesma invariante divergem na primeira mudança.
 *
 * 🔴 **Envia primeiro, grava depois.** A conversa nasce com o `key.remoteJid` que a Evolution
 * DEVOLVEU, nunca com um jid montado aqui: a origem normaliza nono dígito e `@lid`, e um jid
 * inventado criaria uma conversa órfã que o webhook jamais casaria — estourando a unique
 * `(instance, remote_jid)` na primeira mensagem recebida. Envio não confirmado não grava nada:
 * zero linhas, o mesmo efeito de nunca ter clicado.
 */
class IniciarConversaService
{
    public function __construct(private readonly EvolutionWhatsappService $evolution) {}

    /**
     * A conversa que já existe com esta pessoa, ou `null`.
     *
     * 🔴 **É a guarda contra mandar a boas-vindas duas vezes** — bug de produção de 2026-09-24, em
     * que o lead 582 recebeu a MESMA mensagem às 20:30:57 e às 20:30:59. A causa não foi clique
     * duplo: o primeiro POST já tinha terminado (1,39s) quando o segundo saiu. Foi clicar, achar
     * que não foi, e clicar de novo — e contra isso trava de botão e mutex não valem nada, porque
     * não há concorrência nenhuma. O que resolve é o ESTADO: quem já tem conversa já foi abordado,
     * e "iniciar" deixou de ser a operação certa para ela.
     *
     * Vive aqui, e não em cada controller, porque as duas portas ({@see
     * \App\Http\Controllers\Dashboard\WhatsappController::iniciar()} e `iniciarComLead()`) têm a
     * mesma regra e respostas diferentes — a regra é uma, a resposta é de quem chamou.
     *
     * Casa por lead E por telefone: o rascunho de lead conhece o id, o modal conhece só o número,
     * e a mesma pessoa pode ter chegado por qualquer um dos dois.
     */
    public function conversaJaExiste(?string $telefone, ?int $leadId = null): ?WhatsappConversa
    {
        return WhatsappConversa::query()
            ->where(function ($q) use ($telefone, $leadId) {
                if ($leadId !== null) {
                    $q->orWhere('lead_user_id', $leadId);
                }
                if (filled($telefone)) {
                    $q->orWhere('telefone_e164', $telefone);
                }
            })
            // Sem nenhum dos dois o `where` fica vazio e devolveria a primeira conversa da base.
            ->when($leadId === null && blank($telefone), fn ($q) => $q->whereRaw('1 = 0'))
            ->first();
    }

    /**
     * @param  string  $telefone  já canônico (`TelefoneBr::canonico`), validado por quem chama
     * @param  ?int  $leadExplicito  o lead que o CLIQUE indicou; vence o resolvido por telefone,
     *                               que só poderia discordar de quem apertou o botão
     * @param  ?string  $nomeCadastro  nome vindo do cadastro, usado só se o WhatsApp não tiver um
     * @param  ?string  $apelido  o "salvar contato": nome escrito à mão pelo agente
     *
     * @throws EnvioWhatsappException quando a origem recusa ou não confirma o envio
     */
    public function iniciar(
        string $telefone,
        string $corpo,
        User $ator,
        ?int $leadExplicito = null,
        ?string $nomeCadastro = null,
        ?string $apelido = null,
    ): WhatsappConversa {
        $resposta = $this->evolution->enviarTexto($telefone, $corpo);

        $remoteJid = $resposta['key']['remoteJid'] ?? null;
        $remoteMessageId = $resposta['key']['id'];

        if (! is_string($remoteJid) || $remoteJid === '') {
            throw EnvioWhatsappException::semConfirmacao();
        }

        return DB::transaction(function () use (
            $telefone, $corpo, $ator, $leadExplicito, $nomeCadastro, $apelido, $resposta, $remoteJid, $remoteMessageId
        ) {
            $conversa = WhatsappConversa::firstOrNew([
                'instance' => (string) config('services.evolution.instance'),
                'remote_jid' => $remoteJid,
            ]);

            // Guardado ANTES do `save()`, que apaga `exists = false`: é o que decide se esta
            // chamada é uma abordagem nova ou só mais uma mensagem numa conversa que já existia.
            $nasceuAgora = ! $conversa->exists;

            if ($nasceuAgora) {
                [$clienteId, $participanteId, $leadResolvido] = ResolvedorContato::porTelefone($telefone);
                $conversa->cliente_id = $clienteId;
                $conversa->participante_id = $participanteId;
                $conversa->lead_user_id = $leadExplicito ?? $leadResolvido;
                $conversa->canal = 'comercial';
                $conversa->status = 'aberta';
                // Explícito, e não pelo default do banco: sem isto o objeto recém-criado fica com
                // `nao_lidas` NULL em memória e o update seguinte grava NULL numa coluna NOT NULL.
                $conversa->nao_lidas = 0;
            } elseif ($leadExplicito !== null) {
                // Conversa que nasceu pelo webhook antes de alguém clicar no botão: carimba o
                // vínculo agora. Sem `leadExplicito` não se mexe — o que está gravado é mais
                // confiável que uma resolução por telefone feita de novo.
                $conversa->lead_user_id = $leadExplicito;
            }

            $conversa->telefone_e164 = $telefone;
            // O nome que a pessoa usa no WhatsApp vence o do cadastro; só preenchemos o vazio.
            $conversa->nome_perfil = $conversa->nome_perfil ?: ($nomeCadastro ?: null);
            // O apelido escrito à mão vence tudo na tela, então só entra quando o agente escreveu
            // um agora — uma chamada sem apelido nunca apaga o que já estava anotado.
            $conversa->apelido = filled($apelido) ? $apelido : $conversa->apelido;
            // Claim implícito, igual ao `enviar`: quem fala assume. Conversa com dono não é roubada.
            $conversa->atribuido_a = $conversa->atribuido_a ?: $ator->id;
            $conversa->ultima_mensagem_preview = Str::limit($corpo, 120);
            $conversa->ultima_mensagem_em = now();
            $conversa->save();

            WhatsappMensagem::create([
                'whatsapp_conversa_id' => $conversa->id,
                'remote_message_id' => $remoteMessageId,
                'direcao' => 'enviada',
                'from_me' => true,
                'tipo' => 'text',
                'corpo' => $corpo,
                'enviada_por' => $ator->id,
                'status_entrega' => 'enviada',
                'payload' => $resposta,
            ]);

            // 🔴 Auto-registro da ABORDAGEM, não da mensagem — por isso preso ao `$nasceuAgora`, e
            // não ao lado da mensagem. Fora dele, um POST repetido (corrida com o redirect, ou
            // requisição direta) escreveria uma linha por mensagem enviada, e a fila de "quem já
            // foi abordado" — a única razão de `contatos_marketing` existir — passaria a contar
            // mensagens. Número que não é de lead nenhum não registra nada: `user_id` é FK
            // obrigatória para `users`, e inventar cadastro para poder registrar encheria a base
            // de leads falsos.
            if ($nasceuAgora && $conversa->lead_user_id !== null) {
                ContatoMarketing::create([
                    'user_id' => $conversa->lead_user_id,
                    'autor_id' => $ator->id,
                    'canal' => 'whatsapp',
                    'resultado' => 'pendente',
                    'anotacao' => null,
                    'contatado_em' => now(),
                    'proximo_contato_em' => null,
                ]);
            }

            return $conversa;
        });
    }
}
