@use('App\Services\Rpa\PainelSessoes')

<section class="bloco adm-item">
    <h3>Chromes em Execução</h3>
    @if ($painelSessoes['inventario']['atrasado'])
        <p class="adm-aviso at">Inventário atrasado. Confira o serviço de coleta.</p>
    @endif
    <p class="rt">Inventário de {{ PainelSessoes::hora($painelSessoes['inventario']['gerado_em']) }}</p>
    @foreach ($painelSessoes['chromes'] as $chrome)
        <div class="ln">
            <div class="tx">
                <span class="dd">{{ $chrome['catalogo']['rotulo'] ?? basename(dirname($chrome['perfil'])) }}</span>
                <span class="rt">Display {{ $chrome['display'] ?? '?' }} desde {{ PainelSessoes::hora($chrome['desde'] ?? null) }}</span>
                <span class="rt">{{ $chrome['memoria_mb'] ?? '?' }} MB, CPU {{ $chrome['cpu_pct'] ?? '?' }}%, {{ $chrome['abas'] ?? '?' }} abas</span>
            </div>
            <span class="adm-selo"><span class="chip {{ $chrome['porta_escutando'] ? 'ok' : 'rs' }}">Porta {{ $chrome['porta'] ?? 'consentida' }} {{ $chrome['porta_escutando'] ? 'aberta' : 'fechada' }}</span></span>
        </div>
    @endforeach
    @forelse ($painelSessoes['vnc'] as $vnc)
        <p>VNC no display {{ $vnc['display'] }}, porta {{ $vnc['porta'] }} ({{ $vnc['escuta'] }}) desde {{ PainelSessoes::hora($vnc['desde'] ?? null) }}.</p>
    @empty
        <p class="rt">Nenhum VNC aberto.</p>
    @endforelse
</section>

<section class="bloco adm-item">
    <h3>Religador do Servidor</h3>
    @if ($religador = $painelSessoes['religador'])
        <p class="rt">Último ciclo em {{ PainelSessoes::hora($religador['ts']) }}</p>
        @foreach ($religador['atendentes'] as $nome => $registro)
            <p>{{ $nome }}, {{ $registro['decisao'] ?? '?' }}, Última tentativa em {{ PainelSessoes::hora($registro['ultima_tentativa'] ?? null) }}</p>
        @endforeach
    @else
        <p class="rt">Religador sem sinal. Confira o timer <code>rpa-religador.timer</code> no servidor.</p>
    @endif
</section>
