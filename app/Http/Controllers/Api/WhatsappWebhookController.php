<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\WhatsappController;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Services\Whatsapp\EvolutionWhatsappService;
use App\Support\TelefoneBr;
use App\Support\Whatsapp\ExtratorMensagem;
use App\Support\Whatsapp\ResolvedorContato;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Webhook da Evolution API — `docs/plataforma/whatsapp.md`.
 *
 * Sem auth de sessão (a Evolution não é um usuário logado): o segredo vai NO PATH
 * (`/api/whatsapp/webhook/{secret}`), mesmo padrão do feed `.ics` de vigilância — token opaco,
 * comparado com `hash_equals`. 404 genérico em vez de 401/403 pra não anunciar que a rota existe.
 *
 * Eventos tratados: `messages.upsert` (mensagem nova, enviada ou recebida) e `messages.update`
 * (ack de entrega/leitura). `connection.update` chega mas não é persistido ainda — ver backlog.
 */
class WhatsappWebhookController extends Controller
{
    /** Progresso de entrega de uma mensagem enviada; status fora da lista segue gravando como antes. */
    private const ORDEM_STATUS = ['enviada' => 0, 'server_ack' => 1, 'delivery_ack' => 2, 'read' => 3, 'played' => 4];

    private ?User $dono = null;

    private bool $donoResolvido = false;

    public function __invoke(Request $request, string $secret): JsonResponse
    {
        if (! hash_equals((string) config('services.evolution.webhook_secret'), $secret)) {
            abort(404);
        }

        $evento = (string) $request->input('event', '');
        $instance = (string) $request->input('instance', '');
        $data = $request->input('data');

        match ($evento) {
            'messages.upsert' => $this->tratarMensagem($instance, is_array($data) ? $data : []),
            'messages.update' => $this->tratarAtualizacaoStatus(is_array($data) ? $data : []),
            default => null,
        };

        return response()->json(['status' => 'ok']);
    }

    private function tratarMensagem(string $instance, array $data): void
    {
        $itens = array_is_list($data) ? $data : [$data];

        foreach ($itens as $item) {
            if (! is_array($item) || empty($item['key']['id'])) {
                continue;
            }

            $remoteJid = (string) ($item['key']['remoteJid'] ?? '');
            if ($remoteJid === '' || str_ends_with($remoteJid, '@g.us') || str_contains($remoteJid, 'broadcast')) {
                continue; // grupo ou status — fora de escopo do inbox 1:1
            }

            $fromMe = (bool) ($item['key']['fromMe'] ?? false);
            $telefone = EvolutionWhatsappService::jidTemTelefone($remoteJid)
                ? TelefoneBr::canonico(EvolutionWhatsappService::numeroDoJid($remoteJid))
                : null;
            $mensagemBruta = is_array($item['message'] ?? null) ? $item['message'] : [];

            $conversa = $this->localizarOuCriarConversa($instance, $remoteJid, $telefone, $item);

            $corpo = ExtratorMensagem::texto($mensagemBruta);
            $tipo = ExtratorMensagem::tipo($mensagemBruta);

            $mensagem = WhatsappMensagem::updateOrCreate(
                [
                    'whatsapp_conversa_id' => $conversa->id,
                    'remote_message_id' => $item['key']['id'],
                ],
                [
                    'direcao' => $fromMe ? 'enviada' : 'recebida',
                    'from_me' => $fromMe,
                    'tipo' => $tipo,
                    'corpo' => $corpo,
                    'payload' => $item,
                ]
            );

            $dadosConversa = [
                // pushName de fromMe identifica NOSSO operador, não o interlocutor.
                'nome_perfil' => ! $fromMe && filled($item['pushName'] ?? null)
                    ? trim($item['pushName']) : $conversa->nome_perfil,
                'ultima_mensagem_preview' => Str::limit($corpo ?? "[{$tipo}]", 120),
                'ultima_mensagem_em' => now(),
                'nao_lidas' => $fromMe ? $conversa->nao_lidas : $conversa->nao_lidas + 1,
            ];

            // Resposta dada pelo APARELHO (Baileys convive com o app oficial): chega como
            // `fromMe` sem ter passado pelo painel, então `enviada_por` está vazio e a conversa
            // ficaria "sem dono" mesmo tendo sido atendida. `wasRecentlyCreated` separa isso do
            // eco da mensagem que o painel acabou de gravar — aquela já tem autor e dono.
            $dono = $fromMe && $mensagem->wasRecentlyCreated && $mensagem->enviada_por === null
                ? $this->donoDoAparelho()
                : null;

            if ($dono !== null) {
                $mensagem->update(['enviada_por' => $dono->id]);

                // Conversa com dono não é roubada: quem assumiu no painel continua responsável.
                if ($conversa->atribuido_a === null) {
                    $dadosConversa['atribuido_a'] = $dono->id;
                }
            }

            $conversa->update($dadosConversa);

            WhatsappController::bumpVersao($conversa->id);

            // Leitura da matrícula para a Ficha: desligada por padrão, e nunca derruba o inbox.
            rescue(fn () => app(\App\Services\Whatsapp\RepasseLeituraFicha::class)->avaliar($conversa, $mensagem, $mensagemBruta));
        }
    }

