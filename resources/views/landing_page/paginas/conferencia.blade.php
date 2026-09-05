{{-- Destino do QR Code impresso no rodapé dos relatórios em PDF.

     Mostra SÓ o que o código assinado afirma — tipo do relatório, código de integridade e data de
     emissão. Nada sobre o alvo consultado: o PDF circula fora do produto (o contador entrega ao
     cliente final), então quem escaneia um documento achado na rua não pode aprender nada da
     carteira de ninguém. Ver `App\Support\Documento\Conferencia`. --}}
<section class="bg-gray-100 min-h-screen">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-16">

        @if($documento)
            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="px-6 py-5 border-b border-gray-200" style="background-color: #14294a;">
                    <div class="flex items-center gap-3">
                        {{-- Selo de conferido. Cor semântica inline: Tailwind v4 compila cor de
                             fundo para oklch() e não renderiza em todo browser (regra do design
                             system). --}}
                        <span class="inline-flex items-center justify-center rounded-full"
                              style="background-color: #047857; width: 34px; height: 34px;">
                            <svg width="18" height="18" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                <path d="M4 10.5l4 4 8-8" stroke="#ffffff" stroke-width="2.4"
                                      stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        <div>
                            <p class="text-white font-semibold text-lg leading-tight">Documento conferido</p>
                            <p class="text-sm leading-tight" style="color: #b8c6dd;">
                                Emitido por {{ \App\Support\Marca::dominio() }}
                            </p>
                        </div>
                    </div>
                </div>

                <dl class="divide-y divide-gray-200">
                    <div class="px-6 py-4 sm:flex sm:justify-between sm:gap-6">
                        <dt class="text-sm text-gray-500">Tipo de relatório</dt>
                        <dd class="text-sm font-medium text-gray-900 sm:text-right">{{ $documento['rotulo'] }}</dd>
                    </div>
                    <div class="px-6 py-4 sm:flex sm:justify-between sm:gap-6">
                        <dt class="text-sm text-gray-500">Emitido em</dt>
                        <dd class="text-sm font-medium text-gray-900 sm:text-right">
                            {{ $documento['emitido_em']->format('d/m/Y') }}
                        </dd>
                    </div>
                    <div class="px-6 py-4 sm:flex sm:justify-between sm:gap-6">
                        <dt class="text-sm text-gray-500">Código de integridade</dt>
                        <dd class="text-sm font-mono font-medium text-gray-900 sm:text-right">{{ $documento['hash'] }}</dd>
                    </div>
                </dl>

                <div class="px-6 py-4 bg-gray-50 border-t border-gray-200">
                    <p class="text-sm text-gray-600">
                        Confira se o <strong>código de integridade</strong> acima é o mesmo impresso
                        no rodapé do PDF que você tem em mãos. Se for, o documento saiu desta
                        plataforma e o conteúdo não foi alterado depois da emissão.
                    </p>
                </div>
            </div>
        @else
            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="px-6 py-5 border-b border-gray-200" style="background-color: #7f1d1d;">
                    <div class="flex items-center gap-3">
                        <span class="inline-flex items-center justify-center rounded-full"
                              style="background-color: #dc2626; width: 34px; height: 34px;">
                            <svg width="18" height="18" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                <path d="M6 6l8 8M14 6l-8 8" stroke="#ffffff" stroke-width="2.4"
                                      stroke-linecap="round"/>
                            </svg>
                        </span>
                        <div>
                            <p class="text-white font-semibold text-lg leading-tight">Código não confere</p>
                            <p class="text-sm leading-tight" style="color: #f3c9c9;">
                                Este código não foi emitido por {{ \App\Support\Marca::dominio() }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-5 space-y-3">
                    <p class="text-sm text-gray-600">
                        Código informado:
                        <span class="font-mono text-gray-900 break-all">{{ $codigo }}</span>
                    </p>
                    <p class="text-sm text-gray-600">
                        Isso acontece quando o código foi digitado com algum caractere trocado, ou
                        quando o documento não veio desta plataforma. Confira o código impresso no
                        rodapé do PDF e tente de novo.
                    </p>
                </div>
            </div>
        @endif

        <p class="mt-6 text-center text-sm text-gray-500">
            <a href="{{ url('/') }}" class="underline hover:text-gray-700">{{ \App\Support\Marca::nome() }}</a>
            — consultas e monitoramento em fontes oficiais
        </p>
    </div>
</section>
