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
            <g data-gesto="lupa">
                <path d="M209 87L241 119" stroke="#092518" stroke-width="14" stroke-linecap="round"/>
                <path d="M209 87L241 119" stroke="currentColor" stroke-width="9" stroke-linecap="round"/>
                <circle cx="190" cy="68" r="29" fill="#113e32" fill-opacity=".78" stroke="currentColor" stroke-width="5"/>
                <path class="check" d="M177 68L187 78 204 58" fill="none" stroke="white" stroke-width="5" stroke-linecap="round"/>
            </g>
        </svg>
        @break
    @case('pronto-para-anunciar')
        <svg viewBox="0 0 344 140" aria-hidden="true" class="rl-cena">
            <path d="M28 101L163 55 311 97 174 137Z" fill="#709674"/>
            <path d="M28 101L174 137 311 97V102L174 142 28 107Z" fill="#39664e"/>
            <g transform="translate(155 21) scale(0.93)">
                <path d="M0 36L41 7 84 35V83L41 99 0 83Z" fill="#f1e6bd"/>
                <path d="M41 99V52L84 35V83Z" fill="#b0c59c"/>
                <path d="M-6 37L28 4 64 -8 95 30 44 49 27 13Z" fill="#39715a"/>
                <path d="M-6 37L27 6 44 49" fill="none" stroke="#88af8f" stroke-width="3"/>
                <path d="M12 86V57L26 62V92M52 61L63 57V72L52 76M69 55L79 51V66L69 70" fill="#22513d"/>
            </g>
            <path d="M66 112V32H158" stroke="#b0c59c" stroke-width="6" fill="none" stroke-linecap="round"/>
            <path data-gesto="tirantes" d="M84 32V49M144 32V49" stroke="#dcead3" stroke-width="2" stroke-linecap="round"/>
            <g data-gesto="placa">
                <rect x="71" y="47" width="88" height="42" rx="4" fill="#889748"/>
                <rect x="71" y="45" width="88" height="41" rx="4" fill="#e2ec6e"/>
                <g fill="#698346"><circle cx="84" cy="49" r="2"/><circle cx="144" cy="49" r="2"/></g>
                <text x="115" y="70" text-anchor="middle" fill="#143527">VENDE-SE</text>
            </g>
        </svg>
        @break
    @case('posso-alugar')
        <svg viewBox="0 0 344 140" aria-hidden="true" class="rl-cena">
            <path d="M62 48L201 8 285 96 145 134Z" fill="#597c66"/>
            <path d="M58 42L199 3 280 90 142 128Z" fill="#d1d9b4"/>
            <g transform="translate(78 38) rotate(-12) skewX(12)">
                <rect width="148" height="89" rx="4" fill="#fbf3db"/>
                <text x="12" y="22" fill="#234a37">Contrato de locação</text>
                <path d="M12 33H130M12 41H112M12 49H119M12 72H98" stroke="#b5bba7" stroke-width="2"/>
                <path d="M18 67q10-18 9-4t14-4q4 10 18 2" fill="none" stroke="#46785d" stroke-width="2"/>
            </g>
            <g data-gesto="caneta">
                <path d="M163 85L222 29 229 36 170 91 158 95Z" fill="#e2ec6e"/>
                <path d="M170 91L229 36 232 39 174 94 158 95Z" fill="#8daa6a"/>
                <path d="M222 30L229 23 238 32 231 40Z" fill="#a6c6ae"/>
                <path d="M158 95L164 86 170 91Z" fill="#d6ddd2"/>
            </g>
        </svg>
        @break
    @case('vigia-ate-a-escritura')
        <svg viewBox="0 0 344 140" aria-hidden="true" class="rl-cena">
            <path d="M36 103L115 59 188 90 283 37" fill="none" stroke="#37604a" stroke-width="12" stroke-linejoin="round"/>
            <path d="M36 100L115 56 188 87 283 34" fill="none" stroke="#b8cd91" stroke-width="2" stroke-dasharray="5 5"/>
            <g fill="#93b692"><ellipse cx="36" cy="100" rx="9" ry="5"/><ellipse cx="115" cy="56" rx="9" ry="5"/><ellipse cx="283" cy="34" rx="9" ry="5"/></g>
            <ellipse cx="188" cy="87" rx="18" ry="7" fill="#60886b"/>
            <g data-gesto="aviso">
                <path d="M160 46q0-8 8-8h40q8 0 8 8v18q0 7-8 7h-13l-9 10v-10h-18q-8 0-8-7Z" fill="#e2ec6e"/>
                <path d="M180 60q4-4 4-10a5 5 0 0 1 10 0q0 6 4 10Zm7 3h4" fill="none" stroke="#224534" stroke-width="2"/>
            </g>
            <text x="23" y="127" fill="#ebf1dc">Sinal</text><text x="236" y="64" fill="#ebf1dc">Escritura</text>
        </svg>
        @break
    @case('kit-da-escritura')
        <svg viewBox="0 0 344 140" aria-hidden="true" class="rl-cena">
            <path d="M51 49L113 32 130 39 253 17 288 92 93 132Z" fill="#739675"/>
            <g transform="translate(55 37) rotate(-11)">
                <g data-gesto="folha-esquerda">
                    <rect x="2" y="3" width="90" height="85" rx="3" fill="#668a72"/>
                    <rect width="90" height="85" rx="3" fill="#dce5c8"/>
                    <text x="7" y="20" fill="#244633">Trabalhista</text>
                    <path d="M9 31H77M9 39H66M9 47H72" stroke="#b6c6ad" stroke-width="2"/>
                    <circle cx="65" cy="65" r="10" fill="none" stroke="#64846a"/><path d="m60 65 4 4 7-8" fill="none" stroke="#64846a" stroke-width="2"/>
                </g>
            </g>
            <g transform="translate(220 20) rotate(9)">
                <g data-gesto="folha-direita">
                    <rect x="2" y="3" width="90" height="85" rx="3" fill="#668a72"/>
                    <rect width="90" height="85" rx="3" fill="#e7ebd1"/>
                    <text x="7" y="20" fill="#244633">IPTU</text>
                    <path d="M9 31H77M9 39H66M9 47H72" stroke="#b6c6ad" stroke-width="2"/>
                    <circle cx="65" cy="65" r="10" fill="none" stroke="#64846a"/><path d="m60 65 4 4 7-8" fill="none" stroke="#64846a" stroke-width="2"/>
                </g>
            </g>
            <g transform="translate(125 19) rotate(-3)">
                <g data-gesto="folha">
                    <rect x="2" y="3" width="90" height="85" rx="3" fill="#668a72"/>
                    <rect width="90" height="85" rx="3" fill="#fbf4dd"/>
                    <text x="7" y="20" fill="#244633">Inteiro teor</text>
                    <path d="M9 31H77M9 39H66M9 47H72" stroke="#b6c6ad" stroke-width="2"/>
                    <circle cx="65" cy="65" r="10" fill="none" stroke="#64846a"/><path d="m60 65 4 4 7-8" fill="none" stroke="#64846a" stroke-width="2"/>
                </g>
            </g>
            <path d="M60 103L263 74 255 105 88 135Z" fill="#97b286"/>
        </svg>
        @break
    @case('imoveis-da-pessoa')
        <svg viewBox="0 0 344 140" aria-hidden="true" class="rl-cena">
            <path d="M28 94L160 26 316 77 182 137Z" fill="#86a981"/>
            <path d="M28 94L182 137 316 77V82L182 142 28 99Z" fill="#44705b"/>
            <path d="M81 108L214 44M108 52L257 103" stroke="#d6ddbc" stroke-width="7"/>
            <g transform="translate(93 38) scale(0.47)">
                <path d="M0 36L41 7 84 35V83L41 99 0 83Z" fill="#f1e6bd"/>
                <path d="M41 99V52L84 35V83Z" fill="#b0c59c"/>
                <path d="M-6 37L28 4 64 -8 95 30 44 49 27 13Z" fill="#39715a"/>
                <path d="M-6 37L27 6 44 49" fill="none" stroke="#88af8f" stroke-width="3"/>
                <path d="M12 86V57L26 62V92M52 61L63 57V72L52 76M69 55L79 51V66L69 70" fill="#22513d"/>
            </g>
            <g transform="translate(203 52) scale(0.36)">
                <path d="M0 36L41 7 84 35V83L41 99 0 83Z" fill="#f1e6bd"/>
                <path d="M41 99V52L84 35V83Z" fill="#b0c59c"/>
                <path d="M-6 37L28 4 64 -8 95 30 44 49 27 13Z" fill="#39715a"/>
                <path d="M-6 37L27 6 44 49" fill="none" stroke="#88af8f" stroke-width="3"/>
                <path d="M12 86V57L26 62V92M52 61L63 57V72L52 76M69 55L79 51V66L69 70" fill="#22513d"/>
            </g>
            <ellipse cx="173" cy="89" rx="11" ry="4" fill="#587a62"/>
            <g data-gesto="marcador">
                <path d="M173 88q-15-19-15-28a15 15 0 1 1 30 0q0 9-15 28Z" fill="#e2ec6e"/>
                <circle cx="173" cy="60" r="6" fill="#36563e"/>
            </g>
        </svg>
        @break
    @default
        <span class="rl-card__semcena">@include('ficha.partials.icone', ['nome' => $icone])</span>
@endswitch
