@push('structured-data')
    @include('landing_page.partials.breadcrumb-schema', [
        'trail' => [
            ['name' => 'Início', 'url' => url('/')],
            ['name' => 'Política de Privacidade', 'url' => url('/privacidade')],
        ],
    ])
@endpush

<section class="bg-gray-100 min-h-screen">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12">
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-3 border-b border-gray-200">
                <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">OficialData</p>
                <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide mt-1">{{ \App\Support\DocumentoLegal::titulo(\App\Support\DocumentoLegal::PRIVACIDADE) }}</h1>
                <p class="text-xs text-gray-500 mt-1">{{ \App\Support\DocumentoLegal::resumo(\App\Support\DocumentoLegal::PRIVACIDADE) }}</p>
                <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] uppercase tracking-wide text-gray-500">
                    <a href="{{ route('inicio') }}" class="hover:underline" style="color: #1e4fa0">Início</a>
                    <span>/</span>
                    <span>Política de Privacidade</span>
                </div>
            </div>

            @include('legal.partials.selo-versao', ['documento' => \App\Support\DocumentoLegal::PRIVACIDADE])

            {{-- O TEXTO vive em legal/conteudo/privacidade.blade.php — mesmo parcial que o leitor
                 em modal dentro do app usa. Não duplicar cláusula aqui. --}}
            <div class="p-4 sm:p-6 space-y-6 text-sm text-gray-700 leading-relaxed">
                @include('legal.conteudo.privacidade')
                <div class="pt-4 border-t border-gray-200">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-3">Continuar navegação</p>
                    <div class="flex flex-col sm:flex-row gap-3">
                        <a href="{{ route('agendar') }}" class="bg-gray-800 text-white hover:bg-gray-700 rounded text-sm font-medium px-4 py-3 text-center">
                            Falar com especialista
                        </a>
                        <a href="{{ route('inicio') }}" class="bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm font-medium px-4 py-3 text-center">
                            Voltar ao início
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
