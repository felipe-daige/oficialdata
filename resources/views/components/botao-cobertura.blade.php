@props([
    // Expressão JS que ABRE o modal. Cada tela tem o seu controle (o painel e o acervo usam o
    // toggler genérico do componente; a vigilância tem o `vigilanciaCaixa`, que também trava o
    // scroll e coordena os outros modais dela), mas o GATILHO é o mesmo desenho e o mesmo rótulo.
    'acao' => "coberturaModal('modal-cobertura-processos', true)",
    // Rótulo curto no celular. Vale onde o botão divide a fileira com outro (painel e acervo);
    // onde ele é o único da faixa e ocupa a largura inteira, "Cobertura" sozinho num botão de
    // 300px lê como rótulo cortado — aí a tela passa `:compacto="false"`.
    'compacto' => true,
])

{{-- ═══ Gatilho canônico da cobertura ═══
     "Vocês atendem o meu tribunal, e quanto custa lá?" reaparece a cada visita, e as TRÊS telas do
     produto processual (painel, acervo e vigilância) respondem do MESMO jeito: mesmo rótulo, mesmo
     lugar (canto direito da faixa navy) e mesmo esqueleto de modal (`x-modal-cobertura`).

     Antes disto o painel escondia a resposta num link dentro do subtítulo, o acervo não tinha
     gatilho nenhum — quem entrava direto nele (destino de metade dos links do produto) não tinha
     como descobrir a cobertura sem voltar uma tela — e a vigilância tinha a cópia do botão colada
     na própria view.

     Desenho: ação SECUNDÁRIA sobre a faixa navy (`x-botao-faixa`) = contorno claro translúcido; a
     principal é a branca sólida — docs/plataforma/design-system/README.md. --}}
<x-botao-faixa :attributes="$attributes" onclick="{{ $acao }}">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"
         style="color: rgba(255,255,255,0.7)">
        <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 16v-4m0-4h.01"/>
    </svg>
    {{-- Em meia coluna de 390px o rótulo inteiro quebrava em duas linhas e o botão ficava com o
         dobro da altura do vizinho da mesma fileira. --}}
    @if($compacto)
        <span class="sm:hidden">Cobertura</span>
        <span class="hidden sm:inline">Cobertura e limites</span>
    @else
        Cobertura e limites
    @endif
</x-botao-faixa>
