<?php

namespace App\Support;

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\User;

class AccountContext
{
    /**
     * Destino canônico de cada módulo, na ordem em que a navegação os oferece.
     * Fonte única de "para onde mando quem só tem X": usada pelo redirect pós-login,
     * pelo aceite de convite, pela logo da sidebar e pelas saídas da tela 403.
     *
     * @var array<string, array{label: string, href: string}>
     */
    public const DESTINO_POR_MODULO = [
        'painel' => ['label' => 'Dashboard', 'href' => '/app/dashboard'],
        'consultas' => ['label' => 'Consulta avulsa', 'href' => '/app/consultas'],
        'processos' => ['label' => 'Monitoramento processual', 'href' => '/app/processos'],
        'documentos' => ['label' => 'Notas fiscais', 'href' => '/app/notas'],
        'relatorios' => ['label' => 'BI Fiscal', 'href' => '/app/bi/dashboard'],
        'tarefas' => ['label' => 'Tarefas e equipe', 'href' => '/app/tarefas'],
        'clientes' => ['label' => 'Clientes', 'href' => '/app/clientes'],
    ];

    /** Rota pessoal: existe para todo login, com módulo ou sem nenhum. */
    public const ROTA_SEM_ACESSO = '/app/sem-acesso';

    /**
     * Onde o perfil de marketing começa o dia. Ele também é dono de uma conta comum, então o
     * cálculo por módulo o mandaria para o dashboard de cliente — a tela que ele nunca usa.
     */
    public const ROTA_MARKETING = '/app/marketing';

    public function __construct(
        private readonly User $actor,
        private readonly User $owner,
        private readonly Account $account,
        private readonly AccountMember $membership,
    ) {}

    public function actor(): User
    {
        return $this->actor;
    }

    public function owner(): User
    {
        return $this->owner;
    }

    public function account(): Account
    {
        return $this->account;
    }

    public function membership(): AccountMember
    {
        return $this->membership;
    }

    public function isOwner(): bool
    {
        return $this->membership->isOwner();
    }

    public function canManageTeam(): bool
    {
        return $this->membership->isAdmin();
    }

    public function permits(string $module): bool
    {
        return $this->membership->permits($module);
    }

    public function isReadOnly(): bool
    {
        return $this->membership->isReadOnly();
    }

    /**
     * Destinos que este acesso realmente abre, na ordem de DESTINO_POR_MODULO.
     *
     * @return list<array{label: string, href: string}>
     */
    public function destinosPermitidos(): array
    {
        $destinos = [];
        foreach (self::DESTINO_POR_MODULO as $modulo => $destino) {
            if ($this->permits($modulo)) {
                $destinos[] = $destino;
            }
        }

        return $destinos;
    }

    /**
     * Primeira tela útil deste acesso. Quem não tem o módulo `painel` não pode cair em
     * /app/dashboard: o gate devolveria 403 logo no login, sem saída. Sem nenhum módulo,
     * vai para a página de sem-acesso, que explica e dá contato — nunca para um erro.
     */
    public function rotaInicial(): string
    {
        if ($this->actor->ehMarketing()) {
            return self::ROTA_MARKETING;
        }

        return $this->rotaInicialDoProduto();
    }

    /**
     * A primeira tela do PRODUTO que este acesso abre, ignorando o painel de marketing.
     *
     * É o destino do "Voltar ao painel" que o console e o painel de marketing oferecem: quem
     * trabalha na OficialData também é cliente, e sair do console tem de levar ao produto — usar
     * `rotaInicial()` ali devolveria o perfil de marketing para a tela de onde ele acabou de sair.
     */
    public function rotaInicialDoProduto(): string
    {
        if ($destinoApi = \App\Support\Api\PortalApi::inicio($this->actor)) {
            return $destinoApi;
        }

        $destinos = $this->destinosPermitidos();

        return $destinos === [] ? self::ROTA_SEM_ACESSO : $destinos[0]['href'];
    }

    /** Mesmo cálculo, mas para um usuário fora do ciclo do middleware (login, aceite de convite). */
    public static function rotaInicialParaUsuario(?User $user): string
    {
        if ($user === null) {
            return self::DESTINO_POR_MODULO['painel']['href'];
        }

        if ($user->ehMarketing()) {
            return self::ROTA_MARKETING;
        }

        if ($destinoApi = \App\Support\Api\PortalApi::inicio($user)) {
            return $destinoApi;
        }

        $membership = AccountMember::where('user_id', $user->id)->first();

        // Sem membership resolvido ainda (usuário legado, primeiro acesso): o
        // ResolveAccountContext provisiona como dono no próximo request, que enxerga tudo.
        if ($membership === null) {
            return self::DESTINO_POR_MODULO['painel']['href'];
        }

        foreach (self::DESTINO_POR_MODULO as $modulo => $destino) {
            if ($membership->permits($modulo)) {
                return $destino['href'];
            }
        }

        return self::ROTA_SEM_ACESSO;
    }
}
