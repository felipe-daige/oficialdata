<section class="rel-card rel-produto" aria-labelledby="rel-judicial-titulo" data-relatorio-judicial-card>
    <div class="rel-produto__identidade">
        <span class="rel-produto-icone" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="m8 3 7 7m-9-1 7 7m-7-7 6-6 4 4-6 6M4 21h16M7 18h10M14 11l6 6"/></svg></span>
        <div>
            <h3 class="rel-card__nome" id="rel-judicial-titulo">Judicial</h3>
            <p class="rel-card__descricao">Processos de um CPF ou CNPJ, organizados por origem, situação e participação.</p>
            <div class="rel-produto__inclui"><span class="rel-produto__rotulo">Inclui</span><span class="rel-produto__item">1 CPF ou CNPJ</span><span class="rel-produto__item">Cobertura declarada</span><span class="rel-produto__item">Relatório PDF</span></div>
            @unless($atorRelatorios?->is_admin)<span class="rel-selo" style="background-color:#e5e7eb;color:#374151">Em breve</span>@endunless
        </div>
    </div>
    <div class="rel-produto__oferta"><div class="rel-card__preco"><strong>A partir de R$ 9,90</strong><span>serviço + fontes sob orçamento</span></div><p class="rel-ajuda">Certidões, Varredura ou Dossiê aprofundado.</p></div>
    <div class="rel-card__rodape">
        @if($atorRelatorios?->is_admin)
            <a href="{{ route('app.relatorios.judicial') }}" class="rel-btn rel-btn--primario" data-link>Escolher Judicial <span aria-hidden="true">→</span></a>
        @else
            <button type="button" class="rel-btn rel-btn--secundario" disabled>Disponível em breve</button>
        @endif
    </div>
</section>
