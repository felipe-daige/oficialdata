<?php

namespace App\Console\Commands;

use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Services\Whatsapp\EvolutionWhatsappService;
use App\Support\TelefoneBr;
use App\Support\Whatsapp\ExtratorMensagem;
use App\Support\Whatsapp\ResolvedorContato;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Importa pra `whatsapp_conversas`/`whatsapp_mensagens` o que já existia na Evolution ANTES do
 * webhook existir — o número conectado em 2026-09-22 já vinha em uso (113 msgs/1.390
 * contatos/5 chats), e sem backfill o inbox nasce vazio mesmo com histórico real na origem.
 *
 * Idempotente: `updateOrCreate` por `(instance, remote_jid)` e `(conversa, remote_message_id)` —
 * rodar de novo só reconcilia (ex.: ack que chegou depois), nunca duplica.
 */
class ImportarHistoricoWhatsappCommand extends Command
{
    protected $signature = 'whatsapp:importar-historico {--max-paginas=5 : Páginas de mensagens por chat (findMessages pagina)}
        {--somente-nomes : Revisa nomes existentes pela agenda e mensagens recebidas, sem importar mensagens}
        {--aplicar : Grava a revisão de nomes; sem esta opção, apenas conta as correções}';

    protected $description = 'Importa chats e mensagens que já existiam na Evolution antes do webhook';

