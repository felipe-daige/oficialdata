<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WhatsappConversa;
use App\Models\WhatsappMensagem;
use App\Models\WhatsappRespostaRapida;
use App\Rules\TelefoneBr as RegraTelefoneBr;
use App\Services\Marketing\MarketingClientesService;
use App\Services\Marketing\MensagensMarketing;
use App\Services\Whatsapp\BuscaContatosService;
use App\Services\Whatsapp\EnvioWhatsappException;
use App\Services\Whatsapp\EvolutionWhatsappService;
use App\Services\Whatsapp\IniciarConversaService;
use App\Support\AccountContext;
use App\Support\TelefoneBr;
use App\Support\Whatsapp\CatalogoMidia;
use App\Support\Whatsapp\ExtratorMensagem;
use App\Support\Whatsapp\ResolvedorContato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Inbox de WhatsApp (`/app/whatsapp`) — chat ao vivo, painel do agente.
 *
 * Gate: `EnsureWhatsappAcesso` na rota (`User::podeAcessarWhatsapp()`). Fundação em
 * `docs/plataforma/whatsapp.md`. Tempo real é SSE (`stream`), mesmo padrão de
 * `ConsultaController::streamProgresso` — não WebSocket.
 */
class WhatsappController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    private const CACHE_VERSAO = 'whatsapp:inbox:versao';

    /**
     * Teto do anexo, em KB. O WhatsApp aceita ~100 MB em documento, mas o arquivo atravessa o PHP
     * inteiro em memória (base64 infla 33%), e `upload_max_filesize`/`post_max_size` do PHP-FPM
     * cortariam antes de qualquer regra nossa — 64 MB é o que passa nos dois lados com folga.
     */
    private const MAX_UPLOAD_KB = 65536;

    public function index(Request $request)
    {
        $view = 'autenticado.whatsapp.index';

        $filtro = (string) $request->query('filtro', 'todas');
        $q = trim((string) $request->query('q', ''));

        $conversas = $this->listaConversas($filtro, $q);

        // Abordagem vinda do painel de marketing. Resolvida ANTES da seleção normal: se a pessoa
        // já tem conversa, o lugar dela é a thread real, não um rascunho paralelo.
        $rascunho = $this->rascunhoDeLead($request);

        if ($rascunho instanceof RedirectResponse) {
            return $rascunho;
        }

        $conversaSelecionada = null;
        $mensagens = collect();
        $conversaId = $request->query('conversa');

        if ($conversaId) {
            $conversaSelecionada = WhatsappConversa::find($conversaId);
        }
        // Com rascunho aberto a lista NÃO escolhe ninguém por baixo: a thread pertence ao lead
        // que ainda não escreveu, e cair na conversa de outra pessoa mandaria a mensagem errada.
        if (! $conversaSelecionada && $rascunho === null) {
            $conversaSelecionada = $conversas->first();
        }
        if ($conversaSelecionada) {
            $mensagens = $conversaSelecionada->mensagens()->orderBy('created_at')->limit(200)->get();
        }

        $data = [
            'conversas' => $conversas,
            'conversaSelecionada' => $conversaSelecionada,
            'mensagens' => $mensagens,
            'filtro' => $filtro,
            'q' => $q,
            'respostasRapidas' => $this->respostasRapidasDoAgente(),
            'contagens' => $this->contagensPorFiltro(),
            'rascunho' => $rascunho,
            'painelLead' => $this->painelLead($conversaSelecionada),
            // Qual painel abre no MOBILE (um por vez). `?conversa=` na URL é escolha de quem
            // clicou ou de quem recebeu o link; sem ele, `$conversaSelecionada` é só o primeiro da
            // lista por conveniência do desktop — abrir direto naquela thread no celular seria
            // pôr a pessoa dentro de uma conversa que ela não escolheu. Rascunho de abordagem
            // (`?lead=`) também é escolha explícita: veio de um clique no painel de marketing.
            'conversaExplicita' => (int) $request->query('conversa', 0) > 0 || $rascunho !== null,
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Quem está operando de fato. Em impersonação o dono da conta e o ator são pessoas
     * diferentes, e quem responde no chat é sempre o ator.
     */
    private function ator(): ?User
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->actor() : Auth::user();
    }

    /**
     * Busca do modal "Nova conversa" — conversas, agenda do aparelho e base.
     *
     * A base (lead, cliente, participante) é gateada por `podeAcessarMarketing()` e não pelo gate
     * da rota: quem entra só por `whatsapp_agentes` conversa pelo inbox mas não varre cadastro.
     * Regra e fontes em {@see BuscaContatosService}.
     */
    public function contatos(Request $request, BuscaContatosService $busca)
    {
        return response()->json([
            'contatos' => $busca->buscar(
                (string) $request->query('q', ''),
                (bool) $this->ator()?->podeAcessarMarketing(),
            ),
        ]);
    }

    /**
     * A ficha de marketing do lead desta conversa, ou `null`.
     *
     * 🔴 **Gate próprio, não herdado da rota.** `EnsureWhatsappAcesso` é mais largo que
     * `EnsureMarketing` — cobre override por `whatsapp_agentes` —, então agente liberado fora do
     * padrão admin/marketing entra no inbox e NÃO pode ver ficha de lead. E os dados saem sempre
     * da projeção fechada do `MarketingClientesService`, nunca de `User::find()`.
     *
     * @return array{cliente: object, perfilDeclarado: array, historico: \Illuminate\Support\Collection, modelos: array}|null
     */
    private function painelLead(?WhatsappConversa $conversa): ?array
    {
        if ($conversa?->lead_user_id === null) {
            return null;
        }

        if (! $this->ator()?->podeAcessarMarketing()) {
            return null;
        }

        $clientes = app(MarketingClientesService::class);
        $cadastro = $clientes->cliente((int) $conversa->lead_user_id);

        if ($cadastro === null) {
            return null;
        }

        return [
            'cliente' => $cadastro,
            'perfilDeclarado' => $clientes->perfilDeclarado($cadastro),
            'historico' => $clientes->historico((int) $conversa->lead_user_id),
            // A moldura da thread (`whatsapp/partials/painel-lead.blade.php`) sempre passa
            // `origem="whatsapp"`, e o componente esconde o bloco de ações — inclusive o
            // `$primeiroModelo` — justo para essa origem. Montar os modelos aqui gastaria trabalho
            // (um `paraCliente()` inteiro) em CADA troca de conversa e em cada tick de SSE que abre
            // `mensagens()`, para um valor que a view nunca desenha.
            'modelos' => [],
        ];
    }

    /**
     * Respostas rápidas visíveis ao agente, com `{nome}` já trocado pelo PRIMEIRO NOME de quem
     * está atendendo.
     *
     * O texto é global (`user_id = null`) e a assinatura é de cada um — resolver aqui, e não no
     * JS, mantém a regra num lugar só e faz o agente ler no dropdown exatamente o que vai enviar.
     * É o ATOR que assina, nunca o dono da conta: quem responde é quem está na conversa.
     *
     * @return \Illuminate\Support\Collection<int, WhatsappRespostaRapida>
     */
    private function respostasRapidasDoAgente(): \Illuminate\Support\Collection
    {
        $ator = $this->ator();
        $primeiroNome = Str::before(trim((string) ($ator?->name ?? '')), ' ');

        return WhatsappRespostaRapida::where('user_id', Auth::id())
            ->orWhereNull('user_id')
            ->orderBy('ordem')
            ->get()
            ->each(function (WhatsappRespostaRapida $r) use ($primeiroNome) {
                // Sem nome no cadastro o `{nome}` cru iria para o cliente — "a equipe" é o texto
                // que sobra de pé na frase ("Aqui é a equipe, da equipe OficialData" não acontece
                // porque a frase padrão diz "Aqui é {nome}, da equipe OficialData").
                $r->corpo = str_replace('{nome}', $primeiroNome !== '' ? $primeiroNome : 'a equipe', (string) $r->corpo);
            });
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, WhatsappConversa> */
    private function listaConversas(string $filtro, string $q): \Illuminate\Database\Eloquent\Collection
    {
        $query = WhatsappConversa::query()->with('atribuidoA')->orderByDesc('ultima_mensagem_em');

        match ($filtro) {
            // Resolvida fora daqui de propósito: "Minhas" é a fila de quem atende, e conversa
            // encerrada tem aba própria. Sem isso o contador da aba crescia para sempre.
            'minhas' => $query->where('atribuido_a', Auth::id())->where('status', '!=', 'resolvida'),
            'sem_dono' => $query->whereNull('atribuido_a')->where('status', '!=', 'resolvida'),
            'resolvidas' => $query->where('status', 'resolvida'),
            default => $query->where('status', '!=', 'resolvida'),
        };

        if ($q !== '') {
            $digitos = preg_replace('/\D/', '', $q) ?? '';
            $query->where(function ($sub) use ($q, $digitos) {
                // Apelido junto: é por ele que o agente chama o contato `@lid` que não tem nome
                // no WhatsApp, então buscar só por `nome_perfil` não acharia justamente esses.
                $sub->where('nome_perfil', 'ILIKE', "%{$q}%")
                    ->orWhere('apelido', 'ILIKE', "%{$q}%");
                if ($digitos !== '') {
                    $sub->orWhere('telefone_e164', 'LIKE', "%{$digitos}%");
                }
            });
        }

        return $query->limit(100)->get();
    }

    /**
     * Quantas conversas cada aba mostraria — o mesmo recorte dos filtros de `listaConversas()`,
     * numa passada só (`FILTER` do Postgres) em vez de quatro `count()`.
     *
     * ⚠️ Mudou filtro lá, mude a contagem aqui: número que não bate com a lista que abre é pior
     * que não ter número.
     *
     * @return array<string, int>
     */
    private function contagensPorFiltro(): array
    {
        $linha = WhatsappConversa::selectRaw(
            "count(*) filter (where status <> 'resolvida') as todas,
             count(*) filter (where atribuido_a = ? and status <> 'resolvida') as minhas,
             count(*) filter (where atribuido_a is null and status <> 'resolvida') as sem_dono,
             count(*) filter (where status = 'resolvida') as resolvidas",
            [Auth::id()]
        )->first();

        return [
            'todas' => (int) ($linha->todas ?? 0),
            'minhas' => (int) ($linha->minhas ?? 0),
            'sem_dono' => (int) ($linha->sem_dono ?? 0),
            'resolvidas' => (int) ($linha->resolvidas ?? 0),
        ];
    }

    /**
     * Lista + contagens das abas, em JSON — filtro/busca via AJAX e refresh disparado pelo SSE.
     *
     * Devolve os dois juntos porque as abas vivem FORA do `#wa-lista` (o input de busca está entre
     * elas e a lista, e recriá-lo apagaria o que está sendo digitado): sem as contagens aqui, o
     * número congelaria enquanto a lista atualiza sozinha.
     */
    public function lista(Request $request)
    {
        $filtro = (string) $request->query('filtro', 'todas');
        $q = trim((string) $request->query('q', ''));
        $conversaId = $request->query('conversa');

        $conversas = $this->listaConversas($filtro, $q);
        $conversaSelecionada = $conversaId ? $conversas->firstWhere('id', (int) $conversaId) : null;

        return response()->json([
            'html' => view('autenticado.whatsapp.partials.lista', [
                'conversas' => $conversas,
                'conversaSelecionada' => $conversaSelecionada,
            ])->render(),
            'contagens' => $this->contagensPorFiltro(),
        ]);
    }

    /**
     * JSON da thread — usado pra trocar de conversa sem recarregar a página.
     *
     * 🔴 **A ficha do lead viaja junto.** A troca de conversa é 100% AJAX (`abrirConversa()` no
     * JS); sem `painel_html` aqui, o `<aside>` renderizado no full load ficaria com o card e o
     * `action` do formulário da conversa ANTERIOR — e registrar contato gravaria no lead errado
     * enquanto a thread na tela já é de outra pessoa. Reusa `painelLead()`: mesmo gate, mesma
     * projeção fechada do `MarketingClientesService`, nunca reimplementados aqui.
     */
    public function mensagens(WhatsappConversa $conversa)
    {
        $mensagens = $conversa->mensagens()->orderBy('created_at')->limit(200)->get();

        $conversa->update(['nao_lidas' => 0]);

        $painel = $this->painelLead($conversa);

        return response()->json([
            // `rotulo` junto do cru: o cabeçalho da thread mostra o apelido quando existe, e sem
            // ele o JS repetiria (divergindo) a regra que o model já resolve.
            'conversa' => $conversa->only(['id', 'nome_perfil', 'telefone_e164', 'status', 'atribuido_a', 'foto_perfil_url'])
                + ['rotulo' => $conversa->rotulo()],
            'mensagens' => $mensagens->map(fn (WhatsappMensagem $m) => [
                'id' => $m->id,
                'direcao' => $m->direcao,
                'tipo' => $m->tipo,
                'corpo' => $m->corpo,
                'status_entrega' => $m->status_entrega,
                'criado_em' => $m->created_at->toIso8601String(),
                'midia' => self::midiaDe($m),
            ]),
            'painel_html' => $painel !== null
                ? view('autenticado.whatsapp.partials.painel-lead', ['painelLead' => $painel, 'conversa' => $conversa])->render()
                : '',
        ]);
    }

    /**
     * Bloco de mídia que a bolha desenha — metadados do `payload` + o ENDEREÇO do binário, nunca
     * o binário. É o que mantém a promessa da feature: abrir uma conversa com 26 áudios não baixa
     * nada, porque o preview sai do `jpegThumbnail` embutido e a URL só é buscada quando o agente
     * aperta o play (ver {@see midia()}).
     *
     * @return array<string, mixed>|null
     */
    public static function midiaDe(WhatsappMensagem $m): ?array
    {
        $bruto = is_array($m->payload['message'] ?? null) ? $m->payload['message'] : [];
        $midia = ExtratorMensagem::midia($bruto);

        if ($midia === null) {
            return null;
        }

        return $midia + [
            'url' => route('app.whatsapp.midia', ['conversa' => $m->whatsapp_conversa_id, 'mensagem' => $m->id]),
        ];
    }

    /**
     * Serve o anexo — proxy em STREAMING, sem tocar no disco do servidor.
     *
     * 🔴 **Nada é persistido aqui de propósito** (decisão do Felipe, 2026-09-22: "não quero nada
     * pesando o disco do servidor"). Os bytes vêm da Evolution
     * ({@see EvolutionWhatsappService::baixarMidia()}), atravessam o PHP em memória e saem pro
     * navegador. Não há `Storage::put`, não há coluna de caminho, não há job de limpeza — o
     * arquivo continua sendo da Evolution, que é quem já o guardava de todo jeito.
     *
     * Consequência aceita: **cada abertura re-baixa**. O `Cache-Control: private` deixa o cache do
     * NAVEGADOR segurar dentro da sessão (disco do cliente, não o nosso), e é por isso que a
     * miniatura da bolha sai do `jpegThumbnail` embutido em vez de chamar esta rota.
     *
     * Documento desce como `attachment` com o nome real; imagem, áudio e vídeo descem `inline`,
     * senão o `<img>`/`<audio>` da bolha viraria um download em vez de tocar na página.
     */
    public function midia(WhatsappConversa $conversa, WhatsappMensagem $mensagem)
    {
        // A mensagem precisa ser DAQUELA conversa: sem isto, quem pode abrir o inbox baixaria
        // anexo de qualquer conversa trocando o id na URL, e a rota já passou pelo gate de acesso.
        abort_unless($mensagem->whatsapp_conversa_id === $conversa->id, 404);

        $bruto = is_array($mensagem->payload['message'] ?? null) ? $mensagem->payload['message'] : [];
        $midia = ExtratorMensagem::midia($bruto);

        abort_if($midia === null, 404);

        $arquivo = app(EvolutionWhatsappService::class)->baixarMidia((string) $mensagem->remote_message_id);

        // 502 e não 404: o anexo existe, quem não entregou foi a origem. 404 faria o player da
        // bolha tratar como "mensagem sem mídia" e sumir com o erro sem ninguém ver.
        abort_if($arquivo === null, 502, 'A origem não devolveu o arquivo desta mensagem.');

        $nome = $midia['nome'];
        $mime = $midia['mime'] ?? $arquivo['mime'] ?? 'application/octet-stream';
        $disposicao = $midia['tipo'] === 'document' ? 'attachment' : 'inline';

        return response()->stream(function () use ($arquivo) {
            echo $arquivo['bytes'];
        }, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($arquivo['bytes']),
            'Content-Disposition' => HeaderUtils::makeDisposition($disposicao, $nome, Str::ascii($nome)),
            // Privado e curto: o cache que vale é o do navegador do agente, dentro da sessão.
            // Nada disso pode encostar em cache compartilhado — é conversa de cliente.
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Envia texto e/ou anexo. O corpo deixou de ser obrigatório em 2026-09-22: mandar só um
     * arquivo é o caso comum (print, contrato, áudio), e `required` nele recusaria isso.
     * `required_without` nos dois é o que mantém o envio vazio fora.
     *
     * O ARQUIVO nunca encosta no disco do servidor além do temporário que o PHP cria pra qualquer
     * upload: os bytes são lidos, viram base64 no corpo da chamada à Evolution e morrem com o
     * request — mesma disciplina de {@see midia()}, ver o 🔴 de lá.
     */
    public function enviar(Request $request, WhatsappConversa $conversa)
    {
        $dados = $request->validate([
            'corpo' => ['required_without:arquivo', 'nullable', 'string', 'max:4096'],
            'arquivo' => ['required_without:corpo', 'nullable', 'file', 'max:'.self::MAX_UPLOAD_KB],
        ]);

        // Sem telefone (contato @lid — ver EvolutionWhatsappService::jidTemTelefone): não tem
        // número pra mandar, só o remote_jid mesmo. O código do país e o nono dígito são postos
        // por `EvolutionWhatsappService::destino()`, que também deixa o jid passar cru — aqui não
        // se normaliza nada, senão a regra volta a existir em dois lugares.
        $numero = $conversa->telefone_e164 ?: $conversa->remote_jid;

        $legenda = filled($dados['corpo'] ?? null) ? $dados['corpo'] : null;
        $arquivo = $request->file('arquivo');
        $evolution = app(EvolutionWhatsappService::class);

        // 🔴 Tudo que fala com a origem fica DENTRO do try, e nada é gravado antes de ele fechar:
        // envio recusado precisa terminar sem bolha, sem preview novo e sem conversa no topo da
        // lista. Ver tests/Feature/Whatsapp/EnvioFalhaTest.php.
        try {
            if ($arquivo === null) {
                $tipo = 'text';
                $resposta = $evolution->enviarTexto($numero, (string) $legenda);
                $preview = Str::limit((string) $legenda, 120);
            } else {
                $tipo = CatalogoMidia::tipoDe($arquivo);
                $nome = $arquivo->getClientOriginalName() ?: 'arquivo';
                $bytes = (string) file_get_contents($arquivo->getRealPath());

                // Arquivo de 0 byte vira `media: ""` na Evolution, que aceita e entrega uma bolha
                // quebrada no celular do cliente — barrar aqui é mais barato que explicar depois.
                if ($bytes === '') {
                    throw ValidationException::withMessages(['arquivo' => 'O arquivo chegou vazio.']);
                }

                // Áudio por endpoint próprio, senão chega como anexo de clipe em vez de bolha de voz.
                // A legenda se perde nesse caminho — o `sendWhatsAppAudio` não tem campo pra ela —,
                // então ela vai numa mensagem de texto à parte em vez de sumir calada.
                $resposta = $tipo === 'audio'
                    ? $evolution->enviarAudio($numero, $bytes)
                    : $evolution->enviarMidia($numero, CatalogoMidia::mediatypeDe($tipo), $bytes, $nome, $arquivo->getMimeType(), $legenda);

                if ($tipo === 'audio' && $legenda !== null) {
                    // O áudio JÁ saiu. Se a legenda falhar sozinha, recusar o request inteiro
                    // apagaria da tela uma mensagem que o cliente recebeu — some o log, fica a bolha.
                    try {
                        $evolution->enviarTexto($numero, $legenda);
                    } catch (EnvioWhatsappException $e) {
                        Log::warning('WhatsappController: áudio enviado, legenda não', [
                            'conversa' => $conversa->id,
                            'motivo' => $e->getMessage(),
                        ]);
                    }
                }

                $preview = $legenda !== null ? Str::limit($legenda, 120) : '['.$tipo.'] '.$nome;
            }
        } catch (EnvioWhatsappException $e) {
            // `corpo` e não `arquivo`: é o campo que o formulário sempre tem, e o JS mostra o
            // primeiro erro de `errors` seja qual for a chave.
            throw ValidationException::withMessages(['corpo' => $e->getMessage()]);
        }

        $mensagem = WhatsappMensagem::create([
            'whatsapp_conversa_id' => $conversa->id,
            // Sem `??` nenhum: `postDeEnvio()` só devolve com `key.id` — o fallback de uuid que
            // morava aqui era o que fazia a falha virar bolha.
            'remote_message_id' => $resposta['key']['id'],
            'direcao' => 'enviada',
            'from_me' => true,
            'tipo' => $tipo,
            'corpo' => $legenda,
            'enviada_por' => Auth::id(),
            'status_entrega' => 'enviada',
            // A resposta do envio não traz o `message` cru, então a bolha recém-criada ainda não
            // tem metadados de mídia. O eco do webhook chega em seguida e o `updateOrCreate` de
            // `WhatsappWebhookController` reescreve o payload COMPLETO na mesma linha (casa por
            // `remote_message_id`) — é de lá que a miniatura e o nome aparecem.
            'payload' => $resposta,
        ]);

        $conversa->update([
            'atribuido_a' => $conversa->atribuido_a ?? Auth::id(),
            'ultima_mensagem_preview' => $preview,
            'ultima_mensagem_em' => now(),
        ]);

        self::bumpVersao($conversa->id);

        return response()->json([
            'mensagem' => [
                'id' => $mensagem->id,
                'direcao' => 'enviada',
                'tipo' => $tipo,
                'corpo' => $mensagem->corpo,
                'status_entrega' => $mensagem->status_entrega,
                'criado_em' => $mensagem->created_at->toIso8601String(),
                'midia' => self::midiaDe($mensagem),
            ],
        ]);
    }

    /**
     * Ficha do contato pro modal de perfil — busca AO VIVO na Evolution (foto/recado podem ter
     * mudado desde a última vez), nunca do que já está salvo. `foto_perfil_url` é atualizado se
     * a Evolution devolver uma foto nova; nome/foto ausentes na origem caem no que já temos.
     */
    public function perfil(WhatsappConversa $conversa)
    {
        $evolution = app(EvolutionWhatsappService::class);
        $perfil = $evolution->buscarPerfil($conversa->remote_jid);

        if (($perfil['foto_url'] ?? null) && $perfil['foto_url'] !== $conversa->foto_perfil_url) {
            $conversa->update(['foto_perfil_url' => $perfil['foto_url']]);
        }

        $comercial = ($perfil['is_business'] ?? false)
            ? $evolution->buscarPerfilComercial($conversa->remote_jid)
            : [];

        if ($conversa->telefone_e164 === null) {
            $this->descobrirTelefoneDeLid($conversa, $evolution);
        }

        return response()->json([
            'nome' => $perfil['nome'] ?? $conversa->nome_perfil,
            'foto_url' => $perfil['foto_url'] ?? $conversa->foto_perfil_url,
            'status' => $perfil['status'] ?? null,
            'is_business' => $perfil['is_business'] ?? false,
            'comercial' => $comercial ?: null,
            'telefone' => $conversa->telefone_e164 ? TelefoneBr::formatar($conversa->telefone_e164) : null,
            'apelido' => $conversa->apelido,
            'notas' => $conversa->notas,
            'rotulo' => $conversa->rotulo(),
            'cadastro' => $conversa->cadastroVisivelPara(Auth::id()),
        ]);
    }

    /**
     * Ficha escrita à MÃO pelo agente: apelido, notas e o telefone que só existe no aparelho.
     *
     * Cada campo só é tocado quando VEIO no corpo — o modal pode salvar um campo só, e um `update`
     * cego apagaria os outros dois. String vazia é apagar de propósito (vira `null`), que é o que
     * devolve o rótulo ao nome do WhatsApp ou ao telefone.
     */
    public function salvarFicha(Request $request, WhatsappConversa $conversa)
    {
        $dados = $request->validate([
            'apelido' => ['nullable', 'string', 'max:120'],
            'notas' => ['nullable', 'string', 'max:5000'],
            'telefone' => ['nullable', 'string', new RegraTelefoneBr],
        ]);

        $atualizacao = [];

        if ($request->has('apelido')) {
            $atualizacao['apelido'] = filled($dados['apelido'] ?? null) ? trim($dados['apelido']) : null;
        }

        if ($request->has('notas')) {
            $atualizacao['notas'] = filled($dados['notas'] ?? null) ? $dados['notas'] : null;
        }

        if ($request->has('telefone')) {
            $telefone = filled($dados['telefone'] ?? null) ? TelefoneBr::canonico($dados['telefone']) : null;
            $atualizacao['telefone_e164'] = $telefone;

            // Número novo reabre a chance de vínculo — é o ganho real de anotar o telefone de um
            // `@lid`. Só sobrescreve o vínculo quando encontra algo: apagar um vínculo manual
            // porque a busca não achou nada seria perder trabalho de quem classificou antes.
            if ($telefone !== null && $telefone !== $conversa->telefone_e164) {
                [$clienteId, $participanteId, $leadUserId] = ResolvedorContato::porTelefone($telefone);

                if ($clienteId !== null || $participanteId !== null || $leadUserId !== null) {
                    $atualizacao['cliente_id'] = $clienteId;
                    $atualizacao['participante_id'] = $participanteId;
                    $atualizacao['lead_user_id'] = $leadUserId;
                }
            }
        }

        if ($atualizacao !== []) {
            $conversa->update($atualizacao);
            self::bumpVersao($conversa->id);
        }

        return response()->json([
            'apelido' => $conversa->apelido,
            'notas' => $conversa->notas,
            'telefone' => $conversa->telefone_e164 ? TelefoneBr::formatar($conversa->telefone_e164) : null,
            'rotulo' => $conversa->rotulo(),
            'cadastro' => $conversa->cadastroVisivelPara(Auth::id()),
        ]);
    }

    /**
     * Conversa `@lid` não tem telefone no `remoteJid`, mas o contato costuma existir na agenda
     * num segundo registro com jid clássico ({@see EvolutionWhatsappService::resolverTelefoneDeLid}).
     * Achando, o número é gravado e o vínculo com `clientes`/`participantes` — impossível até aqui,
     * porque `ResolvedorContato` casa por TELEFONE — é refeito na hora.
     */
    private function descobrirTelefoneDeLid(WhatsappConversa $conversa, EvolutionWhatsappService $evolution): void
    {
        $telefone = $evolution->resolverTelefoneDeLid($conversa->remote_jid);

        if ($telefone === null) {
            return;
        }

        $dados = ['telefone_e164' => $telefone];

        if (! $conversa->cliente_id && ! $conversa->participante_id && ! $conversa->lead_user_id) {
            [$clienteId, $participanteId, $leadUserId] = ResolvedorContato::porTelefone($telefone);
            $dados['cliente_id'] = $clienteId;
            $dados['participante_id'] = $participanteId;
            $dados['lead_user_id'] = $leadUserId;
        }

        $conversa->update($dados);
    }

    /**
     * A conversa deste lead, se já existir. O vínculo persistido vence o telefone: uma conversa
     * já carimbada com `lead_user_id` é decisão tomada, e o telefone do cadastro pode ter mudado
     * depois dela.
     */
    private function conversaDoLead(int $leadId, ?string $telefoneCanonico): ?WhatsappConversa
    {
        $porVinculo = WhatsappConversa::where('lead_user_id', $leadId)
            ->orderByDesc('ultima_mensagem_em')
            ->first();

        if ($porVinculo !== null) {
            return $porVinculo;
        }

        if ($telefoneCanonico === null || ! in_array(strlen($telefoneCanonico), [10, 11], true)) {
            return null;
        }

        return WhatsappConversa::where('telefone_e164', $telefoneCanonico)
            ->orderByDesc('ultima_mensagem_em')
            ->first();
    }

    /**
     * O rascunho de abordagem de `?lead={id}`, ou `null` quando não há lead na URL.
     *
     * Devolve um `RedirectResponse` quando a pessoa JÁ tem conversa — o chamador repassa. Duas
     * saídas no mesmo método porque a decisão é uma só: existe conversa, ou não existe.
     *
     * @return array{lead: object, texto: string}|RedirectResponse|null
     */
    private function rascunhoDeLead(Request $request)
    {
        $leadId = (int) $request->query('lead', 0);

        if ($leadId <= 0) {
            return null;
        }

        abort_unless($this->ator()?->podeAcessarMarketing(), 403);

        $clientes = app(MarketingClientesService::class);
        $cadastro = $clientes->cliente($leadId);
        abort_if($cadastro === null, 404);

        $telefone = TelefoneBr::canonico($cadastro->telefone);
        $existente = $this->conversaDoLead($leadId, $telefone);

        if ($existente !== null) {
            if ($existente->lead_user_id === null) {
                $existente->update(['lead_user_id' => $leadId]);
            } elseif ((int) $existente->lead_user_id !== $leadId) {
                // O WhatsApp tem UMA thread por número — não dá pra "corrigir" o vínculo sem
                // roubar a conversa de quem já está carimbado nela. O que dá pra fazer é parar de
                // ser silencioso: sem isto, clicar "Abrir WhatsApp" no lead errado (mesmo telefone
                // de outro cadastro) cai na ficha e no formulário de outra pessoa sem aviso nenhum.
                session()->flash('aviso', 'Este número de WhatsApp já pertence a outro lead cadastrado. A conversa abriu com ele, não com o lead selecionado.');
            }

            return redirect()->route('app.whatsapp.index', ['conversa' => $existente->id]);
        }

        // O texto é do modelo que marketing escreveu (config/marketing.php), preenchido com o que
        // a pessoa respondeu no cadastro. `?modelo=` diz qual; sem ele, o primeiro que serve.
        $modelos = app(MensagensMarketing::class)->paraCliente($cadastro);
        $slug = (string) $request->query('modelo', '');
        $escolhido = collect($modelos)->firstWhere('slug', $slug) ?? ($modelos[0] ?? null);

        return ['lead' => $cadastro, 'texto' => (string) ($escolhido['texto'] ?? '')];
    }

    /**
     * Primeira mensagem para um lead do marketing — o caminho que o botão `WhatsApp` do painel
     * abre quando ninguém nunca escreveu para essa pessoa.
     *
     * 🔴 **Envia primeiro, grava depois.** A conversa nasce com o `key.remoteJid` que a EVOLUTION
     * devolveu, nunca com um jid montado aqui: a origem normaliza o número (nono dígito, `@lid`),
     * e um jid inventado criaria uma conversa órfã que o webhook jamais casaria — estourando a
     * unique `(instance, remote_jid)` na primeira mensagem recebida. O efeito colateral bom é
     * que envio falho não deixa rastro: sem conversa, sem mensagem, sem registro de contato.
     */
    public function iniciarComLead(Request $request, int $lead, MarketingClientesService $clientes)
    {
        $ator = $this->ator();

        // Gate próprio, mais estreito que o da rota: `EnsureWhatsappAcesso` cobre override por
        // `whatsapp_agentes`, e quem não enxerga a ficha do lead não pode abordá-lo.
        abort_unless($ator?->podeAcessarMarketing(), 403);

        // 404 e não 403: um usuário fora da fronteira do marketing (operador, conta anonimizada)
        // não deve nem confirmar que existe naquele id.
        $cadastro = $clientes->cliente($lead);
        abort_if($cadastro === null, 404);

        $dados = $request->validate(['corpo' => ['required', 'string', 'max:4096']]);

        $telefone = TelefoneBr::canonico($cadastro->telefone);

        // `strlen() in [10, 11]` deixava passar DDD inexistente (`00`) e celular de 11 dígitos sem
        // o nono dígito — os dois queimavam uma chamada paga na Evolution fadada a devolver erro.
        // `RegraTelefoneBr` é a MESMA regra do formulário; rodada à mão porque aqui o valor vem do
        // cadastro, não de um `Request` a validar.
        //
        // 🔴 `RegraTelefoneBr::validate()` retorna cedo em `blank($value)` SEM falhar — por
        // desenho: ela só valida o formato, e a obrigatoriedade fica com o `required` do
        // formulário que a usa. Aqui não existe form nenhum no meio; cadastro com telefone vazio
        // vira `TelefoneBr::canonico('')` = string vazia, a regra deixa passar de propósito, e o
        // vazio seguiria até `EvolutionWhatsappService::enviarTexto('')` — chamada paga. O antigo
        // `strlen() in [10, 11]` cobria isso de graça (vazio tem `strlen() === 0`); o check
        // explícito abaixo é o que falta pra regra nova cobrir o mesmo caso.
        $erroTelefone = blank($telefone) ? 'Telefone vazio.' : null;

        if ($erroTelefone === null) {
            (new RegraTelefoneBr)->validate('telefone', $telefone, function (string $mensagem) use (&$erroTelefone) {
                $erroTelefone = $mensagem;
            });
        }

        if ($erroTelefone !== null) {
            throw ValidationException::withMessages([
                'corpo' => 'Este cadastro não tem telefone em forma de número brasileiro.',
            ]);
        }

        $iniciarConversa = app(IniciarConversaService::class);

        // 🔴 Já abordado: não manda de novo. O rascunho é um formulário HTML sem JS, e clicar
        // outra vez — depois do primeiro envio ter TERMINADO — mandava a mesma boas-vindas duas
        // vezes (lead 582, 2026-09-24). Ver `IniciarConversaService::conversaJaExiste()`.
        $existente = $iniciarConversa->conversaJaExiste($telefone, $lead);

        if ($existente !== null) {
            // JSON quando a chamada veio da ficha do marketing, que envia sem sair da página;
            // redirect quando veio do rascunho, que é formulário HTML puro.
            return $request->wantsJson()
                ? response()->json(['conversa_id' => $existente->id, 'ja_existia' => true])
                : redirect()
                    ->route('app.whatsapp.index', ['conversa' => $existente->id])
                    ->with('aviso', 'Esta pessoa já foi abordada — a conversa está aberta aqui.');
        }

        try {
            $conversa = $iniciarConversa->iniciar(
                telefone: $telefone,
                corpo: $dados['corpo'],
                ator: $ator,
                leadExplicito: $lead,
                nomeCadastro: trim($cadastro->name.' '.$cadastro->sobrenome) ?: null,
            );
        } catch (EnvioWhatsappException $e) {
            throw ValidationException::withMessages(['corpo' => $e->getMessage()]);
        }

        self::bumpVersao($conversa->id);

        // A ficha do marketing envia por `fetch` e continua na fila de trabalho; o rascunho é
        // formulário HTML e precisa do redirect para a thread.
        return $request->wantsJson()
            ? response()->json(['conversa_id' => $conversa->id, 'ja_existia' => false])
            : redirect()->route('app.whatsapp.index', ['conversa' => $conversa->id]);
    }

    /**
     * Primeira mensagem para um NÚMERO — o modal "Nova conversa" do próprio inbox.
     *
     * Irmã de {@see iniciarComLead()}: a diferença é só de onde vem o destino (ali um cadastro de
     * lead, aqui um número que o agente achou na busca ou digitou). A regra de criar a conversa é
     * a mesma e mora num lugar só, {@see IniciarConversaService}.
     *
     * Sem gate de marketing, de propósito: ali ele existe porque a rota LÊ a ficha do lead; aqui o
     * destino é um número que o agente já tinha em mãos, e abordar é o trabalho dele.
     */
    public function iniciar(Request $request, IniciarConversaService $iniciarConversa)
    {
        $ator = $this->ator();
        abort_if($ator === null, 403);

        $dados = $request->validate([
            'telefone' => ['required', 'string', new RegraTelefoneBr],
            'corpo' => ['required', 'string', 'max:4096'],
            'apelido' => ['nullable', 'string', 'max:120'],
        ]);

        $telefone = TelefoneBr::canonico($dados['telefone']);

        // Já existe conversa com este número: abre em vez de abordar de novo. Mesma guarda do
        // rascunho de lead — e vem ANTES do `numeroExiste()`, que é chamada de rede à toa quando
        // já se sabe que não vai enviar nada.
        $existente = $iniciarConversa->conversaJaExiste($telefone);

        if ($existente !== null) {
            return $request->wantsJson()
                ? response()->json(['conversa_id' => $existente->id, 'ja_existia' => true])
                : redirect()->route('app.whatsapp.index', ['conversa' => $existente->id]);
        }

        // Antessala de leitura: no primeiro contato o erro mais provável é o número, e `exists`
        // não gasta envio. `null` (origem fora do ar) segue em frente — ver `numeroExiste()`.
        if (app(EvolutionWhatsappService::class)->numeroExiste($telefone) === false) {
            throw ValidationException::withMessages(['telefone' => 'Este número não tem WhatsApp.']);
        }

        try {
            $conversa = $iniciarConversa->iniciar(
                telefone: $telefone,
                corpo: $dados['corpo'],
                ator: $ator,
                apelido: $dados['apelido'] ?? null,
            );
        } catch (EnvioWhatsappException $e) {
            throw ValidationException::withMessages(['corpo' => $e->getMessage()]);
        }

        self::bumpVersao($conversa->id);

        // JSON pro modal (que abre a conversa sem recarregar) e redirect pro POST sem JS.
        return $request->wantsJson()
            ? response()->json(['conversa_id' => $conversa->id])
            : redirect()->route('app.whatsapp.index', ['conversa' => $conversa->id]);
    }

    /** SSE — mesmo padrão de `ConsultaController::streamProgresso`, não WebSocket. */
    public function stream(Request $request)
    {
        return response()->stream(function () {
            if (function_exists('ini_set')) {
                ini_set('output_buffering', 'Off');
                ini_set('zlib.output_compression', 'Off');
            }
            echo str_repeat(' ', 2048)."\n";
            echo "retry: 3000\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();

            $ultimoHash = null;
            $tentativas = 0;
            $maxTentativas = 1200; // 10 min a 0.5s

            while ($tentativas < $maxTentativas) {
                $versao = Cache::get(self::CACHE_VERSAO);

                if ($versao) {
                    $hash = md5(json_encode($versao));
                    if ($hash !== $ultimoHash) {
                        $ultimoHash = $hash;
                        echo 'data: '.json_encode($versao)."\n\n";
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                    }
                }

                if (connection_aborted()) {
                    break;
                }

                usleep(500000);
                $tentativas++;

                if ($tentativas % 15 === 0) {
                    echo ": ping\n\n";
                    if (ob_get_level() > 0) {
                        ob_flush();
                    }
                    flush();
                }
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    /** Chamado pelo webhook e pelo envio manual — o que o SSE acima está de olho. */
    public static function bumpVersao(int $conversaId): void
    {
        Cache::put(self::CACHE_VERSAO, [
            'conversa_id' => $conversaId,
            'em' => microtime(true),
        ], now()->addMinutes(10));
    }
}
