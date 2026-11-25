<?php

namespace App\Models;

use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use App\Support\Documento;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * MustVerifyEmail é SOFT: não existe middleware `verified` em /app/* (não adiciona
 * fricção ao funil de trial). A verificação só gateia a troca de e-mail no perfil.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'sobrenome',
        'email',
        'pending_email',
        // email_verified_at NÃO é mass-assignable de propósito (segurança): quem
        // marca verificado faz por método explícito (markEmailAsVerified / forceFill),
        // nunca via array de request. Ver docs/plataforma/emails/hardening.md F2.
        'password',
        'telefone',
        'credits',
        'empresa',
        'cargo',
        'persona',
        'persona_outro',
        'cnpj',
        'cpf',
        'faturamento_anual',
        'volume_consultas_mes',
        'objetivo_inicial',
        'oab_numero',
        'oab_uf',
        'origem_cadastro',
        'origem_utm',
        'desafio_principal',
        'desafio_secundario',
        'terms_accepted_at',
        'marketing_opt_in',
        'marketing_opt_in_at',
        'deletion_requested_at',
        'terms_version',
        'privacy_version',
        'anonimizado_em',
        'is_admin',
        'perfil',
        'bloqueado_em',
        'trial_used',
        'trial_started_at',
        'trial_expires_at',
        'trial_credits_granted',
        'trial_credits_remaining',
        'trial_credits_expired',
        'credito_campanha_restante',
        'credito_campanha_expira_em',
        'credito_campanha_concedido',
        'credito_campanha_expirado',
        'credito_campanha_estornado',
        'trial_source',
        'alertas_operacionais',
        'alertas_monitoramento',
        'email_consulta_concluida',
        'whatsapp_avisos',
        'resumo_periodico',
        'alertas_severidade_minima',
        'resumo_frequencia',
        'alertas_monitoramento_cadencia',
        'alertas_certidao_antecedencia',
        'alertas_certidao_pos_vencimento',
        'ultimo_resumo_em',
        'ultimo_resumo_monitoramento_em',
        'ultimo_relatorio_vigilancia_em',
        'agenda_token',
        'agenda_token_em',
        'dashboard_prefs',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Número novo = confirmação nova. Compara a forma canônica para que trocar só a máscara
     * ("(67) 99999-8888" × "67999998888") não derrube a verificação. Mora no model para cobrir todo
     * escritor (perfil, tela de verificação, edição do admin). docs/plataforma/verificacao-celular.md
     */
    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->exists && $user->isDirty('telefone') && ! $user->isDirty('telefone_verificado_em')
                && \App\Support\TelefoneBr::canonico($user->getOriginal('telefone')) !== \App\Support\TelefoneBr::canonico($user->telefone)) {
                $user->telefone_verificado_em = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // Fora de fillable: perfil e cadastro não podem remover a exigência.
            'password_change_required' => 'boolean',
            'credits' => 'float',
            'terms_accepted_at' => 'datetime',
            'marketing_opt_in' => 'boolean',
            'marketing_opt_in_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'anonimizado_em' => 'datetime',
            'is_admin' => 'boolean',
            'origem_utm' => 'array',
            'bloqueado_em' => 'datetime',
            'telefone_verificado_em' => 'datetime',
            'exige_celular_em' => 'datetime',
            'suspeita_em' => 'datetime',
            'trial_used' => 'boolean',
            'trial_started_at' => 'datetime',
            'trial_expires_at' => 'datetime',
            'bonus_expira_em' => 'datetime',
            'trial_credits_granted' => 'float',
            'trial_credits_remaining' => 'float',
            'trial_credits_expired' => 'float',
            'credito_campanha_restante' => 'float',
            'credito_campanha_concedido' => 'float',
            'credito_campanha_expirado' => 'float',
            'credito_campanha_estornado' => 'float',
            'credito_campanha_expira_em' => 'datetime',
            'alertas_operacionais' => 'boolean',
            'alertas_monitoramento' => 'boolean',
            'email_consulta_concluida' => 'boolean',
            'whatsapp_avisos' => 'boolean',
            'avisos_admin_email' => 'boolean',
            'resumo_periodico' => 'boolean',
            'ultimo_resumo_em' => 'datetime',
            'ultimo_resumo_monitoramento_em' => 'datetime',
            'ultimo_relatorio_vigilancia_em' => 'datetime',
            'agenda_token_em' => 'datetime',
            'dashboard_prefs' => 'array',
        ];
    }

    /**
     * Cadências do alerta de monitoramento processual.
     *
     * `imediato` — prazo/decisão sai na hora; o resto no digest diário. É o default e o que o
     * produto vende. `diario` — nada sai na hora, tudo espera o digest das 18h. `semanal` — tudo
     * espera o resumo de segunda, agrupado por cliente.
     *
     * O aviso de VÉSPERA de prazo ignora a cadência: a data já está marcada e não volta.
     * Ver docs/verticais/advocacia/feats/digest-e-alertas.md.
     */
    public const CADENCIAS_MONITORAMENTO = ['imediato', 'diario', 'semanal'];

    /** Cadência efetiva — valor fora do vocabulário degrada para o default, nunca para silêncio. */
    public function cadenciaMonitoramento(): string
    {
        $cadencia = (string) ($this->alertas_monitoramento_cadencia ?? '');

        return in_array($cadencia, self::CADENCIAS_MONITORAMENTO, true) ? $cadencia : 'imediato';
    }

    /**
     * Faixas de aviso ANTES do vencimento de certidão (dias restantes), maior → menor.
     *
     * A coluna guarda CSV de faixas, não o nome de um preset — ver o comentário na migration.
     * Valor fora das escadas oferecidas degrada para o default do produto, nunca para silêncio:
     * lista vazia aqui apagaria o aviso de vencimento inteiro sem o usuário ter pedido isso.
     *
     * @return list<int>
     */
    public function faixasCertidaoAntes(): array
    {
        $bruto = $this->alertas_certidao_antecedencia;

        // NULL = nunca mexeu na tela → default do produto. Escolha explícita fora do catálogo
        // (escada aposentada, lixo na coluna) cai no mesmo lugar.
        $faixas = $bruto === null || ! array_key_exists(trim((string) $bruto), (array) config('certidoes.alerta_escadas_antes', []))
            ? array_map('intval', (array) config('certidoes.alerta_faixas', [15, 7, 1]))
            : self::faixasDeCsv($bruto);

        if ($faixas === []) {
            $faixas = array_map('intval', (array) config('certidoes.alerta_faixas', [15, 7, 1]));
        }

        rsort($faixas);

        return $faixas;
    }

    /**
     * Faixas de lembrete DEPOIS do vencimento (dias corridos desde que venceu), menor → maior.
     *
     * Lista VAZIA é resposta legítima aqui, ao contrário de `faixasCertidaoAntes()`: "não lembrar
     * depois de vencida" é uma das escadas oferecidas, e devolvê-la vazia é o que faz o detector
     * parar no dia do vencimento.
     *
     * @return list<int>
     */
    public function faixasCertidaoPosVencimento(): array
    {
        $bruto = $this->alertas_certidao_pos_vencimento;

        // NULL = default do produto. String VAZIA é escolha legítima ("não lembrar depois") e
        // sobrevive: só o que NÃO está no catálogo é descartado.
        if ($bruto === null || ! array_key_exists(trim((string) $bruto), (array) config('certidoes.alerta_escadas_pos', []))) {
            $bruto = implode(',', (array) config('certidoes.alerta_faixas_pos', [1, 7, 15]));
        }

        $faixas = self::faixasDeCsv($bruto);
        sort($faixas);

        return $faixas;
    }

    /**
     * CSV de faixas → inteiros positivos únicos. Item não numérico, zero ou negativo cai fora:
     * faixa 0 colidiria com "vence hoje" e negativa inverteria o sentido da comparação.
     *
     * @return list<int>
     */
    private static function faixasDeCsv(?string $csv): array
    {
        $itens = array_filter(array_map('trim', explode(',', (string) $csv)), fn ($i) => $i !== '');
        $faixas = [];

        foreach ($itens as $item) {
            if (! is_numeric($item)) {
                continue;
            }
            $n = (int) $item;
            if ($n > 0 && ! in_array($n, $faixas, true)) {
                $faixas[] = $n;
            }
        }

        return $faixas;
    }

    /**
     * Verticais de conta — dirigem empacotamento (sidebar/planos/labels), nunca gate de compra.
     *
     * `outro` (2026-08-16) é a saída de quem não é nenhuma das quatro: a área digitada fica em
     * `persona_outro` e a navegação cai no default de `visaoNavegacao()`. Sem ele, quem vem de
     * banco, seguradora ou RH escolhia "minha própria empresa" e sumia da leitura de funil.
     */
    public const PERSONAS = ['empresa', 'advogado', 'contador', 'imobiliaria', 'outro'];

    public function isAdvogado(): bool
    {
        return $this->persona === 'advogado';
    }

    /**
     * Visões de navegação — empacotam a sidebar, nunca gate de compra (mesma regra
     * de PERSONAS). Ver docs/plataforma/sidebar.md.
     *
     * A visão é SUBTRATIVA desde 2026-07-28: `advogado` recebe a seção FISCAL
     * COLAPSADA (EFD/XML/Clearance/BI não entram no dia a dia de contencioso), com
     * os MESMOS itens da visão contador — o blade lista tudo uma vez só e a visão
     * mexe apenas em `collapsible`/`open`. Antes era aditiva (acrescentava uma seção
     * CONTENCIOSO cujo item "Consulta" apontava pro mesmo destino da seção CONSULTAS)
     * e por isso não pagava o próprio custo. Colapsar não é esconder: um clique abre,
     * o Ctrl+K é agnóstico de visão e a rota segue acessível por URL.
     */
    public const VISOES = ['advogado', 'contador', 'imobiliaria'];

    /**
     * Rótulo de cada visão no seletor da sidebar. **Fonte única** — o blade itera este mapa em vez
     * de repetir a lista, que era como `VISOES` e o menu divergiam ao acrescentar uma visão.
     *
     * @var array<string,string>
     */
    public const VISOES_LABEL = [
        'advogado' => 'Advogado',
        'contador' => 'Contador',
        'imobiliaria' => 'Imobiliária',
    ];

    /**
     * Rótulo curto para a faixa segmentada do topo da sidebar (2026-08-08): três colunas dentro
     * de 256px dão ~64px de texto por chip, e "Imobiliária" estoura. Só entra aqui quem NÃO cabe
     * — o blade lê `VISOES_LABEL_CURTA[$v] ?? VISOES_LABEL[$v]`, então visão nova continua
     * aparecendo sem precisar tocar neste mapa. `VISOES_LABEL` segue sendo o rótulo por extenso
     * (title/aria do chip), esta é a redução visual, não uma segunda lista de visões.
     *
     * @var array<string,string>
     */
    public const VISOES_LABEL_CURTA = [
        'imobiliaria' => 'Imóvel',
    ];

    /**
     * Visões em que a seção FISCAL nasce COLAPSADA. Imobiliária entra pelo mesmo motivo do
     * advogado: quem intermedeia compra e venda não consome EFD/XML/Clearance/BI. Continua sendo
     * empacotamento — colapsar não é esconder, e nenhuma rota vira gate de compra.
     *
     * @var array<int,string>
     */
    public const VISOES_SEM_FISCAL = ['advogado', 'imobiliaria'];

    /**
     * Visões em que a seção DIREITO nasce recolhida. Contador prioriza o fluxo fiscal; imobiliária
     * prioriza as operações transversais de consulta. Advogado abre o bloco processual de saída.
     * Continua sendo empacotamento, nunca permissão.
     *
     * @var array<int,string>
     */
    public const VISOES_SEM_DIREITO = ['contador', 'imobiliaria'];

    /**
     * Visão efetiva do menu. Guardada em `dashboard_prefs['visao']` (coluna jsonb
     * que já existe — nenhuma migration nem ALTER em `users` foi necessária) e,
     * quando ausente, derivada da persona: quem já usa o produto não vê diferença.
     */
    public function visaoNavegacao(): string
    {
        $salva = $this->dashboard_prefs['visao'] ?? null;
        // API é um espaço; preservar a profissão ao visitar uma ferramenta por link direto.
        if ($salva === 'api') {
            $salva = $this->dashboard_prefs['visao_plataforma'] ?? $this->persona;
        }

        if (is_string($salva) && in_array($salva, self::VISOES, true)) {
            return $salva;
        }

        return in_array($this->persona, self::VISOES, true) ? $this->persona : 'contador';
    }

    /**
     * A seção FISCAL nasce colapsada nesta visão? Nome antigo (`veContencioso`) descrevia o único
     * caso que existia; com a imobiliária a pergunta passou a ser sobre o FISCAL, não sobre
     * contencioso.
     */
    public function fiscalColapsado(): bool
    {
        return ! self::secoesAbertasPara($this->visaoNavegacao())['fiscal'];
    }

    /** A seção DIREITO nasce colapsada nesta visão? */
    public function direitoColapsado(): bool
    {
        return ! self::secoesAbertasPara($this->visaoNavegacao())['direito'];
    }

    /**
     * Quais seções da sidebar nascem ABERTAS numa visão. **Único lugar que nega os mapas
     * `VISOES_SEM_*`** — consumido pelos dois métodos acima, pela resposta AJAX de
     * `salvarVisao` e pelo `data-secoes` de cada chip da faixa (o JS pinta a troca na hora,
     * sem esperar o POST voltar). Repetir essa negação em qualquer um dos três divergiria na
     * primeira visão acrescentada.
     *
     * @return array<string,bool>
     */
    public static function secoesAbertasPara(string $visao): array
    {
        return [
            'fiscal' => ! in_array($visao, self::VISOES_SEM_FISCAL, true),
            'direito' => ! in_array($visao, self::VISOES_SEM_DIREITO, true),
        ];
    }

    /*
     * `DASHBOARD_PREFS_DEFAULT` e `dashboardPrefs()` saíram em 2026-08-12 junto com o painel
     * "Personalizar" do dashboard (checkbox de card visível e de atalho fixado). A coluna
     * `dashboard_prefs` CONTINUA em uso — é onde `visao` mora —, e as chaves `cards`/`atalhos_*`
     * de contas antigas seguem gravadas lá sem serem lidas. Não limpar: são inofensivas, e uma
     * migration de dados para apagar preferência morta é risco sem retorno.
     */

    protected function cnpj(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value ? Documento::normalizar($value) : null,
        );
    }

    // Relacionamentos
    public function clientes()
    {
        return $this->hasMany(Cliente::class);
    }

    public function subscription()
    {
        return $this->hasOne(\App\Models\AccountSubscription::class);
    }

    public function accountMembership()
    {
        return $this->hasOne(AccountMember::class);
    }

    public function ownedAccount()
    {
        return $this->hasOne(Account::class, 'owner_user_id');
    }

    /** Identidade individual do login; dados e cobrança podem pertencer ao owner da conta. */
    public function accountOwner(): self
    {
        return \App\Support\Monitoramento\LeituraProcessos::lembrar('conta:'.($this->id !== null ? 'usuario:'.$this->id : 'objeto:'.spl_object_id($this)), function () {
            $membership = $this->relationLoaded('accountMembership')
                ? $this->accountMembership
                : $this->accountMembership()->with('account.owner')->first();

            return $membership?->account?->owner ?? $this;
        });
    }

    // Helper - mantém compatibilidade com código antigo
    public function empresas()
    {
        return $this->clientes();
    }

    /**
     * Retorna a empresa propria do usuario (is_empresa_propria = true).
     */
    public function empresaPropria(): ?Cliente
    {
        return $this->clientes()
            ->where('is_empresa_propria', true)
            ->first();
    }

    public function hasActiveTrial(): bool
    {
        return $this->trial_used
            && $this->trial_expires_at !== null
            && ($this->trial_started_at === null || now()->gte($this->trial_started_at))
            && now()->lt($this->trial_expires_at);
    }

    public function isTrialExpired(): bool
    {
        return $this->trial_used
            && $this->trial_expires_at !== null
            && now()->gte($this->trial_expires_at);
    }

    public function sendPasswordResetNotification($token)
    {
        $this->notify(new ResetPasswordQueued($token));
    }

    public function sendEmailVerificationNotification()
    {
        $this->notify(new VerifyEmailQueued);
    }

    /**
     * Perfil de FUNCIONÁRIO. `cliente` é todo mundo que paga (ou testa) a plataforma;
     * `marketing` é quem trabalha na OficialData e só cuida de quem chegou agora.
     */
    public const PERFIL_CLIENTE = 'cliente';

    public const PERFIL_MARKETING = 'marketing';

    public const PERFIS = [
        self::PERFIL_CLIENTE => 'Cliente',
        self::PERFIL_MARKETING => 'Marketing',
    ];

    /**
     * CHAPÉU da navegação — o TRABALHO que a pessoa veio fazer, derivado da ROTA.
     *
     * Não é preferência e não se escolhe: quem decide é onde a pessoa está. Dentro do console a
     * sidebar é o console; dentro do painel de marketing ela é o painel de marketing; no resto é o
     * menu do produto. Um seletor a mais seria um estado para lembrar e sincronizar com a URL — e
     * as duas coisas divergiriam no primeiro deep link (abrir /app/admin com o chapéu Cliente
     * gravado daria o menu errado sobre a tela certa).
     *
     * Não confundir com VISÃO (`VISOES`): aquilo é a vertical do produto (advogado, contador,
     * imobiliária — mesmo trabalho, público diferente), continua sendo escolha da pessoa, e só
     * existe dentro do chapéu `cliente`.
     *
     * 🔴 Empacotamento de menu, nunca permissão: a checagem aqui existe para o menu não montar o
     * console para quem não é operador, e quem barra rota segue sendo EnsureAdmin /
     * EnsureMarketing / EnforceAccountAccess.
     */
    public function chapeuParaCaminho(?string $caminho): string
    {
        $caminho = '/'.trim((string) $caminho, '/');

        if ($this->is_admin && str_starts_with($caminho, '/app/admin')) {
            return 'admin';
        }

        // /app/whatsapp mora fora do prefixo /app/marketing (gate próprio, ver podeAcessarWhatsapp),
        // mas o CHAPÉU é o mesmo — admin herda, e não existe uma terceira árvore de sidebar só
        // pra 1 tela. Override fora do padrão admin/marketing (via whatsapp_agentes) cai no chapéu
        // cliente aqui — perde a sidebar dedicada, não o acesso à página.
        if ($this->podeAcessarMarketing() && (str_starts_with($caminho, '/app/marketing') || str_starts_with($caminho, '/app/whatsapp'))) {
            return 'marketing';
        }

        return 'cliente';
    }

    public function ehMarketing(): bool
    {
        return $this->perfil === self::PERFIL_MARKETING;
    }

    /**
     * Quem entra em /app/marketing. O admin entra por herança — ele já enxerga tudo que está lá
     * pelo console, e travá-lo fora criaria a situação absurda de o dono do produto não conseguir
     * conferir a tela que ele mesmo entregou para a equipe.
     */
    public function podeAcessarMarketing(): bool
    {
        return $this->is_admin || $this->ehMarketing();
    }

    /**
     * Gate da Busca Processual Nacional no canvas e nas Consultas (piloto, 17/11/2026): só admin ou
     * o user 1. É a MESMA porta usada no resolvedor que injeta o item, no endpoint que dispara e no
     * catálogo de Consultas — fail-closed, para que esconder na tela nunca seja a única defesa.
     */
    public function podeBuscaNacional(): bool
    {
        // Conta em cortesia (piloto com teto de buscas) entra enquanto sobrar cortesia.
        return $this->buscasNacionaisPermitidas() !== 0;
    }

    /** Quantas buscas nacionais a conta pode pedir agora: `null` = sem teto; cortesia = o que sobra dela. */
    public function buscasNacionaisPermitidas(): ?int
    {
        return $this->is_admin || $this->getKey() === 1
            ? null
            : \App\Support\Api\CortesiaBuscaNacional::restantes($this);
    }

    /**
     * Inbox de WhatsApp (`/app/whatsapp`). Padrão = admin ou marketing, igual ao console de
     * marketing — mas aqui o dono pode ajustar pessoa a pessoa via `whatsapp_agentes`
     * ({@see \App\Models\WhatsappAgente}): uma linha `ativo=false` revoga um admin/marketing
     * específico, `ativo=true` libera alguém fora do padrão. Sem linha, vale só o padrão.
     */
    public function podeAcessarWhatsapp(): bool
    {
        $override = \App\Models\WhatsappAgente::where('user_id', $this->id)->value('ativo');

        if ($override !== null) {
            return (bool) $override;
        }

        return $this->is_admin || $this->ehMarketing();
    }

    /**
     * E-mail deste usuário, com uma porta: o AVISO DE OPERAÇÃO (`App\Notifications\*Admin`) não
     * chega a quem tem `avisos_admin_email = false` — admin no console, fora do plantão.
     *
     * A porta é aqui, no destino, porque os avisos saem por `User::where('is_admin', true)` em
     * cerca de vinte lugares, e filtro que cada remetente precisa lembrar um dia fica de fora.
     * `=== false` de propósito: coluna ausente (lida antes do ALTER) não cala ninguém.
     */
    public function routeNotificationForMail(?\Illuminate\Notifications\Notification $notification = null): ?string
    {
        if ($notification !== null
            && $this->avisos_admin_email === false
            && str_ends_with(class_basename($notification), 'Admin')) {
            return null;
        }

        return $this->email;
    }

    /**
     * Chat de Telegram deste usuário — o canal de plantão do OPERADOR.
     *
     * Devolve `null` para todo mundo que não seja o operador, e é o `null` que importa: os avisos
     * de plantão saem por `Notification::send($admins, …)`, um envio por admin, todos apontando
     * para o MESMO chat. Sem esta porta, um segundo admin transformaria cada aviso em duas
     * mensagens idênticas no bolso da mesma pessoa.
     *
     * Não há coluna nova: o destino é um só e vive no `.env`. Se um dia cada usuário tiver o seu,
     * este método passa a ler a coluna e nada mais muda.
     */
    public function routeNotificationForTelegram(): ?string
    {
        if (! $this->is_admin) {
            return null;
        }

        $operador = trim((string) config('telegram.bot.operador_user_id'));

        if ($operador !== '' && (int) $operador !== (int) $this->id) {
            return null;
        }

        $chat = trim((string) config('telegram.bot.chat_id'));

        return $chat === '' ? null : $chat;
    }
}