    public function handle(EvolutionWhatsappService $evolution): int
    {
        if ($this->option('somente-nomes')) {
            return $this->revisarNomes($evolution);
        }
        $instance = (string) config('services.evolution.instance');
        $maxPaginas = (int) $this->option('max-paginas');

        $chats = $evolution->buscarChats();
        $contatos = $evolution->buscarContatos();
        $fotos = $evolution->buscarFotosContatos();
        $this->info(count($chats).' chat(s) na origem, '.count($contatos).' contato(s) com nome.');

        $conversasNovas = 0;
        $mensagensImportadas = 0;

        foreach ($chats as $chat) {
            $remoteJid = (string) ($chat['remoteJid'] ?? '');

            if ($remoteJid === '' || $remoteJid === '0@s.whatsapp.net'
                || str_ends_with($remoteJid, '@g.us') || str_contains($remoteJid, 'broadcast')) {
                continue; // sistema (id "0" = avisos do próprio WhatsApp), grupo ou broadcast
            }

            // Chat `@lid` não traz o número; o gêmeo da agenda traz (ver resolverTelefoneDeLid).
            // Precisa vir ANTES do ResolvedorContato, que é quem casa cliente/participante por
            // telefone — resolver depois deixaria a conversa com número e sem vínculo.
            $telefone = EvolutionWhatsappService::jidTemTelefone($remoteJid)
                ? TelefoneBr::canonico(EvolutionWhatsappService::numeroDoJid($remoteJid))
                : $evolution->resolverTelefoneDeLid($remoteJid);

            // Contato salvo > pushName do chat: findChats só traz nome quando a ÚLTIMA mensagem
            // tem um, e "Você" quando essa última foi nossa — a agenda tem nome sempre que existe.
            $ultima = $chat['lastMessage'] ?? [];
            // O pushName do chat pode pertencer ao nosso agente. Só a mensagem recebida
            // identifica o contato; a agenda continua tendo preferência.
            $nomePerfil = $contatos[$remoteJid]
                ?? (empty($ultima['key']['fromMe']) ? ($ultima['pushName'] ?? null) : null);
            if ($nomePerfil === 'Você') {
                $nomePerfil = null;
            }

            $conversa = WhatsappConversa::where('instance', $instance)->where('remote_jid', $remoteJid)->first();

            if (! $conversa) {
                [$clienteId, $participanteId, $leadUserId] = ResolvedorContato::porTelefone($telefone);

                $conversa = WhatsappConversa::create([
                    'instance' => $instance,
                    'remote_jid' => $remoteJid,
                    'telefone_e164' => $telefone,
                    'nome_perfil' => $nomePerfil,
                    'foto_perfil_url' => $fotos[$remoteJid] ?? null,
                    'cliente_id' => $clienteId,
                    'participante_id' => $participanteId,
                    'lead_user_id' => $leadUserId,
                    'canal' => 'comercial',
                    'status' => 'aberta',
                ]);
                $conversasNovas++;
            } else {
                // Reconcilia sempre (não só quando null): a 1ª rodada de 2026-09-22 gravou o
                // fallback errado (pushName da última mensagem, que pra alguns chats é o próprio
                // dígito do jid) antes de `buscarContatos()` existir — precisa poder corrigir.
                $dados = array_filter([
                    'nome_perfil' => $nomePerfil,
                    'foto_perfil_url' => $fotos[$remoteJid] ?? null,
                    'telefone_e164' => $conversa->telefone_e164 ? null : $telefone,
                ]);

                if ($dados !== []) {
                    $conversa->update($dados);
                }
            }

            $registros = $evolution->buscarMensagens($remoteJid, $maxPaginas);
            $this->line("  {$remoteJid} ({$nomePerfil}): ".count($registros).' mensagem(ns)');

            foreach ($registros as $item) {
                if (empty($item['key']['id'])) {
                    continue;
                }

                $fromMe = (bool) ($item['key']['fromMe'] ?? false);
                $mensagemBruta = is_array($item['message'] ?? null) ? $item['message'] : [];
                $timestamp = (int) ($item['messageTimestamp'] ?? 0);

                $mensagem = WhatsappMensagem::updateOrCreate(
                    [
                        'whatsapp_conversa_id' => $conversa->id,
                        'remote_message_id' => $item['key']['id'],
                    ],
                    [
                        'direcao' => $fromMe ? 'enviada' : 'recebida',
                        'from_me' => $fromMe,
                        'tipo' => ExtratorMensagem::tipo($mensagemBruta),
                        'corpo' => ExtratorMensagem::texto($mensagemBruta),
                        'status_entrega' => isset($item['status']) ? strtolower((string) $item['status']) : null,
                        'payload' => $item,
                    ]
                );

                // updateOrCreate carimba created_at com AGORA — sobrescreve com a hora real do
                // histórico via query builder (não dispara o timestamp automático do Eloquent).
                if ($timestamp > 0) {
                    WhatsappMensagem::where('id', $mensagem->id)->update([
                        'created_at' => Carbon::createFromTimestamp($timestamp),
                    ]);
                }

                $mensagensImportadas++;
            }

            // `lastMessage` do chat é autoritativo pro preview/hora — não precisa derivar do loop.
            if ($last = ($chat['lastMessage'] ?? null)) {
                $lastMsg = is_array($last['message'] ?? null) ? $last['message'] : [];
                $lastTipo = ExtratorMensagem::tipo($lastMsg);
                $lastTimestamp = (int) ($last['messageTimestamp'] ?? 0);

                $conversa->update([
                    'ultima_mensagem_preview' => Str::limit(ExtratorMensagem::texto($lastMsg) ?? "[{$lastTipo}]", 120),
                    'ultima_mensagem_em' => $lastTimestamp > 0 ? Carbon::createFromTimestamp($lastTimestamp) : $conversa->ultima_mensagem_em,
                    'nao_lidas' => (int) ($chat['unreadCount'] ?? 0),
                ]);
            }
        }

        $this->info("Conversas novas: {$conversasNovas}. Mensagens importadas/reconciliadas: {$mensagensImportadas}.");

        return self::SUCCESS;
    }

    private function revisarNomes(EvolutionWhatsappService $evolution): int
    {
        $agenda = $evolution->buscarContatos();
        $alteradas = 0;
        foreach (WhatsappConversa::where('instance', config('services.evolution.instance'))->cursor() as $conversa) {
            $nome = trim((string) ($agenda[$conversa->remote_jid] ?? ''));
            if ($nome === '') {
                $mensagem = $conversa->mensagens()->where('from_me', false)
                    ->where('payload->key->fromMe', false)->whereNotNull('payload->pushName')
                    ->orderByDesc('created_at')->orderByDesc('id')->first();
                $nome = trim((string) ($mensagem?->payload['pushName'] ?? ''));
            }
            if ($nome === '' || $nome === 'Você' || $nome === $conversa->nome_perfil) {
                continue;
            }
            if ($this->option('aplicar')) {
                // Nunca altera o apelido escolhido pelo operador nem importa/envia mensagens.
                $conversa->update(['nome_perfil' => $nome]);
                \App\Http\Controllers\Dashboard\WhatsappController::bumpVersao($conversa->id);
            }
            $alteradas++;
        }
        $this->info(($this->option('aplicar') ? 'Nomes corrigidos: ' : 'Nomes a corrigir: ').$alteradas.'.');

        return self::SUCCESS;
    }
}
