<section class="colab-card" aria-labelledby="colab-etapas-titulo" id="tarefa-etapas-{{ $assunto->id }}">
    <div class="colab-item-top"><h2 id="colab-etapas-titulo">O que precisa ser feito</h2><span class="colab-muted">{{ $total ? "$feitas de $total etapas concluídas" : 'Defina os passos da entrega' }}</span></div>
    @if($total)
        <progress class="colab-check-progress" max="{{ $total }}" value="{{ $feitas }}" aria-label="Etapas concluídas"></progress>
        <ol class="colab-checklist">
            @foreach($etapas as $etapa)
                <li class="{{ $etapa['concluida'] ? 'is-done' : '' }}">
                    @if($podeExecutar && $assunto->status === 'em_andamento')
                        <form action="{{ route('app.tarefas.produtividade', $assunto->id) }}" method="POST" data-colaboracao-acao data-tarefa-acao="{{ $etapa['id'] }}">
                            @csrf<input type="hidden" name="versao" value="{{ $versao }}"><input type="hidden" name="acao" value="marcar"><input type="hidden" name="etapa_id" value="{{ $etapa['id'] }}">
                            <button class="colab-check" type="submit" aria-pressed="{{ $etapa['concluida'] ? 'true' : 'false' }}" aria-label="{{ $etapa['concluida'] ? 'Reabrir' : 'Concluir' }} etapa: {{ $etapa['titulo'] }}"><span class="colab-check-mark" aria-hidden="true">{{ $etapa['concluida'] ? '✓' : $loop->iteration }}</span><span class="colab-check-title">{{ $etapa['titulo'] }}</span></button>
                        </form>
                    @else<span class="colab-check" aria-label="{{ $etapa['concluida'] ? 'Concluída' : 'Pendente' }}">{{ $etapa['concluida'] ? '✓' : $loop->iteration }}</span>@endif
                    @unless($podeExecutar && $assunto->status === 'em_andamento')<span>{{ $etapa['titulo'] }}</span>@endunless
                </li>
            @endforeach
        </ol>
        <p class="colab-muted">{{ match($assunto->status) { 'pendente' => 'Inicie a tarefa para marcar as etapas conforme executa.', 'em_revisao' => 'Etapas concluídas na entrega. Aguardando revisão.', 'concluida' => 'Entrega aprovada. As etapas foram preservadas no histórico.', 'cancelada' => 'As etapas registradas foram preservadas.', default => $feitas === $total ? 'Etapas concluídas. Registre a entrega para revisão.' : 'Conclua cada etapa antes de entregar para revisão.' } }}</p>
    @else<p class="colab-muted">{{ $editavel ? 'Divida a entrega em passos curtos para orientar quem vai executar.' : 'Siga a entrega esperada abaixo. Esta tarefa ainda não tem etapas cadastradas.' }}</p>@endif
    @if($editavel)
        <details class="colab-plan" @if(!$total) open @endif><summary>{{ $total ? 'Editar etapas e estimativa' : 'Adicionar etapas e estimativa' }}</summary>
            <form action="{{ route('app.tarefas.produtividade', $assunto->id) }}" method="POST" data-colaboracao-acao data-tarefa-acao="planejar">
                @csrf<input type="hidden" name="versao" value="{{ $versao }}"><input type="hidden" name="acao" value="planejar">
                <div class="colab-field"><label for="colab-etapas">Etapas da execução</label><textarea id="colab-etapas" name="etapas" maxlength="10000" placeholder="Conferir os documentos recebidos&#10;Analisar os pontos de atenção&#10;Preparar a entrega para revisão">{{ implode("\n", array_column($etapas, 'titulo')) }}</textarea><p class="colab-muted">Uma etapa por linha, até 30 etapas. Etapas sem alteração mantêm a conclusão.</p></div>
                <div class="colab-field"><label for="colab-estimativa">Tempo estimado em minutos <span class="colab-muted">(opcional)</span></label><input id="colab-estimativa" name="estimativa_minutos" type="number" min="1" max="10080" inputmode="numeric" placeholder="Ex.: 45" value="{{ $produtividade['estimativa_minutos'] }}"></div>
                <button class="colab-btn" type="submit">Salvar plano de trabalho</button>
            </form>
        </details>
    @endif
</section>
