@php
    /**
     * Um token da conta, como card (docs/plataforma/api/tela-tokens.md §3).
     *
     * O campo nasce mascarado pelo servidor; o texto só chega pelo `revelar`. Token emitido antes
     * de 2026-10-15 não tem cópia cifrada — os botões ficam desligados e o aviso diz o que fazer.
     *
     * @var \App\Models\ApiToken $token
     * @var array<string, string> $nomePorSlug  slug → nome de gente (chave crua nunca vai à tela)
     * @var bool $primeiro
     */
    use App\Support\HoraBr;
    use Illuminate\Support\Js;

    $revelavel = $token->revelavel();

    $mascara = $token->prefixo !== null && $token->ultimos4 !== null
        ? $token->prefixo.str_repeat('•', 20).$token->ultimos4
        : 'não identificado';

    // Selo pelo que importa para quem decide revogar: vence logo? não vence nunca? já venceu?
    if ($token->expirado()) {
        [$selo, $tom] = ['Expirado', 'red'];
    } elseif ($token->expires_at === null) {
        [$selo, $tom] = ['Sem prazo', 'amber'];
    } else {
        $dias = (int) ceil(($token->expires_at->getTimestamp() - now()->getTimestamp()) / 86400);
        [$selo, $tom] = $dias <= 30
            ? ['Expira em '.$dias.($dias === 1 ? ' dia' : ' dias'), 'amber']
            : ['Ativo', 'green'];
    }
@endphp
<article class="tk-token" @unless ($primeiro) style="border-top: 1px solid var(--ui-border-soft);" @endunless
         data-revelavel-raiz data-revelar-url="{{ \App\Support\Api\PortalApi::rota('app.apis.tokens.revelar', $token->id) }}"
         data-revelavel-nome="{{ $token->name }}">
    <div class="tk-token__topo">
        <div class="tk-token__id">
            <span class="tk-icone" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8.7-8.7"/><path d="m16 7 3 3"/><path d="m14 9 2 2"/>
                </svg>
            </span>
            <div style="min-width: 0;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
                    <h4 class="tk-token__nome">{{ $token->name }}</h4>
                    <span class="tk-selo" style="color: var(--ui-tint-{{ $tom }}-text); background-color: var(--ui-tint-{{ $tom }}-bg);">{{ $selo }}</span>
                </div>
                <p class="tk-nota" style="margin: 2px 0 0;">
                    Criado{{ $token->criadoPor ? ' por '.$token->criadoPor->name : '' }} em {{ HoraBr::de($token->created_at, 'd/m/Y') }}
                </p>
            </div>
        </div>
        <div style="display: flex; flex-wrap: wrap; gap: 8px;">
            {{-- `Js::from` no confirm: nome com apóstrofo quebrava a string JS escrita à mão. --}}
            <form method="POST" action="{{ \App\Support\Api\PortalApi::rota('app.apis.tokens.destroy', $token->id) }}"
                  onsubmit="return confirm({{ Js::from('Revogar «'.$token->name.'»? Quem usa esta credencial perde o acesso imediatamente.') }});">
                @csrf
                @method('DELETE')
                <button type="submit" class="tk-botao tk-botao--perigo">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 7h16"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M6 7l1 13h10l1-13"/><path d="M9 7V4h6v3"/>
                    </svg>
                    Revogar
                </button>
            </form>
        </div>
    </div>

    @include('autenticado.apis.partials.campo-revelavel', [
        'mascara' => $mascara,
        'rotulo' => 'Token '.$token->name,
        'habilitado' => $revelavel,
    ])

    @unless ($revelavel)
        <div class="tk-aviso">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex: none; margin-top: 2px;">
                <circle cx="12" cy="12" r="9"/><path d="M12 8v5"/><path d="M12 16h.01"/>
            </svg>
            <span>
                Emitido antes da visualização: deste token guardamos só o hash, então ele não pode ser mostrado
                nem copiado de novo.
                <button type="button" class="tk-link" onclick="modalPainel('modal-novo-token', true)">Emitir um substituto</button>
                e revogar este.
            </span>
        </div>
    @endunless

    <div class="tk-meta">
        <div style="flex: 3 1 260px; min-width: 0;">
            <p class="tk-rotulo">Pode chamar</p>
            <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                {{-- `consultas:todas` desde 2026-10-16; token antigo ainda mostra as APIs dele. --}}
                @foreach ($token->slugsPermitidos() as $slug)
                    <span class="tk-chip" title="{{ $slug }}">{{ $slug === 'todas' ? 'Todas as APIs abertas' : ($nomePorSlug[$slug] ?? $slug) }}</span>
                @endforeach
            </div>
        </div>
        <div style="flex: 1 1 140px;">
            <p class="tk-rotulo">Último uso</p>
            {{-- `HoraBr`: o `->format()` cru imprimia hora de servidor, 3 h à frente de quem lê. --}}
            <p class="tk-valor">{{ HoraBr::de($token->last_used_at) ?? 'Nunca' }}</p>
        </div>
        <div style="flex: 1 1 140px;">
            <p class="tk-rotulo">Validade</p>
            <p class="tk-valor">{{ $token->expires_at ? HoraBr::de($token->expires_at, 'd/m/Y') : 'Sem prazo' }}</p>
        </div>
    </div>

</article>
