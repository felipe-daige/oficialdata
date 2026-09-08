{{--
    Painel de ambientação das telas de auth (cadastro e login). É a metade direita do
    split-screen: marca, ilustração e uma frase. Não é conteúdo — some abaixo de `lg`, onde a
    coluna do formulário ocupa a tela inteira.

    Fica num parcial porque cadastro e login precisam parecer a MESMA porta de entrada: enquanto
    a ilustração vivia inline no cadastro, o login era outro produto visual (cartão cinza dentro
    do site público). Quem chama passa `titulo` (aceita HTML), `texto` e `selo`.
--}}
@php
    $titulo = $titulo ?? 'Consulte uma vez.<br><span style="color: #0b1f3a">Acompanhe o que muda.</span>';
    $texto = $texto ?? 'Certidões, processos, dívida ativa e matrícula de imóvel em fontes oficiais — com registro do que foi consultado e alerta quando o cenário muda.';
    // Selo curto: cabe o valor e o prazo, não a condição. Quem explica a condição é a frase
    // da etapa 1 do cadastro, a dois palmos daqui — repetir aqui estouraria a pílula.
    $selo = $selo ?? \App\Support\TrialOferta::valorEPrazo();
@endphp
    <aside class="auth-aside hidden lg:flex flex-col items-center justify-center px-12 py-12">
        <div class="auth-aside-inner w-full max-w-md text-center">
            <div class="flex justify-center">
                <x-brand-lockup href="/inicio" size="lg" />
            </div>

            {{-- Ilustração inline: o que a plataforma faz — consulta em fonte oficial, com o
                 documento carimbado e o acompanhamento do que muda depois. SVG no próprio HTML
                 porque é uma imagem só, e um request a menos é meio segundo a menos na tela
                 que decide o cadastro. --}}
            <svg class="mx-auto mt-10 w-full max-w-[19rem]" viewBox="0 0 320 240" fill="none" role="img" aria-label="Consulta em fontes oficiais com acompanhamento de mudanças">
                <rect x="18" y="26" width="196" height="150" rx="12" fill="#ffffff" stroke="#0b1f3a" stroke-width="2.5"/>
                <rect x="18" y="26" width="196" height="26" rx="12" fill="#0b1f3a"/>
                <circle cx="34" cy="39" r="3.4" fill="#facc15"/>
                <circle cx="46" cy="39" r="3.4" fill="#ffffff" opacity=".55"/>
                <rect x="36" y="68" width="74" height="9" rx="4.5" fill="#0b1f3a" opacity=".85"/>
                <rect x="36" y="86" width="126" height="7" rx="3.5" fill="#94a3b8" opacity=".55"/>
                <rect x="36" y="100" width="104" height="7" rx="3.5" fill="#94a3b8" opacity=".55"/>
                <rect x="36" y="122" width="60" height="30" rx="8" fill="#eef2ff" stroke="#0b1f3a" stroke-width="1.6"/>
                <path d="M48 137l7 7 13-13" stroke="#047857" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/>
                <rect x="108" y="122" width="88" height="10" rx="5" fill="#94a3b8" opacity=".45"/>
                <rect x="108" y="140" width="60" height="10" rx="5" fill="#94a3b8" opacity=".45"/>

                <rect x="196" y="96" width="106" height="118" rx="12" fill="#ffffff" stroke="#0b1f3a" stroke-width="2.5"/>
                <rect x="212" y="118" width="52" height="8" rx="4" fill="#0b1f3a" opacity=".8"/>
                <path d="M212 178l20-22 16 14 22-30" stroke="#0b1f3a" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                <circle cx="270" cy="140" r="5.5" fill="#facc15"/>

                <circle cx="150" cy="182" r="30" fill="#ffffff" stroke="#0b1f3a" stroke-width="3"/>
                <circle cx="150" cy="182" r="20" fill="#eef2ff"/>
                <path d="M172 204l20 20" stroke="#0b1f3a" stroke-width="6" stroke-linecap="round"/>
                <path d="M140 182l7 7 14-15" stroke="#047857" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>

            <h2 class="mt-10 text-[26px] font-bold leading-snug text-slate-900">
                {!! $titulo !!}
            </h2>
            <p class="mt-3 text-[15px] leading-relaxed text-slate-500">
                {{ $texto }}
            </p>

            <div class="mt-8 inline-flex items-center gap-2 rounded-full border border-[#0b1f3a]/15 bg-white/70 px-4 py-2 text-[13px] font-medium text-slate-700">
                <span class="h-1.5 w-1.5 rounded-full" style="background-color: #047857"></span>
                {{ $selo }}
            </div>
        </div>
    </aside>
