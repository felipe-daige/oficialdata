<ul>
    @forelse($atividades as $a)
        <li>
            <div>
                <strong>{{ $a->acao_label }}</strong>
                <p>Pessoa: {{ $a->alvo?->name ?? 'Sem pessoa alvo' }} · Por: {{ $a->admin?->name ?? 'Responsável não registrado' }}</p>
            </div>
            <small>{{ \App\Support\HoraBr::de($a->created_at) }}</small>
        </li>
    @empty
        <li class="ac-empty">Nenhuma ação administrativa registrada.</li>
    @endforelse
</ul>
<a class="ac-link" href="/app/admin/auditoria" data-link>Ver todas as atividades</a>
