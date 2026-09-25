<?php

namespace App\Services\Whatsapp;

use App\Support\TelefoneBr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Cliente HTTP da Evolution API (instância Baileys, `docs/plataforma/whatsapp.md`).
 *
 * Base URL aponta pro container na rede `traefik-public` (`http://evolution-api:8080`,
 * default de `config('services.evolution.base_url')`) — mais rápido que o domínio público e não
 * depende do Traefik pra chamada servidor-servidor. O domínio público
 * (`evo.oficialdata.com.br`) segue existindo pro manager embutido (`/manager`) e pro webhook, que
 * é a Evolution chamando A GENTE, não o contrário.
 */
class EvolutionWhatsappService
{
    private string $baseUrl;

    private string $apiKey;

    private string $instance;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.evolution.base_url'), '/');
        $this->apiKey = (string) config('services.evolution.api_key');
        $this->instance = (string) config('services.evolution.instance');
    }

    private function http()
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders(['apikey' => $this->apiKey])
            ->timeout(15);
    }

    /**
     * O destino como a Evolution quer ler — ponto ÚNICO de saída dos três endpoints de envio.
     *
     * 🔴 **O código do país é obrigatório.** `TelefoneBr::canonico()` devolve DDD+número sem o
     * `55` de propósito (o país é do LINK, não do número guardado — ver o docblock de
     * `TelefoneBr::linkWhatsapp`), e enquanto esse canônico ia cru para cá TODO envio a contato
     * com telefone guardado morria em 400. Medido em 2026-09-24 com `POST /chat/whatsappNumbers`,
     * que é leitura e não gasta envio:
     *
     *   "67999844366"   -> {"exists": false}
     *   "5567999844366" -> {"exists": true, "jid": "556799844366@s.whatsapp.net"}
     *
     * Só quem tem `@` passa cru: é jid (`@lid` ou `@s.whatsapp.net`), e tratar os dígitos de um
     * `@lid` como telefone produziria um `55` + 15 dígitos que não é ninguém. O que não tem forma
     * de telefone brasileiro também volta como veio — inventar país sobre lixo não melhora o
     * destino, e quem valida é o chamador.
     */
    private static function destino(string $numeroOuJid): string
    {
        if (str_contains($numeroOuJid, '@')) {
            return $numeroOuJid;
        }

        $canonico = TelefoneBr::canonico($numeroOuJid);

        return in_array(strlen($canonico), [10, 11], true) ? '55'.$canonico : $numeroOuJid;
    }

    /**
     * Manda texto livre. `numero` em qualquer forma — {@see self::destino()} normaliza; não
     * fazemos precheck de `exists` aqui (quem quiser antecipar chama `numerosExistem()`).
     */
    public function enviarTexto(string $numero, string $texto): array
    {
        return $this->postDeEnvio('/message/sendText/', [
            'number' => self::destino($numero),
            'text' => $texto,
        ], 'texto', segundos: 15);
    }

    /**
     * O número tem WhatsApp? — `POST /chat/whatsappNumbers`. É LEITURA: não envia nada e não
     * consome mensagem, então serve de antessala do primeiro contato, onde errar o número é o
     * erro mais provável.
     *
     * 🔴 **Devolve `null` quando não deu para saber** (origem fora do ar, resposta fora do
     * formato), e quem chama deve seguir com o envio nesse caso. A checagem é conveniência, não
     * autoridade: bloquear toda abordagem porque uma consulta auxiliar falhou seria trocar um erro
     * raro por uma parede. Se o número for ruim mesmo, o envio agora erra alto por conta própria
     * ({@see EnvioWhatsappException}).
     *
     * Foi esta chamada que revelou o bug do código do país em 2026-09-24 — ver {@see self::destino()}.
     */
    public function numeroExiste(string $numero): ?bool
    {
        $resposta = $this->http()->post('/chat/whatsappNumbers/'.rawurlencode($this->instance), [
            'numbers' => [self::destino($numero)],
        ]);

        if ($resposta->failed()) {
            Log::warning('EvolutionWhatsappService: falha ao checar número', [
                'status' => $resposta->status(),
            ]);

            return null;
        }

        $itens = $resposta->json();

        if (! is_array($itens) || $itens === [] || ! is_array($itens[0] ?? null)) {
            return null;
        }

        return array_key_exists('exists', $itens[0]) ? (bool) $itens[0]['exists'] : null;
    }

    /**
     * Bytes do anexo de UMA mensagem, pedidos na hora — `POST /chat/getBase64FromMediaMessage`.
     *
     * 🔴 **Nada disso é persistido do nosso lado** (decisão do Felipe, 2026-09-22): quem guarda o
     * arquivo é a Evolution, e o Laravel só repassa em streaming pro navegador
     * ({@see \App\Http\Controllers\Dashboard\WhatsappController::midia()}). Sem `Storage::put`,
     * sem coluna de caminho, sem disco da VPS crescendo com áudio de conversa. O preço é que cada
     * abertura re-baixa — por isso a rota manda `Cache-Control: private`, e por isso a bolha usa o
     * `jpegThumbnail` embutido pro preview, em vez de chamar aqui pra desenhar a thread.
     *
     * Medido em 2026-09-22 contra a instância real: devolve áudio de minutos atrás, áudio de 6 dias
     * e PDF de 1,6 MB — a Evolution não poda o store nesse prazo.
     *
     * @return array{bytes: string, mime: ?string, nome: ?string}|null
     */
    public function baixarMidia(string $remoteMessageId): ?array
    {
        $resposta = $this->http()
            ->timeout(60) // anexo grande passa longe dos 15s das chamadas de metadado
            ->post('/chat/getBase64FromMediaMessage/'.rawurlencode($this->instance), [
                'message' => ['key' => ['id' => $remoteMessageId]],
                'convertToMp4' => false,
            ]);

        if ($resposta->failed()) {
            Log::warning('EvolutionWhatsappService: falha ao baixar mídia', [
                'remote_message_id' => $remoteMessageId,
                'status' => $resposta->status(),
            ]);

            return null;
        }

        $base64 = (string) ($resposta->json('base64') ?? '');
        $bytes = $base64 !== '' ? base64_decode($base64, true) : false;

        if ($bytes === false || $bytes === '') {
            Log::warning('EvolutionWhatsappService: mídia veio sem bytes utilizáveis', [
                'remote_message_id' => $remoteMessageId,
            ]);

            return null;
        }

        return [
            'bytes' => $bytes,
            'mime' => self::textoOuNulo($resposta->json('mimetype')),
            'nome' => self::textoOuNulo($resposta->json('fileName')),
        ];
    }

    /**
     * Manda imagem, vídeo, documento ou sticker — `POST /message/sendMedia`. O binário vai em
     * base64 no corpo (a Evolution também aceita URL, que não serve aqui: o arquivo veio do
     * computador do agente e não está publicado em lugar nenhum).
     *
     * `mediatype` é o vocabulário DELA (`image`/`video`/`document`), não o nosso `tipo` de bolha —
     * coincidem hoje, e é `CatalogoMidia` quem garante isso num lugar só.
     */
    public function enviarMidia(string $numero, string $mediatype, string $bytes, string $nomeArquivo, ?string $mime, ?string $legenda): array
    {
        $corpo = [
            'number' => self::destino($numero),
            'mediatype' => $mediatype,
            'media' => base64_encode($bytes),
            'fileName' => $nomeArquivo,
        ];

        if ($mime !== null) {
            $corpo['mimetype'] = $mime;
        }
        if ($legenda !== null && $legenda !== '') {
            $corpo['caption'] = $legenda;
        }

        return $this->postDeEnvio('/message/sendMedia/', $corpo, 'mídia');
    }

    /**
     * Áudio vai por endpoint PRÓPRIO — `POST /message/sendWhatsAppAudio`. Pelo `sendMedia` ele
     * chegaria como ARQUIVO anexado (ícone de clipe); só este entrega a bolha de voz tocável que é
     * o que se espera de um áudio no WhatsApp.
     */
    public function enviarAudio(string $numero, string $bytes): array
    {
        return $this->postDeEnvio('/message/sendWhatsAppAudio/', [
            'number' => self::destino($numero),
            'audio' => base64_encode($bytes),
        ], 'áudio');
    }

    /**
     * Ponto único de envio — e o único lugar onde "não saiu" vira exceção.
     *
     * 🔴 Devolver o corpo da falha como se fosse sucesso foi o bug de 2026-09-24: o chamador lia
     * `['key']['id'] ?? Str::uuid()`, e a recusa da origem virava bolha na tela. Quem chama isto
     * pode contar com o `key.id` existir — ou com a exceção.
     *
     * `key.remoteJid` NÃO é exigido aqui: numa conversa que já existe ele não acrescenta nada, e
     * a Evolution nem sempre o devolve nos envios de mídia. Quem precisa dele é quem CRIA a
     * conversa ({@see \App\Services\Whatsapp\IniciarConversaService}), e é lá que ele é cobrado.
     *
     * @param  array<string, mixed>  $corpo
     * @param  int  $segundos  60 por padrão (upload de anexo não cabe nos 15s do resto)
     *
     * @throws EnvioWhatsappException
     */
    private function postDeEnvio(string $caminho, array $corpo, string $rotulo, int $segundos = 60): array
    {
        $resposta = $this->http()
            ->timeout($segundos)
            ->post($caminho.rawurlencode($this->instance), $corpo);

        if ($resposta->failed()) {
            Log::warning("EvolutionWhatsappService: falha ao enviar {$rotulo}", [
                'status' => $resposta->status(),
                'body' => $resposta->body(),
            ]);

            throw EnvioWhatsappException::daResposta($resposta);
        }

        $json = $resposta->json() ?? [];

        if (! is_string($json['key']['id'] ?? null) || ($json['key']['id'] ?? '') === '') {
            Log::warning("EvolutionWhatsappService: envio de {$rotulo} sem id de mensagem", [
                'body' => $resposta->body(),
            ]);

            throw EnvioWhatsappException::semConfirmacao();
        }

        return $json;
    }

    /**
     * Aponta o webhook da instância pra cá. Idempotente — rodar de novo só reafirma a config.
     * O segredo vai NA URL (mesmo padrão do feed `.ics` de vigilância — token opaco no path),
     * porque a Evolution não assina o corpo do jeito que o Mercado Pago assina.
     *
     * 🔴 **O endereço é o INTERNO do app (`http://oficialdata-app-1`), não `app.url`** — simétrico
     * ao `base_url` desta classe, e pela mesma rede `traefik-public`. Com o domínio PÚBLICO o
     * webhook nunca entregou nada: o host tem `127.0.0.1 oficialdata.com.br` no `/etc/hosts` e o
     * DNS do Docker repassa, então dentro do contêiner da Evolution o domínio resolve pro próprio
     * loopback DELA e toda entrega morria em `ECONNREFUSED 127.0.0.1:443` — 10 tentativas por
     * mensagem e nada no inbox (achado em 2026-09-22; envio pelo painel funcionava porque é o
     * sentido inverso). Fica sobre `app.url` só o fallback, para quando a Evolution não dividir
     * rede com o app.
     */
    public function configurarWebhook(): array
    {
        $secret = (string) config('services.evolution.webhook_secret');
        $base = (string) (config('services.evolution.webhook_base_url') ?: config('app.url'));
        $url = rtrim($base, '/')."/api/whatsapp/webhook/{$secret}";

        $resposta = $this->http()->post('/webhook/set/'.rawurlencode($this->instance), [
            'webhook' => [
                'enabled' => true,
                'url' => $url,
                'webhookByEvents' => false,
                'webhookBase64' => false,
                'events' => [
                    'MESSAGES_UPSERT',
                    'MESSAGES_UPDATE',
                    'CONNECTION_UPDATE',
                ],
            ],
        ]);

        if ($resposta->failed()) {
            Log::error('EvolutionWhatsappService: falha ao configurar webhook', [
                'status' => $resposta->status(),
                'body' => $resposta->body(),
            ]);
        }

        return $resposta->json() ?? [];
    }

    /**
     * Todos os chats já existentes na instância (o que tinha ANTES do webhook existir) —
     * `POST /chat/findChats/{instance}`, sem filtro. Cada item traz `remoteJid`, `pushName`,
     * `unreadCount` e `lastMessage` (mesmo shape do payload do webhook). Usado só pelo backfill
     * (`whatsapp:importar-historico`).
     */
    public function buscarChats(): array
    {
        $resposta = $this->http()->post('/chat/findChats/'.rawurlencode($this->instance), []);

        if ($resposta->failed()) {
            Log::error('EvolutionWhatsappService: falha ao buscar chats', [
                'status' => $resposta->status(),
                'body' => $resposta->body(),
            ]);

            return [];
        }

        $corpo = $resposta->json();

        return is_array($corpo) ? $corpo : [];
    }

    /**
     * Histórico de mensagens de UM chat — `POST /chat/findMessages/{instance}`, paginado
     * (`{"messages":{"total","pages","currentPage","records"}}`). Teto de páginas pra não puxar
     * histórico eterno de um chat ativo há anos; usado só pelo backfill.
     */
    public function buscarMensagens(string $remoteJid, int $maxPaginas = 5): array
    {
        $registros = [];
        $pagina = 1;

        do {
            $resposta = $this->http()->post('/chat/findMessages/'.rawurlencode($this->instance), [
                'where' => ['key' => ['remoteJid' => $remoteJid]],
                'page' => $pagina,
            ]);

            if ($resposta->failed()) {
                Log::warning('EvolutionWhatsappService: falha ao buscar mensagens', [
                    'remote_jid' => $remoteJid,
                    'pagina' => $pagina,
                    'status' => $resposta->status(),
                ]);
                break;
            }

            $bloco = $resposta->json('messages') ?? [];
            $registros = array_merge($registros, $bloco['records'] ?? []);

            $totalPaginas = (int) ($bloco['pages'] ?? 1);
            $pagina++;
        } while ($pagina <= $totalPaginas && $pagina <= $maxPaginas);

        return $registros;
    }

    /**
     * Foto de perfil de cada contato da agenda, da mesma leitura cacheada de `buscarContatos()`.
     * A URL expira (`oe=` na querystring) — quem exibe precisa tolerar 404 (ver o `onerror` do
     * avatar em `autenticado/whatsapp/partials/lista.blade.php`).
     *
     * @return array<string, string> remoteJid => URL da foto
     */
    public function buscarFotosContatos(): array
    {
        $mapa = [];

        foreach ($this->contatosBrutos() as $contato) {
            $jid = $contato['remoteJid'] ?? null;
            $foto = $contato['profilePicUrl'] ?? null;

            if ($jid && $foto) {
                $mapa[$jid] = $foto;
            }
        }

        return $mapa;
    }

    /**
     * Telefone real por trás de um `@lid`, garimpado na AGENDA.
     *
     * O WhatsApp esconde o número no `remoteJid` do chat, mas a mesma pessoa costuma constar na
     * agenda sincronizada num SEGUNDO registro, com jid clássico — medido em 2026-09-22: dos 1.391
     * contatos da instância, 1.334 têm `@s.whatsapp.net` e só 57 são `@lid`. O casamento é pelo
     * ARQUIVO da foto de perfil (o `nome_do_arquivo.jpg` é o mesmo objeto no servidor do WhatsApp;
     * só os parâmetros `oh`/`oe` da URL mudam) e, como reserva, pelo `pushName` exato.
     *
     * 🔴 **Match ÚNICO obrigatório, nos dois critérios** — mesma disciplina do
     * {@see \App\Services\Clearance\CnpjMascaradoResolver}: dois candidatos devolvem `null`, porque
     * carimbar o telefone errado numa conversa vincula o atendimento ao cadastro de OUTRA pessoa.
     * A foto vem primeiro por ser prova mais forte que o nome, que repete na agenda.
     */
    public function resolverTelefoneDeLid(string $lidJid): ?string
    {
        if (! str_ends_with($lidJid, '@lid')) {
            return null;
        }

        $contatos = $this->contatosBrutos();

        $alvo = null;
        foreach ($contatos as $contato) {
            if (($contato['remoteJid'] ?? null) === $lidJid) {
                $alvo = $contato;
                break;
            }
        }

        if ($alvo === null) {
            return null;
        }

        $fotoAlvo = self::idDaFoto($alvo['profilePicUrl'] ?? null);
        $nomeAlvo = trim((string) ($alvo['pushName'] ?? ''));

        $porFoto = [];
        $porNome = [];

        foreach ($contatos as $contato) {
            $jid = (string) ($contato['remoteJid'] ?? '');
            if (! self::jidTemTelefone($jid)) {
                continue;
            }

            if ($fotoAlvo !== null && self::idDaFoto($contato['profilePicUrl'] ?? null) === $fotoAlvo) {
                $porFoto[$jid] = true;
            }

            if ($nomeAlvo !== '' && trim((string) ($contato['pushName'] ?? '')) === $nomeAlvo) {
                $porNome[$jid] = true;
            }
        }

        $unico = match (true) {
            count($porFoto) === 1 => array_key_first($porFoto),
            count($porNome) === 1 => array_key_first($porNome),
            default => null,
        };

        return $unico === null ? null : TelefoneBr::canonico(self::numeroDoJid($unico));
    }

    /** O arquivo da foto identifica a imagem; `oh`/`oe` da URL giram e não servem de chave. */
    private static function idDaFoto(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        return preg_match('#/([0-9]+_[0-9]+_[0-9]+_n\.jpg)#', $url, $partes) === 1 ? $partes[1] : null;
    }

    /**
     * Agenda crua, como a Evolution devolve. Cache curto porque são ~1.400 registros e o modal de
     * perfil a consulta por conversa aberta — a agenda não muda de minuto a minuto.
     *
     * @return array<int, array<string, mixed>>
     */
    private function contatosBrutos(): array
    {
        return Cache::remember('whatsapp:contatos:'.$this->instance, now()->addMinutes(5), function () {
            $resposta = $this->http()->post('/chat/findContacts/'.rawurlencode($this->instance), []);

            if ($resposta->failed()) {
                Log::error('EvolutionWhatsappService: falha ao buscar contatos', [
                    'status' => $resposta->status(),
                    'body' => $resposta->body(),
                ]);

                return [];
            }

            $contatos = $resposta->json();

            return is_array($contatos) ? $contatos : [];
        });
    }

    /**
     * Agenda sincronizada do aparelho — `POST /chat/findContacts/{instance}`, sem filtro.
     * Nome mais confiável que o do chat: `findChats` só traz `pushName` quando a ÚLTIMA
     * mensagem tem um (e fica `null`/"Você" fora disso); o contato salvo tem nome sempre que
     * existe. Usado só pelo backfill.
     *
     * @return array<string, string> remoteJid => pushName
     */
    public function buscarContatos(): array
    {
        $contatos = $this->contatosBrutos();

        $mapa = [];
        foreach ($contatos as $c) {
            $jid = $c['remoteJid'] ?? null;
            $nome = $c['pushName'] ?? null;
            if ($jid && $nome) {
                $mapa[$jid] = $nome;
            }
        }

        return $mapa;
    }

    /**
     * Ficha do contato — `POST /chat/fetchProfile/{instance}`. Funciona MESMO pra `@lid`: é o
     * único jeito de conseguir foto/recado desses contatos (não devolve o telefone real por
     * trás do lid — `numberExists` só confirma que o lid é válido). Usado pelo modal de perfil
     * e, best-effort, pra enriquecer nome/foto na criação da conversa quando o pushName falta.
     *
     * @return array{nome: ?string, foto_url: ?string, status: ?string, is_business: bool, existe: bool}|array{}
     */
    public function buscarPerfil(string $jid): array
    {
        $resposta = $this->http()->post('/chat/fetchProfile/'.rawurlencode($this->instance), [
            'number' => $jid,
        ]);

        if ($resposta->failed()) {
            Log::warning('EvolutionWhatsappService: falha ao buscar perfil', [
                'jid' => $jid,
                'status' => $resposta->status(),
            ]);

            return [];
        }

        $corpo = $resposta->json();
        if (! is_array($corpo)) {
            return [];
        }

        return [
            'nome' => $corpo['name'] ?? null,
            'foto_url' => $corpo['picture'] ?? null,
            'status' => ($corpo['status']['status'] ?? '') !== '' ? $corpo['status']['status'] : null,
            'is_business' => (bool) ($corpo['isBusiness'] ?? false),
            'existe' => (bool) ($corpo['numberExists'] ?? false),
        ];
    }

    /**
     * Perfil COMERCIAL — `POST /chat/fetchBusinessProfile/{instance}`. É o que o app do WhatsApp
     * mostra quando um número desconhecido é conta comercial: categoria, descrição, endereço,
     * site, e-mail e horário de funcionamento. Só faz sentido para quem `fetchProfile` marcou
     * `isBusiness` — conta pessoal devolve `{"isBusiness": false, "message": "Not is business
     * profile"}` e a chamada só atrasa a abertura do modal.
     *
     * @return array{categoria: ?string, descricao: ?string, endereco: ?string, site: ?string, email: ?string, horarios: array<int, string>}|array{}
     */
    public function buscarPerfilComercial(string $jid): array
    {
        $resposta = $this->http()->post('/chat/fetchBusinessProfile/'.rawurlencode($this->instance), [
            'number' => $jid,
        ]);

        if ($resposta->failed()) {
            Log::warning('EvolutionWhatsappService: falha ao buscar perfil comercial', [
                'jid' => $jid,
                'status' => $resposta->status(),
            ]);

            return [];
        }

        $corpo = $resposta->json();
        if (! is_array($corpo) || ($corpo['isBusiness'] ?? false) !== true) {
            return [];
        }

        $site = is_array($corpo['website'] ?? null) ? ($corpo['website'][0] ?? null) : ($corpo['website'] ?? null);

        return [
            'categoria' => self::textoOuNulo($corpo['category'] ?? null),
            'descricao' => self::textoOuNulo($corpo['description'] ?? null),
            'endereco' => self::textoOuNulo($corpo['address'] ?? null),
            'site' => self::textoOuNulo($site),
            'email' => self::textoOuNulo($corpo['email'] ?? null),
            'horarios' => self::horariosLegiveis($corpo['business_hours']['business_config'] ?? []),
        ];
    }

    private static function textoOuNulo(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }

    /**
     * `business_config` vem um item por dia, com `open_time`/`close_time` em MINUTOS desde a
     * meia-noite (540 = 09:00). Sete linhas iguais são ruído numa caixa de modal, então dias
     * consecutivos com a mesma faixa viram uma linha só ("Seg a Sex · 09:00 às 18:00").
     *
     * @param  array<int, array<string, mixed>>  $config
     * @return array<int, string>
     */
    private static function horariosLegiveis(array $config): array
    {
        $rotulos = ['mon' => 'Seg', 'tue' => 'Ter', 'wed' => 'Qua', 'thu' => 'Qui', 'fri' => 'Sex', 'sat' => 'Sáb', 'sun' => 'Dom'];

        $porDia = [];
        foreach ($config as $dia) {
            $chave = (string) ($dia['day_of_week'] ?? '');
            if (! isset($rotulos[$chave])) {
                continue;
            }

            $porDia[$chave] = ($dia['mode'] ?? '') === 'specific_hours'
                ? self::minutosParaHora($dia['open_time'] ?? null).' às '.self::minutosParaHora($dia['close_time'] ?? null)
                : 'Fechado';
        }

        $linhas = [];
        $inicio = null;
        $fim = null;
        $faixaAtual = null;

        foreach ($rotulos as $chave => $rotulo) {
            $faixa = $porDia[$chave] ?? null;

            if ($faixa !== null && $faixa === $faixaAtual) {
                $fim = $rotulo;

                continue;
            }

            if ($faixaAtual !== null) {
                $linhas[] = ($inicio === $fim ? $inicio : $inicio.' a '.$fim).' · '.$faixaAtual;
            }

            $faixaAtual = $faixa;
            $inicio = $rotulo;
            $fim = $rotulo;
        }

        if ($faixaAtual !== null) {
            $linhas[] = ($inicio === $fim ? $inicio : $inicio.' a '.$fim).' · '.$faixaAtual;
        }

        return $linhas;
    }

    private static function minutosParaHora(mixed $minutos): string
    {
        $total = (int) $minutos;

        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }

    /** Dígitos puros do `remoteJid` (`5511999999999@s.whatsapp.net` → `5511999999999`). */
    public static function numeroDoJid(string $jid): string
    {
        return (string) Str::before($jid, '@');
    }

    /**
     * `@s.whatsapp.net`/`@c.us` carregam o número real no `remoteJid`. `@lid` NÃO — é o
     * "Linked ID" que o WhatsApp passou a usar pra esconder o número até de quem já conversa
     * com o contato (rollout 2025). Descoberto no backfill de 2026-09-22: 4 dos 5 chats da
     * instância eram `@lid`, sem telefone algum disponível via Evolution/Baileys — nem
     * `findContacts` devolve. Tratar o dígito antes do `@` de um `@lid` como telefone produziria
     * um BR "válido" (14 dígitos → `TelefoneBr::canonico` devolve como veio) que não é ninguém.
     */
    public static function jidTemTelefone(string $jid): bool
    {
        return str_ends_with($jid, '@s.whatsapp.net') || str_ends_with($jid, '@c.us');
    }
}
