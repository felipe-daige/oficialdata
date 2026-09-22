@php
    $corStatus = ['aberta' => '#0b1f3a', 'aguardando' => '#b45309', 'resolvida' => '#15803d'];
    $rotuloStatus = ['aberta' => 'Aberta', 'aguardando' => 'Aguardando', 'resolvida' => 'Resolvida'];
@endphp
@forelse($conversas as $c)
    @php
        $ativa = $conversaSelecionada && $conversaSelecionada->id === $c->id;
        $nome = $c->rotulo();
        $partes = array_values(array_filter(preg_split('/\s+/', trim((string) ($c->apelido ?: $c->nome_perfil))) ?: []));
        $sigla = $partes === []
            ? mb_strtoupper(mb_substr((string) ($c->telefone_e164 ?: '??'), -2))
            : mb_strtoupper(mb_substr($partes[0], 0, 1).mb_substr((string) (count($partes) > 1 ? end($partes) : ''), 0, 1));
    @endphp
    <li>
        <button type="button" data-wa-abrir="{{ $c->id }}"
                class="w-full text-left px-3 py-2.5 flex items-start gap-2.5 hover:bg-gray-50 {{ $ativa ? 'bg-gray-100' : '' }}">
            <span class="relative shrink-0 w-9 h-9 rounded-full overflow-hidden flex items-center justify-center text-white text-sm font-bold"
                  style="background-color:{{ $corStatus[$c->status] ?? '#334155' }}">
                {{ $sigla }}
                @if($c->foto_perfil_url)
                    {{-- A URL da foto do WhatsApp expira (parâmetro `oe=` na querystring). Quando
                         isso acontece o onerror descarta a <img> e as iniciais que já estão por
                         baixo reaparecem sozinhas — sem imagem quebrada e sem JS de página. --}}
                    <img src="{{ $c->foto_perfil_url }}" alt="" loading="lazy"
                         class="absolute inset-0 w-full h-full object-cover"
                         onerror="this.remove()">
                @endif
            </span>
            <span class="min-w-0 flex-1">
                <span class="flex items-center justify-between gap-2">
                    <span class="font-semibold text-sm text-gray-900 truncate">{{ $nome }}</span>
                    @if($c->nao_lidas > 0)
                        <span class="shrink-0 inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full text-white text-sm font-bold" style="background-color:#dc2626">{{ $c->nao_lidas }}</span>
                    @endif
                </span>
                <span class="block text-sm text-gray-500 truncate">{{ $c->ultima_mensagem_preview ?: '—' }}</span>
                <span class="block text-sm mt-0.5" style="color:{{ $corStatus[$c->status] ?? '#6b7280' }}">
                    {{ $rotuloStatus[$c->status] ?? $c->status }}
                    @if($c->atribuido_a)
                        · {{ $c->atribuidoA?->name }}
                    @endif
                </span>
            </span>
        </button>
    </li>
@empty
    <li class="p-4 text-sm text-gray-500">Nenhuma conversa aqui.</li>
@endforelse
