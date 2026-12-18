{{--
    Miniatura da tela de resultado de cada relatório, no card de /app/relatorios (desenho aprovado em 17/12/2026).
    Desenho fixo, sobre o palco escuro nos dois temas. Relatório sem cena mostra o ícone dele.
--}}
@switch($slug)
    {{-- Casa isométrica examinada pela lupa. --}}
    @case('posso-comprar')
        <svg class="rl-compra" viewBox="0 0 344 140" aria-hidden="true" style="color:#e2ec6e">
            <g stroke="#508064" opacity=".35">
                <path d="M0 36L221 140M0 65L160 140M0 94L98 140M344 36L123 140M344 65L184 140M344 94L246 140"/>
            </g>
            <path d="M46 84L172 36 298 84V95L172 139 46 95Z" fill="#376b55"/>
            <path d="M46 84L172 36 298 84 172 129Z" fill="#84bb88"/>
            <path d="M125 88L151 96 98 112 78 105Z" fill="#e2ead3"/>
            <g class="house">
                <path d="M112 89V51L150 22 189 54V110Z" fill="#f7ecd0"/>
                <path d="M189 110L238 89V36L189 54Z" fill="#cbcfab"/>
                <path d="M103 54L149 15 201 3 159 42Z" fill="#65a58a"/>
                <path d="M149 15L201 3 247 39 191 61Z" fill="#285b48"/>
                <path d="M104 54L149 15 192 61 247 39" stroke="#092d20" stroke-width="5" fill="none"/>
                <path d="M139 96V64L155 69V101M166 71L181 76V90L166 85M198 70L211 65V82L198 87M218 63L231 58V75L218 80" fill="#285949"/>
                <circle cx="149" cy="45" r="6" fill="#46755d"/>
            </g>
            <g transform="translate(89 74)">
                <ellipse rx="16" ry="5" fill="#376445"/>
                <path d="M0 0V-25" stroke="#4b4731" stroke-width="4"/>
                <ellipse cy="-24" rx="12" ry="20" fill="#458363"/>
                <ellipse cx="-4" cy="-28" rx="8" ry="15" fill="#a6d372"/>
            </g>
            <g transform="translate(256 85)">
                <ellipse rx="16" ry="5" fill="#376445"/>
                <path d="M0 0V-25" stroke="#4b4731" stroke-width="4"/>
                <ellipse cy="-24" rx="12" ry="20" fill="#458363"/>
                <ellipse cx="-4" cy="-28" rx="8" ry="15" fill="#a6d372"/>
            </g>
            <g class="lens">
                <path d="M209 87L241 119" stroke="#092518" stroke-width="14" stroke-linecap="round"/>
                <path d="M209 87L241 119" stroke="currentColor" stroke-width="9" stroke-linecap="round"/>
                <circle cx="190" cy="68" r="29" fill="#113e32" fill-opacity=".78" stroke="currentColor" stroke-width="5"/>
                <path class="check" d="M177 68L187 78 204 58" fill="none" stroke="white" stroke-width="5" stroke-linecap="round"/>
            </g>
        </svg>
        @break
    {{-- O imóvel com a placa de venda conferida. --}}
    @case('pronto-para-anunciar')
        <svg viewBox="0 10 344 140" aria-hidden="true"><path d="M22 132h300" stroke="#E2EC6E" stroke-width="3" stroke-linecap="round"/><g transform="translate(196 25) scale(1.3)" fill="none" stroke="#F4FAF6" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><path d="M4 28h72v54H4z" fill="#1B4733" stroke="none"/><path d="M33 82V54h16v28M14 40h12v12H14zM55 40h12v12H55z"/><path d="M-6 34 40 0l46 34"/><path d="M4 28v54h72V28"/></g><path d="M52 132V42M44 48h96" stroke="#F4FAF6" stroke-width="2.6" stroke-linecap="round"/><path d="M70 48v12M126 48v12" stroke="#F4FAF6" stroke-width="2"/><rect x="60" y="58" width="78" height="46" rx="5" fill="#E2EC6E"/><text x="99" y="78" font-family="Manrope, sans-serif" font-size="13.5" font-weight="800" fill="#092518" text-anchor="middle">VENDE-SE</text><text x="99" y="95" font-family="Manrope, sans-serif" font-size="12" font-weight="700" fill="#092518" text-anchor="middle">conferido</text></svg>
        @break
    {{-- A garantia sugerida e o contrato com inquilino e fiador. --}}
    @case('posso-alugar')
        <svg viewBox="0 10 344 140" aria-hidden="true"><text x="24" y="44" font-family="Manrope, sans-serif" font-size="13" font-weight="700" fill="#F4FAF6" text-anchor="start">Garantia do contrato</text><rect x="24" y="56" width="104" height="28" rx="14" fill="#E2EC6E"/><text x="76" y="75" font-family="Manrope, sans-serif" font-size="13" font-weight="800" fill="#092518" text-anchor="middle">Fiador</text><rect x="24" y="92" width="104" height="28" rx="14" fill="none" stroke="#3B6B55"/><text x="76" y="111" font-family="Manrope, sans-serif" font-size="13" font-weight="600" fill="#F4FAF6" text-anchor="middle">Seguro-fiança</text><path d="M172 22h150v128H172z" fill="#FFF"/><text x="247" y="42" font-family="Courier Prime, monospace" font-size="12" font-weight="700" fill="#1c2a22" text-anchor="middle">CONTRATO DE LOCAÇÃO</text><path d="M188 72c5-13 9-13 8-3s5-14 10-9-1 12 5 7 5-9 11-4 14-3 26-2" fill="none" stroke="#8FA6CF" stroke-width="1.7" stroke-linecap="round"/><path d="M186 77h122" stroke="#1c2a22" stroke-width="1"/><text x="186" y="91" font-family="Manrope, sans-serif" font-size="12" font-weight="700" fill="#1c2a22" text-anchor="start">Inquilino</text><path d="M188 119c5-13 9-13 8-3s5-14 10-9-1 12 5 7 5-9 11-4 14-3 26-2" fill="none" stroke="#8FA6CF" stroke-width="1.7" stroke-linecap="round"/><path d="M186 124h122" stroke="#1c2a22" stroke-width="1"/><text x="186" y="138" font-family="Manrope, sans-serif" font-size="12" font-weight="700" fill="#1c2a22" text-anchor="start">Fiador</text></svg>
        @break
    {{-- A linha do tempo do sinal à escritura, com o aviso. --}}
    @case('vigia-ate-a-escritura')
        <svg viewBox="0 10 344 140" aria-hidden="true"><path d="M36 92h268" stroke="#1B4733" stroke-width="10" stroke-linecap="round"/><path d="M36 92h178" stroke="#E2EC6E" stroke-width="3" stroke-linecap="round"/><circle cx="36" cy="92" r="11" fill="#86CFA5"/><path d="m31.5 92 3.2 3.4 6-6.6" fill="none" stroke="#092518" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/><circle cx="81" cy="92" r="11" fill="#86CFA5"/><path d="m76.5 92 3.2 3.4 6-6.6" fill="none" stroke="#092518" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/><circle cx="126" cy="92" r="11" fill="#86CFA5"/><path d="m121.5 92 3.2 3.4 6-6.6" fill="none" stroke="#092518" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/><circle cx="171" cy="92" r="11" fill="#86CFA5"/><path d="m166.5 92 3.2 3.4 6-6.6" fill="none" stroke="#092518" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/><circle cx="216" cy="92" r="13" fill="#E2EC6E"/><g transform="translate(206.5 82.5) scale(.8)" fill="none" stroke="#092518" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M10.268 21a2 2 0 0 0 3.464 0"/><path d="M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326"/></g><circle cx="261" cy="92" r="9" fill="#092518" stroke="#86CFA5" stroke-width="2" stroke-dasharray="4 4"/><circle cx="304" cy="92" r="11" fill="#092518" stroke="#F4FAF6" stroke-width="2.4"/><rect x="132" y="30" width="168" height="36" rx="8" fill="#FFF"/><path d="M210 65l6 9 6-9z" fill="#FFF"/><text x="216" y="52.5" font-family="Manrope, sans-serif" font-size="13" font-weight="800" fill="#1c2a22" text-anchor="middle">Novo protesto no CPF</text><text x="36" y="126" font-family="Manrope, sans-serif" font-size="13" font-weight="700" fill="#F4FAF6" text-anchor="middle">Sinal</text><text x="304" y="126" font-family="Manrope, sans-serif" font-size="13" font-weight="700" fill="#F4FAF6" text-anchor="middle">Escritura</text><text x="126" y="126" font-family="Manrope, sans-serif" font-size="13" font-weight="600" fill="#86CFA5" text-anchor="middle">toda semana</text></svg>
        @break
    {{-- As certidões emitidas e carimbadas. --}}
    @case('kit-da-escritura')
        <svg viewBox="0 10 344 140" aria-hidden="true"><g transform="rotate(-7 76 90)"><rect x="34" y="28" width="86" height="108" rx="3" fill="#FFF"/><path d="M46 64h62M46 74h62M46 84h44" stroke="#CBD6CF" stroke-width="3"/><text x="46" y="48" font-family="Manrope, sans-serif" font-size="11.5" font-weight="800" fill="#1c2a22" text-anchor="start">Trabalhista</text></g><g transform="rotate(-12 36 102)"><rect x="36" y="102" width="74" height="20" rx="3" fill="#FFF" stroke="#15803D" stroke-width="2"/><text x="73.0" y="116.2" font-family="Courier Prime, monospace" font-size="12" font-weight="700" fill="#15803D" text-anchor="middle">NEGATIVA</text></g><g transform="rotate(7 254 90)"><rect x="212" y="28" width="86" height="108" rx="3" fill="#FFF"/><path d="M224 64h62M224 74h62M224 84h44" stroke="#CBD6CF" stroke-width="3"/><text x="224" y="48" font-family="Manrope, sans-serif" font-size="11.5" font-weight="800" fill="#1c2a22" text-anchor="start">IPTU</text></g><g transform="rotate(2 226 102)"><rect x="226" y="102" width="74" height="20" rx="3" fill="#FFF" stroke="#15803D" stroke-width="2"/><text x="263.0" y="116.2" font-family="Courier Prime, monospace" font-size="12" font-weight="700" fill="#15803D" text-anchor="middle">NEGATIVA</text></g><g transform="rotate(0 168 90)"><rect x="126" y="28" width="86" height="108" rx="3" fill="#FFF"/><path d="M138 64h62M138 74h62M138 84h44" stroke="#CBD6CF" stroke-width="3"/><text x="138" y="48" font-family="Manrope, sans-serif" font-size="11.5" font-weight="800" fill="#1c2a22" text-anchor="start">Inteiro teor</text></g><g transform="rotate(-5 130 102)"><rect x="130" y="102" width="84" height="20" rx="3" fill="#FFF" stroke="#15803D" stroke-width="2"/><text x="172.0" y="116.2" font-family="Courier Prime, monospace" font-size="12" font-weight="700" fill="#15803D" text-anchor="middle">FÉ PÚBLICA</text></g></svg>
        @break
    {{-- O que a busca encontra: com matrícula, a confirmar, rural e a receber. --}}
    @case('imoveis-da-pessoa')
        <svg viewBox="0 10 344 140" aria-hidden="true"><path d="M22 118h300" stroke="#1B4733" stroke-width="4" stroke-linecap="round"/><g transform="translate(34 48) scale(0.82)" fill="none" stroke="#F4FAF6" stroke-width="2.93" stroke-linecap="round" stroke-linejoin="round"><path d="M4 28h72v54H4z" fill="#1B4733" stroke="none"/><path d="M33 82V54h16v28M14 40h12v12H14zM55 40h12v12H55z"/><path d="M-6 34 40 0l46 34"/><path d="M4 28v54h72V28"/></g><g transform="translate(128 48) scale(0.82)" fill="none" stroke="#F4FAF6" stroke-width="2.93" stroke-linecap="round" stroke-linejoin="round" stroke-dasharray="5 6"><text x="40" y="68" font-family="Manrope, sans-serif" font-size="34" font-weight="800" fill="#FFF" stroke="none" text-anchor="middle">?</text><path d="M-6 34 40 0l46 34"/><path d="M4 28v54h72V28"/></g><g fill="none" stroke="#86CFA5" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M204 116c10-20 32-22 44 0M232 102c8-12 24-10 30 14M236 92V74m0 8c-9 0-12-6-12-11 9 0 12 5 12 11zm0-5c0-8 5-12 12-12 0 8-4 12-12 12z"/></g><g fill="none" stroke="#E2EC6E" stroke-width="2.2"><rect x="274" y="66" width="46" height="46" rx="5"/><circle cx="297" cy="89" r="11"/><path d="M297 78v22M286 89h22M281 112v5M313 112v5"/></g><text x="67" y="138" font-family="Manrope, sans-serif" font-size="12" font-weight="700" fill="#F4FAF6" text-anchor="middle">Matrícula</text><text x="161" y="138" font-family="Manrope, sans-serif" font-size="12" font-weight="700" fill="#E2EC6E" text-anchor="middle">Confirmar</text><text x="235" y="138" font-family="Manrope, sans-serif" font-size="12" font-weight="700" fill="#F4FAF6" text-anchor="middle">Rural</text><text x="297" y="138" font-family="Manrope, sans-serif" font-size="12" font-weight="700" fill="#F4FAF6" text-anchor="middle">A receber</text></svg>
        @break
    @default
        <span class="rl-card__semcena">@include('ficha.partials.icone', ['nome' => $icone])</span>
@endswitch
