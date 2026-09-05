{{-- Aviso de base fiscal defasada — some e volta pelo JS (`data-dashboard-stale`), porque a
     condição depende do recorte escolhido no filtro logo acima.

     Refeito em 2026-08-12. A versão anterior era uma caixa âmbar de sangria inteira com cor por
     `style` inline, ícone num círculo e um botão que também era âmbar: o único bloco da tela que
     não parecia um card, gritando mais que os KPIs que ele deveria contextualizar. Aqui ele usa a
     mesma moldura de todo card do painel (branco, borda cinza, cabeçalho) e reserva o âmbar para
     o ponto e para a barra de acento — sinaliza sem competir.

     Fica ABAIXO do filtro de propósito: o texto fala do recorte selecionado ("o recorte de 6
     meses foi ancorado nessa data"), então lê-lo antes de ver o filtro é lê-lo sem contexto.

     Os ganchos `data-dashboard-stale*` são contrato com o dashboard.js (renderDefasagem) — mexer
     nos nomes aqui quebra a troca de período sem erro visível. --}}
<div data-dashboard-stale role="status"
     class="{{ $dadosDesatualizados ? '' : 'hidden' }} bg-white rounded border border-gray-300 overflow-hidden mb-4 sm:mb-6">
    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center gap-2">
        <span class="w-1.5 h-1.5 rounded-full shrink-0" style="background-color:#b45309;"></span>
        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Base fiscal desatualizada</span>
    </div>
    <div class="px-4 py-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
        <p class="min-w-0 text-xs leading-5 text-gray-600" data-dashboard-stale-copy>
            @if($referenciaFiscal)
                A movimentação mais recente é de <strong class="font-semibold text-gray-900" data-dashboard-stale-date>{{ $referenciaFiscal->format('d/m/Y') }}</strong>.
                @if($periodoAncorado)
                    O recorte de <span data-dashboard-stale-period>{{ $periodoAtual }} meses</span> foi ancorado nessa data, não nos meses atuais.
                @else
                    O período selecionado ainda inclui essa base, mas não há movimentação fiscal mais recente.
                @endif
            @endif
        </p>
        <a href="/app/importacao/efd" data-link
           class="shrink-0 inline-flex items-center justify-center min-h-[36px] px-3 py-2 border border-gray-300 rounded text-xs font-semibold text-gray-700 hover:bg-gray-50 hover:border-gray-400 transition-colors">
            Importar EFD atualizada
        </a>
    </div>
</div>
