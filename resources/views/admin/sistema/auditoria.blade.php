{{-- Gaveta auditoria: a trilha inteira das ações de admin, 30 por página, como /app/admin/auditoria. --}}
@component('admin.partials.gaveta', ['id' => 'auditoria', 'parametros' => ['page'], 'titulo' => 'Auditoria', 'icone' => 'escudo', 'larga' => true])
    <p class="adm-nota">Toda ação de admin com quem fez, sobre quem e o motivo informado.</p>
    <div class="bloco">
        @forelse ($auditoria as $log)
            <div class="ln">
                <div class="tx">
                    <span class="dd">{{ $log->acao_label }}</span>
                    <span class="rt">{{ implode(', ', array_filter([$log->alvo?->name, $log->created_at ? \App\Support\HoraBr::de($log->created_at) : null, $log->admin ? 'por '.$log->admin->name : null])) }}</span>
                    @if (filled($log->motivo))
                        <span class="rt">{{ $log->motivo }}</span>
                    @endif
                </div>
            </div>
        @empty
            <p class="vazio">Sem ações registradas.</p>
        @endforelse
        @include('admin.partials.paginacao', ['lista' => $auditoria])
    </div>
@endcomponent