    /**
     * Quem está com o aparelho (`services.evolution.dono_telefone_email`). Resolvido uma vez por
     * request — um lote de `messages.upsert` traz várias mensagens e não vale uma query por item.
     * E-mail sem usuário correspondente devolve `null`: o inbox segue funcionando sem atribuição,
     * que é o comportamento de antes desta regra.
     */
    private function donoDoAparelho(): ?User
    {
        if ($this->donoResolvido) {
            return $this->dono;
        }

        $this->donoResolvido = true;
        $email = (string) config('services.evolution.dono_telefone_email');

        if ($email !== '') {
            $this->dono = User::where('email', $email)->first();
        }

        return $this->dono;
    }

    private function tratarAtualizacaoStatus(array $data): void
    {
        $itens = array_is_list($data) ? $data : [$data];

        foreach ($itens as $item) {
            if (! is_array($item)) {
                continue;
            }

            $remoteMessageId = $item['keyId'] ?? ($item['key']['id'] ?? null);
            if (! $remoteMessageId) {
                continue;
            }

            $status = strtoupper((string) ($item['status'] ?? ($item['update']['status'] ?? '')));
            if ($status === '') {
                continue;
            }

            $mensagem = WhatsappMensagem::where('remote_message_id', $remoteMessageId)->first();
            if (! $mensagem) {
                continue; // ack de mensagem que ainda não vimos no upsert — ignora
            }

            // A Evolution entrega os acks fora de ordem: o SERVER_ACK chegava depois do
            // DELIVERY_ACK/READ e a bolha voltava para um tique (27/10/2026). Só avança.
            $atual = self::ORDEM_STATUS[(string) $mensagem->status_entrega] ?? null;
            $novo = self::ORDEM_STATUS[strtolower($status)] ?? null;
            if ($atual !== null && $novo !== null && $novo <= $atual) {
                continue;
            }

            $dados = ['status_entrega' => strtolower($status)];
            if (str_contains($status, 'READ')) {
                $dados['lida_em'] = now();
            }
            if (str_contains($status, 'DELIVERY')) {
                $dados['entregue_em'] = now();
            }

            $mensagem->update($dados);

            WhatsappController::bumpVersao($mensagem->whatsapp_conversa_id);
        }
    }

    private function localizarOuCriarConversa(string $instance, string $remoteJid, ?string $telefone, array $item): WhatsappConversa
    {
        $conversa = WhatsappConversa::where('instance', $instance)
            ->where('remote_jid', $remoteJid)
            ->first();

        if ($conversa) {
            return $conversa;
        }

        $nomePerfil = empty($item['key']['fromMe']) ? ($item['pushName'] ?? null) : null;
        $fotoPerfilUrl = null;

        // Best-effort: pushName só vem quando a Evolution já viu esse contato antes. fetchProfile
        // busca na hora — cobre o contato que chega de primeira sem pushName E dá a foto de cara
        // (sem ela, o modal de perfil nasceria vazio até o agente abrir uma vez). Falha de rede
        // aqui NUNCA pode perder a mensagem que já chegou — só loga e segue sem nome/foto.
        try {
            $evolution = app(EvolutionWhatsappService::class);
            $perfil = $evolution->buscarPerfil($remoteJid);
            $nomePerfil = $nomePerfil ?: ($perfil['nome'] ?? null);
            $fotoPerfilUrl = $perfil['foto_url'] ?? null;

            // Conversa `@lid` chega sem telefone; a agenda costuma ter a mesma pessoa num
            // registro de jid clássico. Achando aqui, a conversa já nasce vinculada ao cadastro
            // em vez de ficar órfã até alguém abrir o modal de perfil.
            $telefone = $telefone ?: $evolution->resolverTelefoneDeLid($remoteJid);
        } catch (Throwable $e) {
            Log::warning('WhatsappWebhookController: falha ao enriquecer perfil na criação da conversa', [
                'remote_jid' => $remoteJid,
                'erro' => $e->getMessage(),
            ]);
        }

        [$clienteId, $participanteId, $leadUserId] = ResolvedorContato::porTelefone($telefone);

        return WhatsappConversa::create([
            'instance' => $instance,
            'remote_jid' => $remoteJid,
            'telefone_e164' => $telefone,
            'nome_perfil' => $nomePerfil,
            'foto_perfil_url' => $fotoPerfilUrl,
            'cliente_id' => $clienteId,
            'participante_id' => $participanteId,
            'lead_user_id' => $leadUserId,
            'canal' => 'comercial',
            'status' => 'aberta',
            // Explícito, e não pelo default do banco: sem isto o objeto recém-criado fica com
            // `nao_lidas` NULL em memória e o update seguinte grava NULL numa coluna NOT NULL —
            // 500 no webhook e mensagem perdida. Só aparecia quando a conversa nasce de uma
            // mensagem NOSSA (resposta dada pelo aparelho a um número novo), porque aí o
            // contador não passa pelo `+ 1` que mascarava o NULL.
            'nao_lidas' => 0,
        ]);
    }
}
